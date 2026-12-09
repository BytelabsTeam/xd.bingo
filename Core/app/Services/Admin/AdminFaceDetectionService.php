<?php

namespace App\Services\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Admin\AdminFaceDetectionMemberResource;
use App\Jobs\AdminFaceDetectionAvatarScanJob;
use App\Jobs\AdminFaceDetectionScanJob;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Profile\ProfilePhotoService;
use App\Support\ApiErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AdminFaceDetectionService
{
    public const CACHE_TTL_SECONDS = 86400;

    public const LOCK_KEY = 'admin_face_detection_scan:lock';

    public const ACTIVE_KEY = 'admin_face_detection_scan:active';

    public const LOCK_TTL_SECONDS = 7200;

    /** Photos per queued chunk — keeps each job well under the worker timeout. */
    public const CHUNK_SIZE = 25;

    public function __construct(
        private readonly ProfilePhotoService $photos,
    ) {}

    public static function operationCacheKey(string $operationId): string
    {
        return "admin_face_detection_scan:{$operationId}";
    }

    /**
     * Photos not yet confirmed as having a face.
     * Skips human/AI-positive labels (`face_detected = true`) only.
     *
     * @return Builder<UserProfilePhoto>
     */
    public static function unscannedPhotosQuery(): Builder
    {
        return UserProfilePhoto::query()
            ->where(function ($q): void {
                $q->whereNull('face_detected')
                    ->orWhere('face_detected', false);
            })
            ->whereHas('user', fn ($q) => $q->where('is_admin', false));
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function listMembers(int $page = 1, int $perPage = 20): LengthAwarePaginator
    {
        return User::query()
            ->where('is_admin', false)
            ->whereHas('profilePhotos')
            ->with(['profilePhotos' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    /**
     * Users whose avatar_path is set but does not match any active gallery row
     * (legacy `avatars/…` uploads or remote platform HTTPS URLs).
     *
     * @return Builder<User>
     */
    public static function orphanAvatarUsersQuery(): Builder
    {
        return User::query()
            ->where('is_admin', false)
            ->whereNotNull('avatar_path')
            ->where('avatar_path', '!=', '')
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')
                    ->from('user_profile_photos')
                    ->whereColumn('user_profile_photos.user_id', 'users.id')
                    ->whereColumn('user_profile_photos.storage_path', 'users.avatar_path')
                    ->whereNull('user_profile_photos.deleted_at');
            });
    }

    /**
     * @return array{operation_id: string, resumed: bool}
     */
    public function startScan(User $admin): array
    {
        return $this->beginScan(
            admin: $admin,
            scanKind: 'gallery',
            total: self::unscannedPhotosQuery()->count(),
            dispatch: static function (string $operationId): void {
                AdminFaceDetectionScanJob::dispatch($operationId, afterId: 0);
            },
        );
    }

    /**
     * @return array{operation_id: string, resumed: bool}
     */
    public function startAvatarScan(User $admin): array
    {
        return $this->beginScan(
            admin: $admin,
            scanKind: 'avatar',
            total: self::orphanAvatarUsersQuery()->count(),
            dispatch: static function (string $operationId): void {
                AdminFaceDetectionAvatarScanJob::dispatch($operationId, afterId: 0);
            },
        );
    }

    /**
     * @param  callable(string): void  $dispatch
     * @return array{operation_id: string, resumed: bool}
     */
    private function beginScan(User $admin, string $scanKind, int $total, callable $dispatch): array
    {
        $activeId = $this->resolveActiveOperationId();
        if ($activeId !== null) {
            $state = Cache::get(self::operationCacheKey($activeId));
            $status = is_array($state) ? (string) ($state['status'] ?? '') : '';
            if (in_array($status, ['queued', 'running'], true)) {
                return ['operation_id' => $activeId, 'resumed' => true];
            }

            // Finished or missing — drop stale pointer so a new scan can start.
            self::clearActiveScan();
        }

        $lockVal = Cache::get(self::LOCK_KEY);
        if ($lockVal !== null && ! is_string($lockVal)) {
            // Legacy boolean lock while an old single-job scan is still running.
            throw new BusinessRuleException(
                'A face-detection scan is already running.',
                ApiErrorCode::AdminFaceDetectionScanInProgress,
            );
        }

        $operationId = (string) Str::uuid();

        if (! Cache::add(self::LOCK_KEY, $operationId, self::LOCK_TTL_SECONDS)) {
            $lockedId = Cache::get(self::LOCK_KEY);
            if (is_string($lockedId) && $lockedId !== '') {
                Cache::put(self::ACTIVE_KEY, $lockedId, self::CACHE_TTL_SECONDS);

                return ['operation_id' => $lockedId, 'resumed' => true];
            }

            throw new BusinessRuleException(
                'A face-detection scan is already running.',
                ApiErrorCode::AdminFaceDetectionScanInProgress,
            );
        }

        Cache::put(self::ACTIVE_KEY, $operationId, self::CACHE_TTL_SECONDS);
        Cache::put(self::operationCacheKey($operationId), [
            'status' => $total === 0 ? 'completed' : 'queued',
            'scan_kind' => $scanKind,
            'admin_user_id' => $admin->id,
            'total' => $total,
            'processed' => 0,
            'with_face' => 0,
            'without_face' => 0,
            'errors' => 0,
            'invalid_photos' => [],
            'touched_user_ids' => [],
            'error_message' => null,
        ], self::CACHE_TTL_SECONDS);

        if ($total === 0) {
            self::clearActiveScan();

            return ['operation_id' => $operationId, 'resumed' => false];
        }

        $dispatch($operationId);

        return ['operation_id' => $operationId, 'resumed' => false];
    }

    public function resolveActiveOperationId(): ?string
    {
        $active = Cache::get(self::ACTIVE_KEY);
        if (is_string($active) && $active !== '') {
            return $active;
        }

        $lock = Cache::get(self::LOCK_KEY);
        if (is_string($lock) && $lock !== '') {
            return $lock;
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activeScan(): ?array
    {
        $operationId = $this->resolveActiveOperationId();
        if ($operationId === null) {
            return null;
        }

        $status = $this->scanStatus($operationId);
        // Only an in-flight scan is "active". Completed results must not block a new scan.
        if (! in_array($status['status'], ['queued', 'running'], true)) {
            return null;
        }

        return $status;
    }

    /**
     * @return array<string, mixed>
     */
    public function scanStatus(string $operationId): array
    {
        $state = Cache::get(self::operationCacheKey($operationId));
        if (! is_array($state)) {
            return [
                'operation_id' => $operationId,
                'status' => 'not_found',
                'scan_kind' => 'gallery',
                'total' => 0,
                'processed' => 0,
                'with_face' => 0,
                'without_face' => 0,
                'errors' => 0,
                'invalid_photos' => [],
                'error_message' => null,
            ];
        }

        return [
            'operation_id' => $operationId,
            'status' => (string) ($state['status'] ?? 'unknown'),
            'scan_kind' => (string) ($state['scan_kind'] ?? 'gallery'),
            'total' => (int) ($state['total'] ?? 0),
            'processed' => (int) ($state['processed'] ?? 0),
            'with_face' => (int) ($state['with_face'] ?? 0),
            'without_face' => (int) ($state['without_face'] ?? 0),
            'errors' => (int) ($state['errors'] ?? 0),
            'invalid_photos' => is_array($state['invalid_photos'] ?? null)
                ? array_values($state['invalid_photos'])
                : [],
            'error_message' => isset($state['error_message']) && is_string($state['error_message'])
                ? $state['error_message']
                : null,
        ];
    }

    /**
     * Human override: mark gallery photos as having a face so future scans skip them.
     *
     * @param  list<int>  $photoIds
     * @return array{confirmed: int}
     */
    public function confirmFaces(array $photoIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $photoIds)));
        if ($ids === []) {
            return ['confirmed' => 0];
        }

        $photos = UserProfilePhoto::query()
            ->with('user')
            ->whereIn('id', $ids)
            ->whereHas('user', fn ($q) => $q->where('is_admin', false))
            ->get();

        $confirmed = 0;
        /** @var array<int, true> $touchedUserIds */
        $touchedUserIds = [];

        foreach ($photos as $photo) {
            /** @var UserProfilePhoto $photo */
            $user = $photo->user;
            if ($user === null) {
                continue;
            }

            if ($photo->face_detected !== true) {
                $photo->update(['face_detected' => true]);
            }

            $touchedUserIds[(int) $user->id] = true;
            $confirmed++;
        }

        foreach (array_keys($touchedUserIds) as $userId) {
            $user = User::query()->find($userId);
            if ($user !== null) {
                $this->photos->syncHasFaceInProfile($user);
            }
        }

        $this->removeConfirmedFromCachedInvalidPhotos($ids);

        return ['confirmed' => $confirmed];
    }

    /**
     * Human override for orphan avatars: promote avatar_path into the gallery with face_detected=true.
     *
     * @param  list<int>  $userIds
     * @return array{confirmed: int}
     */
    public function confirmAvatarFaces(array $userIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        if ($ids === []) {
            return ['confirmed' => 0];
        }

        $users = self::orphanAvatarUsersQuery()
            ->whereIn('id', $ids)
            ->get();

        $confirmed = 0;
        $confirmedUserIds = [];
        foreach ($users as $user) {
            /** @var User $user */
            $photo = $this->photos->promoteOrphanAvatarToGallery($user, faceDetected: true);
            if ($photo === null) {
                continue;
            }
            $confirmed++;
            $confirmedUserIds[] = (int) $user->id;
        }

        $this->removeConfirmedFromCachedInvalidPhotos($confirmedUserIds);

        return ['confirmed' => $confirmed];
    }

    /**
     * @param  list<int>  $userIds
     * @return array{deleted: int}
     */
    public function purgeAvatars(array $userIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        if ($ids === []) {
            return ['deleted' => 0];
        }

        $users = self::orphanAvatarUsersQuery()
            ->whereIn('id', $ids)
            ->get();

        $deleted = 0;
        foreach ($users as $user) {
            /** @var User $user */
            $this->photos->clearOrphanAvatar($user);
            $deleted++;
        }

        return ['deleted' => $deleted];
    }

    /**
     * Keep the last scan result cache in sync after human confirm.
     *
     * @param  list<int>  $confirmedIds
     */
    private function removeConfirmedFromCachedInvalidPhotos(array $confirmedIds): void
    {
        foreach ([Cache::get(self::ACTIVE_KEY), Cache::get(self::LOCK_KEY)] as $operationId) {
            if (! is_string($operationId) || $operationId === '') {
                continue;
            }

            $state = Cache::get(self::operationCacheKey($operationId));
            if (! is_array($state) || ! is_array($state['invalid_photos'] ?? null)) {
                continue;
            }

            $confirmedLookup = array_fill_keys($confirmedIds, true);
            $before = count($state['invalid_photos']);
            $filtered = array_values(array_filter(
                $state['invalid_photos'],
                static fn ($row): bool => ! isset($confirmedLookup[(int) ($row['id'] ?? 0)]),
            ));
            $removed = $before - count($filtered);

            self::patchOperation($operationId, [
                'invalid_photos' => $filtered,
                'without_face' => count($filtered),
                'with_face' => (int) ($state['with_face'] ?? 0) + $removed,
            ]);
        }
    }

    /**
     * @param  list<int>  $photoIds
     * @return array{deleted: int}
     */
    public function purge(array $photoIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $photoIds)));
        if ($ids === []) {
            return ['deleted' => 0];
        }

        $photos = UserProfilePhoto::query()
            ->with('user')
            ->whereIn('id', $ids)
            ->whereHas('user', fn ($q) => $q->where('is_admin', false))
            ->get();

        $deleted = 0;
        foreach ($photos as $photo) {
            /** @var UserProfilePhoto $photo */
            $user = $photo->user;
            if ($user === null) {
                continue;
            }

            $this->photos->forceDeletePhoto($user, $photo);
            $deleted++;
        }

        return ['deleted' => $deleted];
    }

    public static function releaseLock(): void
    {
        Cache::forget(self::LOCK_KEY);
    }

    public static function clearActiveScan(): void
    {
        Cache::forget(self::LOCK_KEY);
        Cache::forget(self::ACTIVE_KEY);
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    public static function patchOperation(string $operationId, array $patch): void
    {
        $key = self::operationCacheKey($operationId);
        $state = Cache::get($key);
        if (! is_array($state)) {
            return;
        }

        Cache::put($key, array_merge($state, $patch), self::CACHE_TTL_SECONDS);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function operationState(string $operationId): ?array
    {
        $state = Cache::get(self::operationCacheKey($operationId));

        return is_array($state) ? $state : null;
    }

    public function memberCollection(LengthAwarePaginator $paginator): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        return AdminFaceDetectionMemberResource::collection($paginator);
    }
}
