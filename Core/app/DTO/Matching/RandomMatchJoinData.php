<?php

namespace App\DTO\Matching;

use App\Enums\MatchPreference;

readonly class RandomMatchJoinData
{
    public function __construct(
        public ?MatchPreference $matchPreference = null,
        public ?int $ageMin = null,
        public ?int $ageMax = null,
        public ?int $filterProvinceId = null,
        public ?int $filterCityId = null,
        /** @var list<int>|null */
        public ?array $desiredTagIds = null,
    ) {}

    public function hasQueueFilters(): bool
    {
        return $this->matchPreference !== null
            || $this->usesAgeFilter()
            || $this->usesProvinceFilter()
            || $this->usesCityFilter()
            || $this->usesTagFilter();
    }

    public function usesAgeFilter(): bool
    {
        return $this->ageMin !== null || $this->ageMax !== null;
    }

    public function usesProvinceFilter(): bool
    {
        return $this->filterProvinceId !== null;
    }

    public function usesCityFilter(): bool
    {
        return $this->filterCityId !== null;
    }

    public function usesTagFilter(): bool
    {
        return $this->desiredTagIds !== null && $this->desiredTagIds !== [];
    }
}
