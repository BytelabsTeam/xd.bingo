<?php

namespace App\Services\Profile;

use App\DTO\FaceDetection\FaceDetectionResult;
use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\FaceDetection\FaceDetectorClient;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use App\Support\ImageCompressor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfilePhotoService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
        private readonly ImageCompressor $imageCompressor,
        private readonly FaceDetectorClient $faceDetector,
        private readonly ProfileCompletionService $profileCompletion,
    ) {}

    public function maxPhotos(): int
    {
        return max(1, $this->settings->getInt(ProductSettingKey::AiOnboardingMaxPhotos, 6));
    }

    /**
     * Ops kill-switch: when disabled, uploads skip the MediaPipe face gate and are stored as-is.
     */
    public function photoAnalysisEnabled(): bool
    {
        return (bool) $this->settings->get(ProductSettingKey::AiOnboardingPhotoAnalysisEnabled, true);
    }

    /**
     * Run face detection without persisting. Used for multi-upload preflight.
     */
    public function detectFace(UploadedFile $file): FaceDetectionResult
    {
        return $this->faceDetector->detectUploadedFile($file);
    }

    /**
     * Non-persisting batch face check for platforms. When the face gate is off,
     * every item is reported as face_detected=true. Soft detector errors are
     * returned per index (never thrown).
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{index: int, face_detected: bool, error?: string}>
     */
    public function detectFaces(array $files): array
    {
        $files = array_values($files);
        $results = [];

        if (! $this->photoAnalysisEnabled()) {
            foreach ($files as $index => $_) {
                $results[] = [
                    'index' => $index,
                    'face_detected' => true,
                ];
            }

            return $results;
        }

        foreach ($files as $index => $file) {
            $inspection = $this->faceDetector->inspectUploadedFile($file);
            $row = [
                'index' => $index,
                'face_detected' => $inspection->faceDetected,
            ];
            if ($inspection->error !== null) {
                $row['error'] = $inspection->error;
            }
            $results[] = $row;
        }

        return $results;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, UserProfilePhoto> */
    public function listForUser(User $user)
    {
        return $user->profilePhotos()->orderBy('sort_order')->get();
    }

    /**
     * Upload a batch of secondary gallery photos (no face gate). Primary must be
     * created/replaced via uploadPrimary / replacePrimary.
     *
     * @param  list<UploadedFile>  $files
     * @return \Illuminate\Database\Eloquent\Collection<int, UserProfilePhoto>
     */
    public function uploadMany(User $user, array $files, bool $setFirstPrimary = false): \Illuminate\Database\Eloquent\Collection
    {
        $files = array_values($files);
        $current = $user->profilePhotos()->count();

        if ($current + count($files) > $this->maxPhotos()) {
            throw new BusinessRuleException(
                'You have reached the maximum number of profile photos.',
                ApiErrorCode::ProfileMaxPhotosReached,
            );
        }

        foreach ($files as $file) {
            $this->uploadSecondary($user, $file);
        }

        return $this->listForUser($user->fresh());
    }

    /**
     * Store a secondary gallery photo. Never runs the face gate and never becomes primary.
     */
    public function uploadSecondary(User $user, UploadedFile $file): UserProfilePhoto
    {
        return $this->upload(
            $user,
            $file,
            setPrimary: false,
            requireFaceGate: false,
            knownFaceDetected: null,
            allowPrimaryWithoutFace: false,
            forceSecondary: true,
        );
    }

    /**
     * Create or replace the primary gallery photo. Face gate applies when analysis is on.
     * When a primary already exists it is soft-deleted and replaced.
     */
    public function uploadPrimary(User $user, UploadedFile $file): UserProfilePhoto
    {
        $existing = $this->primaryPhoto($user);
        if ($existing !== null) {
            return $this->replacePrimary($user, $file);
        }

        return $this->upload(
            $user,
            $file,
            setPrimary: true,
            requireFaceGate: true,
            knownFaceDetected: null,
            allowPrimaryWithoutFace: ! $this->photoAnalysisEnabled(),
            forceSecondary: false,
        );
    }

    /**
     * Replace the current primary with a new face photo. Soft-deletes the old primary.
     */
    public function replacePrimary(User $user, UploadedFile $file): UserProfilePhoto
    {
        $gateOn = $this->photoAnalysisEnabled();
        if ($gateOn) {
            $this->faceDetector->assertFacePresent($file);
        }

        $count = $user->profilePhotos()->count();
        $existing = $this->primaryPhoto($user);
        // Capacity: replacing primary does not add a net row if we soft-delete first,
        // but soft-delete happens after store — reserve one slot when no primary yet.
        if ($existing === null && $count >= $this->maxPhotos()) {
            throw new BusinessRuleException(
                'You have reached the maximum number of profile photos.',
                ApiErrorCode::ProfileMaxPhotosReached,
            );
        }
        if ($existing !== null && $count > $this->maxPhotos()) {
            throw new BusinessRuleException(
                'You have reached the maximum number of profile photos.',
                ApiErrorCode::ProfileMaxPhotosReached,
            );
        }

        $path = $this->storeCompressedOrOriginal($file);
        $sortOrder = $existing?->sort_order ?? $count;

        if ($existing !== null) {
            $existing->delete();
        }

        $user->profilePhotos()->update(['is_primary' => false]);

        $photo = UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => $path,
            'sort_order' => $sortOrder,
            'is_primary' => true,
            'face_detected' => $gateOn ? true : null,
        ]);

        $this->syncPrimaryAvatar($user, $photo);
        $this->syncHasFaceInProfile($user);
        $this->afterGalleryMutation($user);

        return $photo->fresh();
    }

    /**
     * Persist a new gallery order. The provided ids must be exactly the caller's
     * full set of photos (a permutation), keeping ordering deterministic.
     *
     * @param  list<int>  $orderedIds
     * @return \Illuminate\Database\Eloquent\Collection<int, UserProfilePhoto>
     */
    public function reorder(User $user, array $orderedIds): \Illuminate\Database\Eloquent\Collection
    {
        $orderedIds = array_values(array_map('intval', $orderedIds));
        $photos = $user->profilePhotos()->get()->keyBy('id');

        $unique = array_unique($orderedIds);
        if (count($unique) !== count($orderedIds) || count($orderedIds) !== $photos->count()) {
            throw new BusinessRuleException(
                'The photo order must list each of your photos exactly once.',
                ApiErrorCode::ProfilePhotoOrderInvalid,
            );
        }

        foreach ($orderedIds as $id) {
            if (! $photos->has($id)) {
                throw new BusinessRuleException(
                    'Photo not found.',
                    ApiErrorCode::ProfilePhotoNotFound,
                );
            }
        }

        foreach ($orderedIds as $position => $id) {
            $photos->get($id)->update(['sort_order' => $position]);
        }

        $this->forgetCaches($user);

        return $this->listForUser($user->fresh());
    }

    /**
     * Store a gallery photo.
     *
     * Primary-face policy: a photo becomes primary only when explicitly requested
     * and (when the face gate is on) a face is present — never merely because it
     * is the first gallery row. Secondaries never run the face gate.
     *
     * @param  bool  $requireFaceGate  When false, skip face detection even if the product toggle is on.
     * @param  bool|null  $knownFaceDetected  When set, persist this value without calling the detector again.
     * @param  bool  $allowPrimaryWithoutFace  When analysis is off, allow primary without face_detected=true.
     * @param  bool  $forceSecondary  Never set is_primary (gallery secondary uploads).
     */
    public function upload(
        User $user,
        UploadedFile $file,
        bool $setPrimary = false,
        bool $requireFaceGate = true,
        ?bool $knownFaceDetected = null,
        bool $allowPrimaryWithoutFace = false,
        bool $forceSecondary = false,
    ): UserProfilePhoto {
        $count = $user->profilePhotos()->count();
        if ($count >= $this->maxPhotos()) {
            throw new BusinessRuleException(
                'You have reached the maximum number of profile photos.',
                ApiErrorCode::ProfileMaxPhotosReached,
            );
        }

        $gateOn = $requireFaceGate && $this->photoAnalysisEnabled();
        $faceDetected = $knownFaceDetected;

        if ($gateOn) {
            $this->faceDetector->assertFacePresent($file);
            $faceDetected = true;
        }

        $path = $this->storeCompressedOrOriginal($file);

        $wantsPrimary = ! $forceSecondary && $setPrimary;
        $canBePrimary = $wantsPrimary && (
            $faceDetected === true
            || ($allowPrimaryWithoutFace && ! $this->photoAnalysisEnabled())
        );

        if ($wantsPrimary && ! $canBePrimary && $this->photoAnalysisEnabled()) {
            throw new BusinessRuleException(
                'A detectable face is required for the primary profile photo.',
                ApiErrorCode::ProfilePrimaryRequiresFace,
            );
        }

        if ($canBePrimary) {
            $user->profilePhotos()->update(['is_primary' => false]);
        }

        $photo = UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => $path,
            'sort_order' => $count,
            'is_primary' => $canBePrimary,
            'face_detected' => $faceDetected,
        ]);

        if ($canBePrimary) {
            $this->syncPrimaryAvatar($user, $photo);
        }

        $this->syncHasFaceInProfile($user);
        $this->afterGalleryMutation($user);

        return $photo->fresh();
    }

    /**
     * Soft-inspect + persist for onboarding: always stores the file; face_detected
     * may be true/false/null. Caller decides primary via applyAutoPrimaryFromFaces.
     */
    public function uploadWithSoftFaceDetect(
        User $user,
        UploadedFile $file,
        bool $setPrimary = false,
    ): UserProfilePhoto {
        $faceDetected = null;
        if ($this->photoAnalysisEnabled()) {
            $inspection = $this->faceDetector->inspectUploadedFile($file);
            $faceDetected = $inspection->faceDetected;
        }

        return $this->upload(
            $user,
            $file,
            setPrimary: $setPrimary && ($faceDetected === true || ! $this->photoAnalysisEnabled()),
            requireFaceGate: false,
            knownFaceDetected: $faceDetected,
            allowPrimaryWithoutFace: ! $this->photoAnalysisEnabled(),
            forceSecondary: false,
        );
    }

    /**
     * Ensure at most one primary = first gallery photo with face_detected=true
     * (by sort_order). If none have a face, clear all is_primary and avatar when
     * it pointed at a gallery row.
     */
    public function applyAutoPrimaryFromFaces(User $user): void
    {
        $photos = $user->profilePhotos()->orderBy('sort_order')->orderBy('id')->get();
        $facePrimary = $photos->first(fn (UserProfilePhoto $p) => $p->face_detected === true);

        if ($facePrimary !== null) {
            if (! $facePrimary->is_primary) {
                $user->profilePhotos()->where('id', '!=', $facePrimary->id)->update(['is_primary' => false]);
                $facePrimary->update(['is_primary' => true]);
                $this->syncPrimaryAvatar($user, $facePrimary->fresh());
            } else {
                $user->profilePhotos()->where('id', '!=', $facePrimary->id)->update(['is_primary' => false]);
            }
            $this->syncHasFaceInProfile($user);
            $this->afterGalleryMutation($user);

            return;
        }

        if ($photos->contains(fn (UserProfilePhoto $p) => $p->is_primary)) {
            $user->profilePhotos()->update(['is_primary' => false]);
        }

        $avatarPath = is_string($user->avatar_path) ? trim($user->avatar_path) : '';
        if ($avatarPath !== '' && $photos->contains(fn (UserProfilePhoto $p) => $p->storage_path === $avatarPath)) {
            $user->update(['avatar_path' => null]);
        }

        $this->syncHasFaceInProfile($user);
        $this->afterGalleryMutation($user);
    }

    private function storeCompressedOrOriginal(UploadedFile $file): string
    {
        $mime = (string) ($file->getMimeType() ?: 'image/jpeg');
        $realPath = $file->getRealPath();
        $compressed = is_string($realPath) && $realPath !== ''
            ? $this->imageCompressor->compressFile($realPath, $mime)
            : null;

        if ($compressed === null) {
            return $file->store('profile-photos', 'public');
        }

        $path = 'profile-photos/'.Str::uuid()->toString().'.'.$compressed['extension'];
        Storage::disk('public')->put($path, $compressed['contents']);

        return $path;
    }

    /**
     * Soft-delete a secondary gallery photo. Primary photos are not deletable
     * (replace via uploadPrimary / replacePrimary instead).
     */
    public function delete(User $user, UserProfilePhoto $photo): void
    {
        if ($photo->user_id !== $user->id) {
            throw new BusinessRuleException(
                'Photo not found.',
                ApiErrorCode::ProfilePhotoNotFound,
            );
        }

        if ($photo->is_primary) {
            throw new BusinessRuleException(
                'The primary profile photo cannot be deleted. Replace it with another photo that has a detectable face.',
                ApiErrorCode::ProfilePrimaryPhotoNotDeletable,
            );
        }

        $photo->delete();

        $this->syncHasFaceInProfile($user);
        $this->afterGalleryMutation($user);
    }

    /**
     * Hard-delete one gallery photo (row + file on the public disk).
     * If primary is removed, promote the next photo with face_detected=true or clear primary.
     */
    public function forceDeletePhoto(User $user, UserProfilePhoto $photo): void
    {
        if ($photo->user_id !== $user->id) {
            throw new BusinessRuleException(
                'Photo not found.',
                ApiErrorCode::ProfilePhotoNotFound,
            );
        }

        $wasPrimary = $photo->is_primary;
        $path = $photo->storage_path;

        Storage::disk('public')->delete($path);
        $photo->forceDelete();

        if ($wasPrimary) {
            $next = $user->profilePhotos()
                ->where('face_detected', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();

            if ($next) {
                $user->profilePhotos()->update(['is_primary' => false]);
                $next->update(['is_primary' => true]);
                $this->syncPrimaryAvatar($user, $next->fresh());
                $this->syncHasFaceInProfile($user);
                $this->afterGalleryMutation($user);

                return;
            }

            $user->profilePhotos()->update(['is_primary' => false]);
            $user->update([
                'avatar_path' => null,
                'has_face_in_profile' => false,
            ]);
            $this->afterGalleryMutation($user);

            return;
        }

        $this->syncHasFaceInProfile($user);
        $this->afterGalleryMutation($user);
    }

    /** Hard-delete every gallery photo (including soft-deleted) and clear avatar. */
    public function deleteAllForUser(User $user): void
    {
        $photos = $user->profilePhotos()->withTrashed()->get();
        foreach ($photos as $photo) {
            Storage::disk('public')->delete($photo->storage_path);
            $photo->forceDelete();
        }

        $user->update([
            'avatar_path' => null,
            'has_face_in_profile' => false,
        ]);

        $this->afterGalleryMutation($user);
    }

    public function setPrimary(User $user, UserProfilePhoto $photo): UserProfilePhoto
    {
        if ($photo->user_id !== $user->id) {
            throw new BusinessRuleException(
                'Photo not found.',
                ApiErrorCode::ProfilePhotoNotFound,
            );
        }

        if ($this->photoAnalysisEnabled() && $photo->face_detected !== true) {
            throw new BusinessRuleException(
                'A detectable face is required for the primary profile photo.',
                ApiErrorCode::ProfilePrimaryRequiresFace,
            );
        }

        $user->profilePhotos()->update(['is_primary' => false]);
        $photo->update(['is_primary' => true]);
        $this->syncPrimaryAvatar($user, $photo->fresh());
        $this->syncHasFaceInProfile($user);
        $this->afterGalleryMutation($user);

        return $photo->fresh();
    }

    public function hasPrimaryWithFace(User $user): bool
    {
        if (! $this->photoAnalysisEnabled()) {
            return $user->profilePhotos()->where('is_primary', true)->exists();
        }

        return $user->profilePhotos()
            ->where('is_primary', true)
            ->where('face_detected', true)
            ->exists();
    }

    public function primaryPhoto(User $user): ?UserProfilePhoto
    {
        return $user->profilePhotos()->where('is_primary', true)->first();
    }

    public function syncPrimaryAvatar(User $user, UserProfilePhoto $photo): void
    {
        $user->update(['avatar_path' => $photo->storage_path]);
    }

    /**
     * true iff the user has a primary gallery photo with face_detected=true
     * (or any primary when the face gate is off). No primary → false.
     */
    public function syncHasFaceInProfile(User $user): void
    {
        $hasFace = $this->hasPrimaryWithFace($user);
        if ((bool) $user->has_face_in_profile !== $hasFace) {
            $user->update(['has_face_in_profile' => $hasFace]);
        }
    }

    /**
     * Idempotent primary-face policy repair for one user (backfill / migration).
     */
    public function repairPrimaryFacePolicy(User $user): void
    {
        $this->applyAutoPrimaryFromFaces($user);
    }

    public function publicUrl(UserProfilePhoto $photo): string
    {
        return Storage::disk('public')->url($photo->storage_path);
    }

    /**
     * Clear users.avatar_path when it is not a gallery row (legacy avatars/ or remote URL).
     * Restores avatar_path from the current primary gallery photo when one exists.
     */
    public function clearOrphanAvatar(User $user): void
    {
        $path = is_string($user->avatar_path) ? trim($user->avatar_path) : '';
        if ($path === '') {
            return;
        }

        $matchedGallery = $user->profilePhotos()
            ->where('storage_path', $path)
            ->exists();

        if ($matchedGallery) {
            return;
        }

        $user->update(['avatar_path' => null]);

        if (! self::isRemoteAvatarPath($path) && Storage::disk('public')->exists($path)) {
            $stillReferenced = UserProfilePhoto::query()
                ->withTrashed()
                ->where('storage_path', $path)
                ->exists();
            if (! $stillReferenced) {
                Storage::disk('public')->delete($path);
            }
        }

        $primary = $this->primaryPhoto($user)
            ?? $user->profilePhotos()->orderBy('sort_order')->orderBy('id')->first();
        if ($primary !== null) {
            $this->syncPrimaryAvatar($user, $primary);
        }

        $this->syncHasFaceInProfile($user);
        $this->forgetCaches($user);
    }

    /**
     * Promote the current orphan avatar_path into user_profile_photos so gallery scan owns it.
     * Local paths are linked as-is; remote URLs are downloaded onto the public disk first.
     */
    public function promoteOrphanAvatarToGallery(User $user, bool $faceDetected = true): ?UserProfilePhoto
    {
        $path = is_string($user->avatar_path) ? trim($user->avatar_path) : '';
        if ($path === '') {
            return null;
        }

        $existing = $user->profilePhotos()->where('storage_path', $path)->first();
        if ($existing !== null) {
            if ($existing->face_detected !== $faceDetected) {
                $existing->update(['face_detected' => $faceDetected]);
            }
            $this->setPrimary($user, $existing);
            $this->syncHasFaceInProfile($user);

            return $existing->fresh();
        }

        $storagePath = $path;
        if (self::isRemoteAvatarPath($path)) {
            $downloaded = $this->downloadRemoteAvatarToDisk($path);
            if ($downloaded === null) {
                return null;
            }
            $storagePath = $downloaded;
        } elseif (! Storage::disk('public')->exists($path)) {
            return null;
        }

        $maxSort = (int) $user->profilePhotos()->max('sort_order');
        $photo = $user->profilePhotos()->create([
            'storage_path' => $storagePath,
            'sort_order' => $maxSort + 1,
            'is_primary' => false,
            'face_detected' => $faceDetected,
        ]);

        $this->setPrimary($user, $photo);
        $this->syncHasFaceInProfile($user);

        return $photo->fresh();
    }

    public static function isRemoteAvatarPath(string $path): bool
    {
        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://');
    }

    public static function publicAvatarUrl(string $path): string
    {
        if (self::isRemoteAvatarPath($path)) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    private function downloadRemoteAvatarToDisk(string $url): ?string
    {
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(15)
                ->withHeaders(['User-Agent' => 'NahsenasAdminFaceDetection/1.0'])
                ->get($url);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->body();
        if ($body === '' || strlen($body) > 8_000_000) {
            return null;
        }

        $ext = 'jpg';
        $pathExt = pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION);
        if (is_string($pathExt) && preg_match('/^(jpe?g|png|webp|gif)$/i', $pathExt) === 1) {
            $ext = strtolower($pathExt) === 'jpeg' ? 'jpg' : strtolower($pathExt);
        }

        $storagePath = 'profile-photos/'.Str::uuid()->toString().'.'.$ext;
        Storage::disk('public')->put($storagePath, $body);

        return $storagePath;
    }

    private function afterGalleryMutation(User $user): void
    {
        $this->syncProfileCompletion($user);
        $this->forgetCaches($user);
    }

    private function syncProfileCompletion(User $user): void
    {
        $fresh = $user->fresh(['ownTags', 'moreInfo', 'profilePhotos', 'tags']) ?? $user;
        $this->profileCompletion->sync($fresh);
    }

    private function forgetCaches(User $user): void
    {
        $this->memberCaches->forgetForUser((int) $user->id);
        app(ProfileService::class)->warmOwn($user);
        app(MiniappBootstrapCacheInvalidator::class)->refreshBootstrap($user);
    }
}
