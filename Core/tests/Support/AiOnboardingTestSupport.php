<?php

namespace Tests\Support;

use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\AiOnboardingStep;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Settings\ProductSettingsService;

class AiOnboardingTestSupport
{
    /**
     * Legacy flow tests that assert chat tag_collection immediately after location
     * can opt out of Self Appearance and the post-location hardcoded gate.
     */
    public static function disableDeterministicAppearanceStep(): void
    {
        AiOnboardingStep::query()
            ->whereIn('key', ['self_appearance', 'startConversionAfterLocation', 'looking_for'])
            ->update(['enabled' => false]);

        app(OnboardingStepRegistry::class)->flushCache();
    }

    /**
     * Re-enable the post-location hardcoded gate (kept disabled by
     * {@see disableDeterministicAppearanceStep()}) with optional overlay fields.
     *
     * @param  array<string, mixed>  $overlay
     */
    public static function enablePostLocationHardcoded(array $overlay = []): void
    {
        AiOnboardingStep::query()->where('key', 'startConversionAfterLocation')->update(array_merge([
            'enabled' => true,
        ], $overlay));

        app(OnboardingStepRegistry::class)->flushCache();
    }

    /**
     * Progress entries that mark every tag_collection block in the locked production flow answered.
     *
     * @return array<string, array{answered: bool}>
     */
    public static function answeredTagBlockProgress(): array
    {
        return [
            'self_tags_life_values' => ['answered' => true],
            'desired_tags_appearance' => ['answered' => true],
            'desired_tags_preferences' => ['answered' => true],
        ];
    }

    /**
     * Progress that leaves only the last desired tag block open (photo may still be next after it).
     *
     * @return array<string, array{answered: bool}>
     */
    public static function progressBeforeLastDesiredBlock(): array
    {
        return [
            'self_tags_life_values' => ['answered' => true],
            'desired_tags_appearance' => ['answered' => true],
        ];
    }

    public static function firstTagPhaseKeyAfterLocation(): string
    {
        return 'self_tags_life_values';
    }

    public static function secondTagPhaseKeyAfterLocation(): string
    {
        return 'desired_tags_appearance';
    }

    /**
     * Seed one active catalog Tag per collectable type so log-provider extraction can resolve.
     */
    public static function seedMockCatalogTags(): void
    {
        foreach (TagType::collectableCases() as $type) {
            $name = "Mock {$type->value}";
            Tag::query()->firstOrCreate(
                [
                    'name_normalized' => mb_strtolower($name),
                    'type' => $type,
                ],
                [
                    'name' => $name,
                    'is_active' => true,
                    'sort_order' => 0,
                ],
            );
        }
    }

    public static function seedLocation(User $user): User
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'Test Province',
            'slug' => 'test-province-'.uniqid(),
            'sort_order' => 1,
        ]);
        $city = City::query()->create([
            'province_id' => $province->id,
            'name' => 'Test City',
            'slug' => 'test-city-'.uniqid(),
            'sort_order' => 1,
        ]);
        $user->update([
            'province_id' => $province->id,
            'city_id' => $city->id,
            'looking_for' => $user->looking_for ?? \App\Enums\LookingFor::Friendship,
        ]);

        return $user->fresh();
    }

    public static function fulfillRequirements(User $user, ?ProductSettingsService $settings = null): User
    {
        $settings ??= app(ProductSettingsService::class);
        $requirements = app(\App\Services\Ai\AiOnboardingRequirementsService::class);

        $updates = [];
        if ($user->birth_date === null) {
            $updates['birth_date'] = now()->subYears(25)->toDateString();
        }
        if ($user->looking_for === null) {
            $updates['looking_for'] = \App\Enums\LookingFor::Friendship;
        }
        if ($updates !== []) {
            $user->update($updates);
        }

        $fixed = $requirements->resolvedFixedQuestions();
        if (in_array('province_id', $fixed, true) && $user->province_id === null) {
            $country = Country::query()->firstOrCreate(
                ['slug' => 'iran'],
                ['name' => 'ایران', 'sort_order' => 1],
            );
            $province = Province::query()->create([
                'country_id' => $country->id,
                'name' => 'Test Province',
                'slug' => 'test-province-'.uniqid(),
                'sort_order' => 1,
            ]);
            $city = City::query()->create([
                'province_id' => $province->id,
                'name' => 'Test City',
                'slug' => 'test-city-'.uniqid(),
                'sort_order' => 1,
            ]);
            $user->update([
                'province_id' => $province->id,
                'city_id' => $city->id,
            ]);
        }

        if (! $user->profilePhotos()->where('is_primary', true)->exists()) {
            UserProfilePhoto::query()->create([
                'user_id' => $user->id,
                'storage_path' => 'profile-photos/test.jpg',
                'sort_order' => 0,
                'is_primary' => true,
                'face_detected' => true,
            ]);
            $user->update([
                'avatar_path' => 'profile-photos/test.jpg',
                'has_face_in_profile' => true,
            ]);
        }

        $minTags = $requirements->resolvedMinTagsPerType();

        foreach (TagType::collectableCases() as $type) {
            $required = (int) ($minTags[$type->value] ?? 0);
            for ($i = 0; $i < $required; $i++) {
                foreach ([TagAssignmentType::Self, TagAssignmentType::Desired] as $assignment) {
                    $name = "{$type->value} {$assignment->value} {$i}";
                    $tag = Tag::query()->firstOrCreate(
                        [
                            'name_normalized' => strtolower($name),
                            'type' => $type,
                        ],
                        ['name' => $name],
                    );

                    $user->tags()->syncWithoutDetaching([
                        $tag->id => [
                            'assignment_type' => $assignment->value,
                            'source' => TagSource::AiOnboarding->value,
                        ],
                    ]);
                }
            }
        }

        for ($i = 0; $i < 3; $i++) {
            $name = "Behavior fixture {$i}";
            $tag = Tag::query()->firstOrCreate(
                [
                    'name_normalized' => strtolower($name),
                    'type' => TagType::Behavior,
                ],
                ['name' => $name],
            );

            $user->tags()->syncWithoutDetaching([
                $tag->id => [
                    'assignment_type' => TagAssignmentType::Self->value,
                    'source' => TagSource::BehaviorSynthesis->value,
                ],
            ]);
        }

        return $user->fresh();
    }
}
