<?php

namespace Database\Factories;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Enums\Platform;
use App\Enums\VerificationStatus;
use App\Models\User;
use App\Models\UserPlatform;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'display_name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'password' => null,
            'gender' => $this->faker->randomElement(Gender::cases()),
            'birth_date' => $this->faker->dateTimeBetween('-40 years', '-20 years'),
            'verification_status' => VerificationStatus::Unverified,
            'active_platform' => Platform::Web,
            'active_platform_at' => now(),
            'onboarding_completed' => false,
            'profile_completed' => false,
            'profile_completion_version' => null,
            'has_face_in_profile' => false,
            'last_active_at' => now(),

            'account_status' => AccountStatus::Active,
        ];
    }

    public function withPrimaryFace(): static
    {
        return $this->state(fn () => ['has_face_in_profile' => true])->afterCreating(function (User $user): void {
            if ($user->profilePhotos()->where('is_primary', true)->exists()) {
                return;
            }

            $path = 'profile-photos/factory-primary-'.$user->id.'.jpg';
            $user->profilePhotos()->create([
                'storage_path' => $path,
                'sort_order' => 0,
                'is_primary' => true,
                'face_detected' => true,
            ]);

            $user->update([
                'avatar_path' => $path,
                'has_face_in_profile' => true,
            ]);
        });
    }

    public function withWallet(int $balance = 100): static
    {
        unset($balance);

        return $this;
    }

    public function withPlatform(Platform $platform, ?string $externalId = null): static
    {
        return $this->afterCreating(function (User $user) use ($platform, $externalId): void {
            UserPlatform::query()->create([
                'user_id' => $user->id,
                'platform' => $platform,
                'external_user_id' => $externalId ?? $this->faker->uuid(),
                'platform_metadata' => [],
                'linked_at' => now(),
                'last_seen_at' => now(),
            ]);
        });
    }
}
