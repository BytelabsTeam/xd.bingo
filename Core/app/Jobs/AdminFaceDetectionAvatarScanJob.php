<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Admin\AdminFaceDetectionService;
use App\Services\FaceDetection\FaceDetectorClient;
use App\Services\Profile\ProfilePhotoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Processes orphan users.avatar_path values (legacy avatars/ or remote URLs)
 * that are not backed by a user_profile_photos row.
 */
class AdminFaceDetectionAvatarScanJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public string $operationId,
        public int $afterId = 0,
    ) {
        $this->onQueue('core_admin_face_detection_scan');
    }

    public function handle(
        FaceDetectorClient $faceDetector,
        ProfilePhotoService $photoService,
    ): void {
        $state = AdminFaceDetectionService::operationState($this->operationId);
        if ($state === null) {
            AdminFaceDetectionService::clearActiveScan();

            return;
        }

        $status = (string) ($state['status'] ?? '');
        if (in_array($status, ['completed', 'failed'], true)) {
            return;
        }

        AdminFaceDetectionService::patchOperation($this->operationId, [
            'status' => 'running',
            'scan_kind' => 'avatar',
        ]);

        $processed = (int) ($state['processed'] ?? 0);
        $withFace = (int) ($state['with_face'] ?? 0);
        $withoutFace = (int) ($state['without_face'] ?? 0);
        $errors = (int) ($state['errors'] ?? 0);
        /** @var list<array{id: int, user_id: int, display_name: string|null, url: string, is_primary: bool, source: string}> $invalid */
        $invalid = is_array($state['invalid_photos'] ?? null)
            ? array_values($state['invalid_photos'])
            : [];

        try {
            $users = AdminFaceDetectionService::orphanAvatarUsersQuery()
                ->where('id', '>', $this->afterId)
                ->orderBy('id')
                ->limit(AdminFaceDetectionService::CHUNK_SIZE)
                ->get(['id', 'display_name', 'avatar_path', 'is_admin']);

            if ($users->isEmpty()) {
                $this->finalize($processed, $withFace, $withoutFace, $errors, $invalid);

                return;
            }

            $lastId = $this->afterId;

            foreach ($users as $user) {
                /** @var User $user */
                $lastId = (int) $user->id;
                $processed++;

                $path = is_string($user->avatar_path) ? trim($user->avatar_path) : '';
                if ($path === '') {
                    $errors++;
                    $this->persistChunkProgress($processed, $withFace, $withoutFace, $errors, $invalid);

                    continue;
                }

                $inspectionFilename = basename(parse_url($path, PHP_URL_PATH) ?: $path) ?: 'avatar.jpg';
                $bytes = null;

                if (ProfilePhotoService::isRemoteAvatarPath($path)) {
                    try {
                        $response = Http::timeout(15)
                            ->withHeaders(['User-Agent' => 'NahsenasAdminFaceDetection/1.0'])
                            ->get($path);
                        if ($response->successful()) {
                            $bytes = $response->body();
                        }
                    } catch (Throwable) {
                        $bytes = null;
                    }

                    if ($bytes === null || $bytes === '' || strlen($bytes) > 8_000_000) {
                        $errors++;
                        $this->persistChunkProgress($processed, $withFace, $withoutFace, $errors, $invalid);

                        continue;
                    }

                    $inspection = $faceDetector->inspectBytes($bytes, $inspectionFilename);
                } else {
                    $absolute = Storage::disk('public')->path($path);
                    if (! is_readable($absolute)) {
                        $errors++;
                        $this->persistChunkProgress($processed, $withFace, $withoutFace, $errors, $invalid);

                        continue;
                    }

                    $inspection = $faceDetector->inspectAbsolutePath($absolute);
                }

                if ($inspection->error !== null) {
                    $errors++;
                    $this->persistChunkProgress($processed, $withFace, $withoutFace, $errors, $invalid);

                    continue;
                }

                if ($inspection->faceDetected) {
                    $promoted = $photoService->promoteOrphanAvatarToGallery($user->fresh() ?? $user, faceDetected: true);
                    if ($promoted === null) {
                        $errors++;
                    } else {
                        $withFace++;
                    }
                } else {
                    $withoutFace++;
                    $invalid[] = [
                        'id' => (int) $user->id,
                        'user_id' => (int) $user->id,
                        'display_name' => $user->display_name,
                        'url' => ProfilePhotoService::publicAvatarUrl($path),
                        'is_primary' => true,
                        'source' => 'avatar',
                    ];
                }

                $this->persistChunkProgress($processed, $withFace, $withoutFace, $errors, $invalid);
            }

            Cache::put(
                AdminFaceDetectionService::LOCK_KEY,
                $this->operationId,
                AdminFaceDetectionService::LOCK_TTL_SECONDS,
            );

            if ($users->count() < AdminFaceDetectionService::CHUNK_SIZE) {
                $this->finalize($processed, $withFace, $withoutFace, $errors, $invalid);

                return;
            }

            self::dispatch($this->operationId, afterId: $lastId);
        } catch (Throwable $e) {
            Log::error('admin.face_detection_avatar_scan.failed', [
                'operation_id' => $this->operationId,
                'after_id' => $this->afterId,
                'error' => $e->getMessage(),
            ]);

            AdminFaceDetectionService::patchOperation($this->operationId, [
                'status' => 'failed',
                'scan_kind' => 'avatar',
                'processed' => $processed,
                'with_face' => $withFace,
                'without_face' => $withoutFace,
                'errors' => $errors,
                'invalid_photos' => $invalid,
                'error_message' => $e->getMessage(),
            ]);
            AdminFaceDetectionService::clearActiveScan();
        }
    }

    public function failed(?Throwable $exception): void
    {
        AdminFaceDetectionService::patchOperation($this->operationId, [
            'status' => 'failed',
            'scan_kind' => 'avatar',
            'error_message' => $exception?->getMessage() ?? 'Queue worker terminated the avatar scan job.',
        ]);
        AdminFaceDetectionService::clearActiveScan();
    }

    /**
     * @param  list<array{id: int, user_id: int, display_name: string|null, url: string, is_primary: bool, source?: string}>  $invalid
     */
    private function persistChunkProgress(
        int $processed,
        int $withFace,
        int $withoutFace,
        int $errors,
        array $invalid,
    ): void {
        AdminFaceDetectionService::patchOperation($this->operationId, [
            'status' => 'running',
            'scan_kind' => 'avatar',
            'processed' => $processed,
            'with_face' => $withFace,
            'without_face' => $withoutFace,
            'errors' => $errors,
            'invalid_photos' => $invalid,
        ]);
    }

    /**
     * @param  list<array{id: int, user_id: int, display_name: string|null, url: string, is_primary: bool, source?: string}>  $invalid
     */
    private function finalize(
        int $processed,
        int $withFace,
        int $withoutFace,
        int $errors,
        array $invalid,
    ): void {
        AdminFaceDetectionService::patchOperation($this->operationId, [
            'status' => 'completed',
            'scan_kind' => 'avatar',
            'processed' => $processed,
            'with_face' => $withFace,
            'without_face' => $withoutFace,
            'errors' => $errors,
            'invalid_photos' => $invalid,
        ]);
        AdminFaceDetectionService::clearActiveScan();
    }
}
