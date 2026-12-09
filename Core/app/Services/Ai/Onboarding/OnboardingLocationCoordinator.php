<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\Gender;
use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use App\Services\Location\CityResolutionService;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Support\DisplayName;

class OnboardingLocationCoordinator
{
    public function __construct(
        private readonly CityResolutionService $cityResolution,
        private readonly OnboardingMessageHelpers $helpers,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
    ) {}

    /**
     * Build pending location candidate for confirmation UI.
     * Only returns a candidate when the place is in the local catalog or verified via geocoder.
     *
     * @param  array<string, mixed>  $aiProfileUpdates
     * @return array<string, string|int>
     */
    public function buildPendingLocation(string $userMessage, array $aiProfileUpdates): array
    {
        $cityId = isset($aiProfileUpdates['city_id']) ? (int) $aiProfileUpdates['city_id'] : 0;
        $provinceId = isset($aiProfileUpdates['province_id']) ? (int) $aiProfileUpdates['province_id'] : null;

        if ($cityId > 0) {
            $city = $this->cityResolution->resolveFromIds($cityId, $provinceId);
            if ($city !== null) {
                return array_merge(
                    $this->cityResolution->displayNamesForCity($city),
                    ['source' => 'catalog'],
                );
            }
        }

        $cityName = isset($aiProfileUpdates['city_name']) && is_string($aiProfileUpdates['city_name'])
            ? trim($aiProfileUpdates['city_name'])
            : '';

        if ($cityName === '') {
            $cityName = trim($userMessage);
        }

        if ($cityName === '' || mb_strlen($cityName) < 2) {
            return [];
        }

        $country = isset($aiProfileUpdates['country_name']) && is_string($aiProfileUpdates['country_name'])
            ? trim($aiProfileUpdates['country_name'])
            : '';
        $province = isset($aiProfileUpdates['province_name']) && is_string($aiProfileUpdates['province_name'])
            ? trim($aiProfileUpdates['province_name'])
            : '';

        if ($country === '') {
            $country = 'ایران';
        }

        $candidate = $this->cityResolution->findCandidate(
            $cityName,
            $province !== '' ? $province : null,
            $country,
        );

        return $candidate ?? [];
    }

    /** @param  array<string, mixed>  $updates */
    public function applyToUser(User $user, array $updates): void
    {
        $attrs = [];

        if (isset($updates['display_name']) && is_string($updates['display_name'])) {
            $displayName = trim($updates['display_name']);
            if (DisplayName::isValid($displayName)) {
                $attrs['display_name'] = $displayName;
            }
        }

        if (isset($updates['gender'])) {
            $gender = Gender::tryFrom((string) $updates['gender']);
            if ($gender !== null) {
                $attrs['gender'] = $gender;
            }
        }

        if (isset($updates['birth_date']) && is_string($updates['birth_date']) && $updates['birth_date'] !== '') {
            $attrs['birth_date'] = $updates['birth_date'];
        }

        $cityName = isset($updates['city_name']) && is_string($updates['city_name'])
            ? trim($updates['city_name'])
            : null;
        $provinceName = isset($updates['province_name']) && is_string($updates['province_name'])
            ? trim($updates['province_name'])
            : null;
        $countryName = isset($updates['country_name']) && is_string($updates['country_name'])
            ? trim($updates['country_name'])
            : null;

        if ($cityName === '') {
            $cityName = null;
        }
        if ($provinceName === '') {
            $provinceName = null;
        }
        if ($countryName === '') {
            $countryName = null;
        }

        $resolvedCity = null;

        if ($cityName !== null) {
            $resolvedCity = $this->cityResolution->resolve($cityName, $provinceName, $countryName);
        } else {
            $candidateCityId = isset($updates['city_id']) ? (int) $updates['city_id'] : 0;
            if ($candidateCityId > 0) {
                $candidateProvinceId = isset($updates['province_id']) ? (int) $updates['province_id'] : null;
                $resolvedCity = $this->cityResolution->resolveFromIds(
                    $candidateCityId,
                    $candidateProvinceId !== null && $candidateProvinceId > 0 ? $candidateProvinceId : null,
                );
            }
        }

        if ($resolvedCity !== null) {
            $attrs['city_id'] = $resolvedCity->id;
            $attrs['province_id'] = $resolvedCity->province_id;
        }

        if (isset($updates['bio']) && is_string($updates['bio'])) {
            $attrs['bio'] = $updates['bio'];
        }

        if ($attrs !== []) {
            $user->update($attrs);
            $this->memberCaches->forgetForUser((int) $user->id);
            app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($user->fresh() ?? $user);
        }
    }

    /** @param  array<string, mixed>  $updates */
    public function stripLocationFields(array $updates): array
    {
        unset(
            $updates['city_name'],
            $updates['province_name'],
            $updates['country_name'],
            $updates['city_id'],
            $updates['province_id'],
            $updates['source'],
            $updates['external_place_id'],
        );

        return $updates;
    }

    /** @param  array<string, string|int>  $pending */
    public function confirmationMessage(array $pending, string $locale): string
    {
        $country = (string) ($pending['country_name'] ?? '');
        $province = (string) ($pending['province_name'] ?? '');
        $city = (string) ($pending['city_name'] ?? '');
        $isIran = $this->helpers->isIranCountry($country);

        if ($locale === 'fa') {
            if ($isIran && $province !== '') {
                return "📍 شهر شما {$province}، {$city} درسته؟";
            }
            if ($isIran) {
                return "📍 شهر شما {$city} درسته؟";
            }

            return "📍 شهر شما {$country}، {$city} درسته؟";
        }

        if ($isIran && $province !== '') {
            return "📍 Is your city {$province}, {$city}?";
        }
        if ($isIran) {
            return "📍 Is your city {$city}?";
        }

        return "📍 Is your city {$country}, {$city}?";
    }
}
