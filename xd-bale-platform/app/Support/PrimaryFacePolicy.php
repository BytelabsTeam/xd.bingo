<?php

namespace App\Support;

final class PrimaryFacePolicy
{
    public const REQUIRED_CODE = 'profile.primary_face_required';

    public const DEPRECATED_MATCHING_CODE = 'matching.photo_face_required';

    public const NOT_DELETABLE_CODE = 'profile.primary_photo_not_deletable';

    public const REQUIRES_FACE_CODE = 'profile.primary_requires_face';

    public const NO_FACE_DETECTED_CODE = 'profile.no_face_detected';

    public const PHOTO_NOT_SKIPPABLE_CODE = 'onboarding.photo_not_skippable';

    public static function isSocialGateCode(?string $code): bool
    {
        return $code === self::REQUIRED_CODE || $code === self::DEPRECATED_MATCHING_CODE;
    }

    /**
     * @param  list<mixed>|null  $photos
     */
    public static function isReady(mixed $explicit, ?array $photos = null): bool
    {
        if (is_bool($explicit)) {
            return $explicit;
        }

        if (! is_array($photos)) {
            return false;
        }

        foreach ($photos as $photo) {
            if (! is_array($photo) || ($photo['is_primary'] ?? false) !== true) {
                continue;
            }

            return ($photo['face_detected'] ?? null) !== false;
        }

        return false;
    }
}
