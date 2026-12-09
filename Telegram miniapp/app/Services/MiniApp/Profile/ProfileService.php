<?php

namespace App\Services\MiniApp\Profile;

use App\Contracts\Core\ProfileClientInterface;
use App\Enums\Gender;
use App\Services\MiniApp\Location\LocationResolver;
use App\Services\MiniApp\Location\LocationService;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\MiniApp\Support\RandomSearchAckStore;
use App\Services\MiniApp\Support\SafelyResolves;
use App\Support\JalaliCalendar;

class ProfileService
{
    use SafelyResolves;

    public function __construct(
        private readonly ProfileClientInterface $profile,
        private readonly MemberResponseMapper $mapper,
        private readonly LocationResolver $locations,
        private readonly LocationService $locationCatalog,
        private readonly RandomSearchAckStore $randomSearchAck,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateProfile(string $externalUserId, array $input): array
    {
        $before = $this->profile->getProfile($externalUserId);
        $wasComplete = $this->mapper->isProfileComplete($before);

        $payload = $this->buildProfilePayload($input);
        $updated = $payload !== []
            ? $this->profile->updateProfile($externalUserId, $payload)
            : $before;

        $isComplete = $this->mapper->isProfileComplete($updated);

        if ($isComplete && ! $wasComplete) {
            try {
                $this->profile->completeOnboarding($externalUserId);
            } catch (\Throwable) {
            }

            $updated = $this->safe(fn () => $this->profile->getProfile($externalUserId), $updated);
        }

        if (is_array($updated) && $updated !== []) {
            $updated = $this->locations->enrichProfile($updated);
        }

        return $this->mapper->mapProfileSaveResponse($updated);
    }

    public function setGender(string $externalUserId, string $gender): array
    {
        $normalized = match (strtolower($gender)) {
            'male' => Gender::Male->value,
            'female' => Gender::Female->value,
            'other' => Gender::Other->value,
            default => $gender,
        };

        $updated = $this->profile->updateProfile($externalUserId, ['gender' => $normalized]);

        return [
            'profile' => $this->mapper->mapOwnProfile($updated),
        ];
    }

    public function randomSearchIncompleteAck(string $externalUserId): array
    {
        $this->randomSearchAck->acknowledge($externalUserId);

        return [
            'random_search_incomplete_profile_ack' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function buildProfilePayload(array $input): array
    {
        $payload = [];

        if (array_key_exists('display_name', $input)) {
            $payload['display_name'] = trim((string) $input['display_name']);
        }

        if (array_key_exists('gender', $input) && $input['gender'] !== '') {
            $payload['gender'] = match (strtolower((string) $input['gender'])) {
                'male' => Gender::Male->value,
                'female' => Gender::Female->value,
                'other' => Gender::Other->value,
                default => (string) $input['gender'],
            };
        }

        $birthYear = array_key_exists('birth_year', $input) ? (int) $input['birth_year'] : 0;
        $birthMonth = array_key_exists('birth_month', $input) ? (int) $input['birth_month'] : 0;
        $birthDay = array_key_exists('birth_day', $input) ? (int) $input['birth_day'] : 0;

        if ($birthYear > 0 && $birthMonth > 0 && $birthDay > 0) {
            $payload['birth_date'] = JalaliCalendar::gregorianDateStringFromJalaliParts(
                $birthYear,
                $birthMonth,
                $birthDay,
            );
        }

        $provinceSlug = $input['province'] ?? null;
        $citySlug = $input['city'] ?? null;

        if (is_string($provinceSlug) && $provinceSlug !== '') {
            $provinceId = $this->resolveProvinceId($provinceSlug);
            if ($provinceId !== null) {
                $payload['province_id'] = $provinceId;
            }
        }

        if (is_string($citySlug) && $citySlug !== '' && isset($payload['province_id'])) {
            $cityId = $this->resolveCityId((int) $payload['province_id'], $citySlug);
            if ($cityId !== null) {
                $payload['city_id'] = $cityId;
            }
        }

        if (array_key_exists('bio', $input)) {
            $payload['bio'] = trim((string) $input['bio']);
        }

        if (array_key_exists('looking_for', $input) && $input['looking_for'] !== '' && $input['looking_for'] !== null) {
            $lookingFor = (string) $input['looking_for'];
            if (in_array($lookingFor, ['Marriage', 'LongTerm', 'ShortTerm', 'Casual', 'Friendship', 'Undecided'], true)) {
                $payload['looking_for'] = $lookingFor;
            }
        }

        return $payload;
    }

    protected function resolveProvinceId(string $slug): ?int
    {
        $provinces = $this->locationCatalog->provinces()['provinces'] ?? [];

        foreach ($provinces as $province) {
            if (($province['name_en'] ?? '') === $slug) {
                return (int) ($province['id'] ?? 0);
            }
        }

        return null;
    }

    protected function resolveCityId(int $provinceId, string $slug): ?int
    {
        $cities = $this->locationCatalog->cities($provinceId)['cities'] ?? [];

        foreach ($cities as $city) {
            if (($city['name_en'] ?? '') === $slug) {
                return (int) ($city['id'] ?? 0);
            }
        }

        return null;
    }
}
