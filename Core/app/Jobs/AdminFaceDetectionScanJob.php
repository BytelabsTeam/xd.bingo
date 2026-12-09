<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Admin\AdminFaceDetectionService;
use App\Services\FaceDetection\FaceDetectorClient;
use App\Services\Profile\ProfilePhotoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Processes one chunk of unanalyzed gallery photos, then dispatches the next chunk.
 * Chunking keeps each job under the queue worker timeout (default 60s).
 */
class AdminFaceDetectionScanJob implements ShouldQueue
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
        ]);

        $processed = (int) ($state['processed'] ?? 0);
        $withFace = (int) ($state['with_face'] ?? 0);
        $withoutFace = (int) ($state['without_face'] ?? 0);
        $errors = (int) ($state['errors'] ?? 0);
        /** @var list<array{id: int, user_id: int, display_name: string|null, url: string, is_primary: bool}> $invalid */
        $invalid = is_array($state['invalid_photos'] ?? null)
            ? array_values($state['invalid_photos'])
            : [];
        /** @var array<int, true> $touchedUserIds */
        $touchedUserIds = [];
        foreach (($state['touched_user_ids'] ?? []) as $uid) {
            $touchedUserIds[(int) $uid] = true;
        }

        try {
            $photos = AdminFaceDetectionService::unscannedPhotosQuery()
                ->with(['user:id,display_name,is_admin'])
                ->where('id', '>', $this->afterId)
                ->orderBy('id')
                ->limit(AdminFaceDetectionService::CHUNK_SIZE)
                ->get();

            if ($photos->isEmpty()) {
                $this->finalize($photoService, $touchedUserIds, $processed, $withFace, $withoutFace, $errors, $invalid);

                return;
            }

            $lastId = $this->afterId;

            foreach ($photos as $photo) {
                /** @var UserProfilePhoto $photo */
                $lastId = (int) $photo->id;
                $user = $photo->user;
                if ($user === null || $user->is_admin) {
                    continue;
                }

                $processed++;
                $userId = (int) $user->id;
                $touchedUserIds[$userId] = true;

                $absolute = Storage::disk('public')->path($photo->storage_path);
                if (! is_readable($absolute)) {
                    $errors++;
                    $this->persistChunkProgress(
                        $processed,
                        $withFace,
                        $withoutFace,
                        $errors,
                        $invalid,
                        $touchedUserIds,
                    );

                    continue;
                }

                $inspection = $faceDetector->inspectAbsolutePath($absolute);
                if ($inspection->error !== null) {
                    $errors++;
                    $this->persistChunkProgress(
                        $processed,
                        $withFace,
                        $withoutFace,
                        $errors,
                        $invalid,
                        $touchedUserIds,
                    );

                    continue;
                }

                $detected = $inspection->faceDetected;
                $photo->update(['face_detected' => $detected]);

                if ($detected) {
                    $withFace++;
                } else {
                    $withoutFace++;
                    $invalid[] = [
                        'id' => (int) $photo->id,
                        'user_id' => $userId,
                        'display_name' => $user->display_name,
                        'url' => $photoService->publicUrl($photo),
                        'is_primary' => (bool) $photo->is_primary,
                        'source' => 'gallery',
                    ];
                }

                $this->persistChunkProgress(
                    $processed,
                    $withFace,
                    $withoutFace,
                    $errors,
                    $invalid,
                    $touchedUserIds,
                );
            }

            // Refresh lock TTL while chaining.
            Cache::put(
                AdminFaceDetectionService::LOCK_KEY,
                $this->operationId,
                AdminFaceDetectionService::LOCK_TTL_SECONDS,
            );

            if ($photos->count() < AdminFaceDetectionService::CHUNK_SIZE) {
                $this->finalize($photoService, $touchedUserIds, $processed, $withFace, $withoutFace, $errors, $invalid);

                return;
            }

            self::dispatch($this->operationId, afterId: $lastId);
        } catch (Throwable $e) {
            Log::error('admin.face_detection_scan.failed', [
                'operation_id' => $this->operationId,
                'after_id' => $this->afterId,
                'error' => $e->getMessage(),
            ]);

            AdminFaceDetectionService::patchOperation($this->operationId, [
                'status' => 'failed',
                'processed' => $processed,
                'with_face' => $withFace,
                'without_face' => $withoutFace,
                'errors' => $errors,
                'invalid_photos' => $invalid,
                'touched_user_ids' => array_map('intval', array_keys($touchedUserIds)),
                'error_message' => $e->getMessage(),
            ]);
            AdminFaceDetectionService::clearActiveScan();
        }
    }

    public function failed(?Throwable $exception): void
    {
        AdminFaceDetectionService::patchOperation($this->operationId, [
            'status' => 'failed',
            'error_message' => $exception?->getMessage() ?? 'Queue worker terminated the scan job.',
        ]);
        AdminFaceDetectionService::clearActiveScan();
    }

    /**
     * @param  array<int, true>  $touchedUserIds
     * @param  list<array{id: int, user_id: int, display_name: string|null, url: string, is_primary: bool}>  $invalid
     */
    private function persistChunkProgress(
        int $processed,
        int $withFace,
        int $withoutFace,
        int $errors,
        array $invalid,
        array $touchedUserIds,
    ): void {
        AdminFaceDetectionService::patchOperation($this->operationId, [
            'status' => 'running',
            'processed' => $processed,
            'with_face' => $withFace,
            'without_face' => $withoutFace,
            'errors' => $errors,
            'invalid_photos' => $invalid,
            'touched_user_ids' => array_map('intval', array_keys($touchedUserIds)),
        ]);
    }

    /**
     * @param  array<int, true>  $touchedUserIds
     * @param  list<array{id: int, user_id: int, display_name: string|null, url: string, is_primary: bool}>  $invalid
     */
    private function finalize(
        ProfilePhotoService $photoService,
        array $touchedUserIds,
        int $processed,
        int $withFace,
        int $withoutFace,
        int $errors,
        array $invalid,
    ): void {
        if ($touchedUserIds !== []) {
            User::query()
                ->whereIn('id', array_keys($touchedUserIds))
                ->orderBy('id')
                ->each(function (User $user) use ($photoService): void {
                    $photoService->syncHasFaceInProfile($user);
                });
        }

        AdminFaceDetectionService::patchOperation($this->operationId, [
            'status' => 'completed',
            'processed' => $processed,
            'with_face' => $withFace,
            'without_face' => $withoutFace,
            'errors' => $errors,
            'invalid_photos' => $invalid,
            'touched_user_ids' => array_map('intval', array_keys($touchedUserIds)),
        ]);
        AdminFaceDetectionService::clearActiveScan();
    }
}
