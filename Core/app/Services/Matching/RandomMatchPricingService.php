<?php

namespace App\Services\Matching;

use App\DTO\Matching\RandomMatchJoinData;
use App\Enums\RandomMatchFilterType as RandomMatchFilterTypeEnum;
use Illuminate\Support\Collection;

class RandomMatchPricingService
{
    public function __construct(
        private readonly RandomMatchPricingCache $pricingCache,
    ) {}

    /**
     * @return array{total: int, lines: list<array{filter: string, label: string, coins: int, filter_type_id: int, filter_value: array<string, mixed>}>}
     */
    public function quoteForJoin(RandomMatchJoinData $data): array
    {
        $lines = [];
        $types = $this->pricingCache->typesByCode();

        if ($data->usesAgeFilter()) {
            $lines[] = $this->lineFor($types, RandomMatchFilterTypeEnum::AgeRange, [
                'age_min' => $data->ageMin,
                'age_max' => $data->ageMax,
            ]);
        }

        if ($data->usesProvinceFilter()) {
            $lines[] = $this->lineFor($types, RandomMatchFilterTypeEnum::Province, [
                'province_id' => $data->filterProvinceId,
            ]);
        }

        if ($data->usesCityFilter()) {
            $lines[] = $this->lineFor($types, RandomMatchFilterTypeEnum::City, [
                'city_id' => $data->filterCityId,
            ]);
        }

        if ($data->usesTagFilter()) {
            $lines[] = $this->lineFor($types, RandomMatchFilterTypeEnum::TagPreference, [
                'tag_ids' => $data->desiredTagIds,
            ]);
        }

        $total = (int) collect($lines)->sum('coins');

        return ['total' => $total, 'lines' => $lines];
    }

    /**
     * @param  Collection<string, array{id: int, label: string, is_billable: bool, coin_cost: int}>  $types
     * @param  array<string, mixed>  $value
     * @return array{filter: string, label: string, coins: int, filter_type_id: int, filter_value: array<string, mixed>}
     */
    private function lineFor(Collection $types, RandomMatchFilterTypeEnum $code, array $value): array
    {
        $type = $types->get($code->value);

        return [
            'filter' => $code->value,
            'label' => $type['label'] ?? $code->value,
            'coins' => 0,
            'filter_type_id' => $type['id'] ?? 0,
            'filter_value' => $value,
        ];
    }
}
