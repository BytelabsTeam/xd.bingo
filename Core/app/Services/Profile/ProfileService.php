<?php

namespace App\Services\Profile;

use App\DTO\Profile\ProfileUpdateData;
use App\Enums\ProductSettingKey;
use App\Enums\VerificationStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\OwnTagResource;
use App\Http\Resources\ProfileResource;
use App\Models\City;
use App\Models\User;
use App\Models\UserMoreInfo;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Ai\AiOnboardingService;
use App\Services\FaceDetection\FaceDetectorClient;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Services\OwnTags\OwnTagAssignmentService;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use App\Support\ReadModelPayloadNormalizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class ProfileService
{
    public function __construct(
        private readonly AiOnboardingService $aiOnboarding,
        private readonly ProfileResponseCache $profileCache,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
        private readonly OwnTagAssignmentService $ownTags,
        private readonly ProfileCompletionService $profileCompletion,
        private readonly FaceDetectorClient $faceDetector,
        private readonly ProductSettingsService $settings,
    ) {}

    public function get(User $user): ProfileResource|array
    {
        $cached = $this->profileCache->getOwn((int) $user->id);
        if ($cached !== null) {
            // Break / boost change without a full profile warm — overlay live columns.
            $fresh = $user->fresh() ?? $user;
            $cached['break_enabled'] = (bool) $fresh->break_enabled;
            $cached['boost_expires_at'] = $fresh->boost_expires_at?->toIso8601String();

            return $cached;
        }

        return $this->warmOwn($user);
    }

    public function getPayload(User $user): array
    {
        $result = $this->get($user);
        $payload = $result instanceof ProfileResource ? $result->resolve() : $result;

        return ReadModelPayloadNormalizer::toPlainArray($payload);
    }

    /**
     * Rebuild and write-through the forever own-profile cache.
     */
    public function warmOwn(User $user): ProfileResource
    {
        $fresh = $user->fresh(['province', 'city', 'profilePhotos', 'ownTags', 'desiredTags', 'moreInfo'])
            ?? $user->load(['province', 'city', 'profilePhotos', 'ownTags', 'desiredTags', 'moreInfo']);

        $resource = new ProfileResource($fresh);
        $this->profileCache->putOwn(
            (int) $fresh->id,
            ReadModelPayloadNormalizer::toPlainArray($resource->resolve()),
        );

        return $resource;
    }

    /**
     * @return array{
     *     education: array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>},
     *     exercise: array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>},
     *     drinking: array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>},
     *     smoking: array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>},
     *     text_fields: array{
     *         job: array{max_length: int, nullable: bool},
     *         field_of_study: array{max_length: int, nullable: bool}
     *     }
     * }
     */
    public function moreInfoOptions(): array
    {
        return app(ProfileMoreInfoOptionsService::class)->catalog();
    }

    /**
     * Partner-preference (Desired) tags for the dedicated edit page.
     *
     * @return array{
     *     desired_tags: list<array<string, mixed>>,
     *     desired_own_tag_ids: list<int>,
     *     partner_gender: string|null,
     *     max_per_user: int|null
     * }
     */
    public function getDesiredTags(User $user): array
    {
        $fresh = $user->fresh(['desiredTags.group']) ?? $user->load(['desiredTags.group']);

        return $this->desiredTagsPayload($fresh);
    }

    /**
     * Authoritatively replace collectable Desired tags (stamps UserOwn).
     *
     * @param  list<int>  $desiredOwnTagIds
     * @return array{
     *     desired_tags: list<array<string, mixed>>,
     *     desired_own_tag_ids: list<int>,
     *     partner_gender: string|null,
     *     max_per_user: int|null
     * }
     */
    public function updateDesiredTags(User $user, array $desiredOwnTagIds): array
    {
        $this->ownTags->syncDesiredForUser($user, $desiredOwnTagIds);
        $this->profileCache->forgetOwn((int) $user->id);
        $this->memberCaches->forgetForUser((int) $user->id);

        $fresh = $user->fresh(['desiredTags.group']) ?? $user->load(['desiredTags.group']);

        return $this->desiredTagsPayload($fresh);
    }

    /**
     * @return array{
     *     desired_tags: list<array<string, mixed>>,
     *     desired_own_tag_ids: list<int>,
     *     partner_gender: string|null,
     *     max_per_user: int|null
     * }
     */
    private function desiredTagsPayload(User $user): array
    {
        $tags = $user->desiredTags;
        $resolved = OwnTagResource::collection($tags)->resolve();

        return [
            'desired_tags' => $resolved,
            'desired_own_tag_ids' => array_values(array_map(
                static fn (array $tag): int => (int) $tag['id'],
                $resolved,
            )),
            'partner_gender' => $this->ownTags->partnerGenderFor($user)?->value,
            'max_per_user' => $this->ownTags->maxPerUser(),
        ];
    }

    public function update(User $user, ProfileUpdateData $data): ProfileResource
    {
        $attributes = $data->toModelAttributes();

        if ($user->verification_status === VerificationStatus::Verified) {
            $locked = ['gender', 'birth_date'];
            foreach ($locked as $field) {
                if (array_key_exists($field, $attributes) && $attributes[$field] != $user->{$field}) {
                    throw new BusinessRuleException(
                        'This field cannot be changed after verification.',
                        ApiErrorCode::ProfileFieldLocked,
                        ['field' => $field],
                    );
                }
            }
        }

        if (isset($attributes['city_id'], $attributes['province_id'])) {
            $this->assertCityInProvince((int) $attributes['city_id'], (int) $attributes['province_id']);
        } elseif (isset($attributes['city_id'])) {
            $provinceId = $attributes['province_id'] ?? $user->province_id;
            if ($provinceId) {
                $this->assertCityInProvince((int) $attributes['city_id'], (int) $provinceId);
            }
        }

        if ($attributes !== []) {
            $user->update($attributes);
        }

        if ($data->ownTagIds !== null) {
            $this->ownTags->syncForUser($user, $data->ownTagIds);
        }

        if ($data->hasMoreInfoUpdates()) {
            UserMoreInfo::query()->updateOrCreate(
                ['user_id' => $user->id],
                $data->toMoreInfoAttributes(),
            );
        }

        $user = $user->fresh(['ownTags', 'desiredTags', 'moreInfo', 'profilePhotos', 'tags']) ?? $user;
        $this->profileCompletion->sync($user);

        $this->profileCache->forgetPublicForTarget((int) $user->id);
        $this->memberCaches->forgetForUser((int) $user->id);
        $fresh = $user->fresh(['province', 'city', 'profilePhotos', 'ownTags', 'desiredTags', 'moreInfo']);
        $this->warmOwn($fresh);
        $this->refreshBootstrap($fresh);

        return new ProfileResource($fresh);
    }

    public function uploadAvatar(User $user, UploadedFile $file): ProfileResource
    {
        $gateOn = (bool) $this->settings->get(ProductSettingKey::AiOnboardingPhotoAnalysisEnabled, true);
        if ($gateOn) {
            $this->faceDetector->assertFacePresent($file);
        }

        $path = $file->store('avatars', 'public');
        $user->update(['avatar_path' => $path]);
        $this->memberCaches->forgetForUser((int) $user->id);
        $fresh = $user->fresh(['province', 'city', 'profilePhotos', 'ownTags', 'desiredTags', 'moreInfo']);
        $this->warmOwn($fresh);
        $this->refreshBootstrap($fresh);

        return new ProfileResource($fresh);
    }

    public function completeOnboarding(User $user): ProfileResource
    {
        if ($user->onboarding_completed) {
            $loaded = $user->load(['province', 'city', 'profilePhotos', 'ownTags', 'desiredTags', 'moreInfo']);

            return new ProfileResource($loaded);
        }

        $this->aiOnboarding->tryComplete($user);
        $this->memberCaches->forgetForUser((int) $user->id);
        $fresh = $user->fresh(['province', 'city', 'profilePhotos', 'ownTags', 'desiredTags', 'moreInfo']);
        $this->warmOwn($fresh);
        $this->refreshBootstrap($fresh);

        return new ProfileResource($fresh);
    }

    public function ensureAnonymousLinkSlug(User $user): string
    {
        if ($user->anonymous_link_slug) {
            return $user->anonymous_link_slug;
        }

        do {
            $slug = Str::lower(Str::random(12));
        } while (User::query()->where('anonymous_link_slug', $slug)->exists());

        $user->update(['anonymous_link_slug' => $slug]);

        return $slug;
    }

    public function regenerateAnonymousLinkSlug(User $user): string
    {
        do {
            $slug = Str::lower(Str::random(12));
        } while (User::query()->where('anonymous_link_slug', $slug)->where('id', '!=', $user->id)->exists());

        $user->update(['anonymous_link_slug' => $slug]);

        return $slug;
    }

    private function refreshBootstrap(User $user): void
    {
        app(MiniappBootstrapCacheInvalidator::class)->refreshBootstrap($user);
    }

    private function assertCityInProvince(int $cityId, int $provinceId): void
    {
        $exists = City::query()
            ->where('id', $cityId)
            ->where('province_id', $provinceId)
            ->exists();

        if (! $exists) {
            throw new BusinessRuleException(
                'The selected city does not belong to this province.',
                ApiErrorCode::ProfileCityProvinceMismatch,
            );
        }
    }
}
