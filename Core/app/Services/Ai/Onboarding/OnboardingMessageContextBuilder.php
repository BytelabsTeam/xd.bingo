<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\TagAssignmentType;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\Tag;
use App\Models\User;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use App\Services\Profile\ProfilePhotoService;
use App\Services\Tags\TagAssignmentService;

class OnboardingMessageContextBuilder
{
    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
        private readonly OnboardingMessageHelpers $helpers,
        private readonly ProfilePhotoService $photos,
    ) {}

    /**
     * Lean context for location extraction only.
     *
     * @return array<string, mixed>
     */
    public function buildLocationContext(User $user, string $locale): array
    {
        $userCountry = $user->province?->country?->name;

        $iranProvinces = null;
        if ($userCountry === null || $this->helpers->isIranCountry((string) $userCountry)) {
            $iranProvinces = Province::query()
                ->whereHas('country', fn ($q) => $q->where('slug', 'iran'))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit(31)
                ->get(['id', 'name'])
                ->map(fn (Province $province) => ['id' => $province->id, 'name' => $province->name])
                ->all();
        }

        return [
            'locale' => $locale,
            'user_country' => $userCountry,
            'iran_provinces_hint' => $iranProvinces,
            'location_catalog' => $this->buildLocationCatalog(),
            'iran_cities_catalog' => $this->buildIranCitiesCatalog(),
        ];
    }

    /** @return array<string, mixed> */
    public function buildProfileTextSynthesisContext(User $user, string $locale): array
    {
        $primary = $this->photos->primaryPhoto($user);
        $analysis = is_array($primary?->ai_analysis) ? $primary->ai_analysis : null;

        $self = $this->tagAssignments->forUserCollectable($user, TagAssignmentType::Self)
            ->map(fn (Tag $tag) => ['name' => $tag->name, 'type' => $tag->type->value])
            ->values()
            ->all();
        $desired = $this->tagAssignments->forUserCollectable($user, TagAssignmentType::Desired)
            ->map(fn (Tag $tag) => ['name' => $tag->name, 'type' => $tag->type->value])
            ->values()
            ->all();

        return [
            'locale' => $locale,
            'display_name' => $user->display_name,
            'gender' => $user->gender?->value,
            'collected_tags' => [
                'self' => $self,
                'desired' => $desired,
            ],
            'self_tags' => $self,
            'desired_tags' => $desired,
            'self_tags_list' => collect($self)->pluck('name')->filter()->implode('، '),
            'desired_tags_list' => collect($desired)->pluck('name')->filter()->implode('، '),
            'photo_summary' => $analysis['summary'] ?? null,
        ];
    }

    /** @return list<array{city_id: int, city_name: string, province_id: int, province_name: string}> */
    public function buildIranCitiesCatalog(): array
    {
        return City::query()
            ->with('province')
            ->whereHas('province.country', fn ($q) => $q->where('slug', 'iran'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(200)
            ->get()
            ->map(fn (City $city) => [
                'city_id' => $city->id,
                'city_name' => $city->name,
                'province_id' => $city->province_id,
                'province_name' => $city->province?->name ?? '',
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private function buildLocationCatalog(): array
    {
        $countries = Country::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name'])
            ->map(fn (Country $country) => ['id' => $country->id, 'name' => $country->name])
            ->all();

        return [
            'countries' => $countries,
        ];
    }
}
