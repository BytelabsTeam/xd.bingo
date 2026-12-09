<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\UserProfilePhoto;

trait EnsuresPrimaryFace
{
    protected function ensurePrimaryFace(User $user): User
    {
        if ($user->profilePhotos()->where('is_primary', true)->where('face_detected', true)->exists()) {
            if (! $user->has_face_in_profile) {
                $user->update(['has_face_in_profile' => true]);
            }

            return $user->fresh();
        }

        $path = 'profile-photos/test-primary-'.$user->id.'.jpg';
        UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => $path,
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        $user->update([
            'avatar_path' => $path,
            'has_face_in_profile' => true,
        ]);

        return $user->fresh();
    }
}
