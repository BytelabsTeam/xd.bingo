<?php

namespace Database\Seeders;

use App\Enums\RandomMatchFilterType as RandomMatchFilterTypeEnum;
use App\Models\RandomMatchFilterPrice;
use App\Models\RandomMatchFilterType;
use Illuminate\Database\Seeder;

class RandomMatchPricingSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => RandomMatchFilterTypeEnum::MatchPreference, 'label' => 'Gender preference', 'billable' => false, 'cost' => 0],
            ['code' => RandomMatchFilterTypeEnum::AgeRange, 'label' => 'Age range', 'billable' => true, 'cost' => 5],
            ['code' => RandomMatchFilterTypeEnum::Province, 'label' => 'Province filter', 'billable' => true, 'cost' => 8],
            ['code' => RandomMatchFilterTypeEnum::City, 'label' => 'City filter', 'billable' => true, 'cost' => 12],
            ['code' => RandomMatchFilterTypeEnum::TagPreference, 'label' => 'Tag preference', 'billable' => true, 'cost' => 15],
        ];

        foreach ($types as $row) {
            $type = RandomMatchFilterType::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'label' => $row['label'],
                    'is_billable' => $row['billable'],
                ]
            );

            RandomMatchFilterPrice::query()->updateOrCreate(
                [
                    'filter_type_id' => $type->id,
                    'effective_from' => now()->subDay(),
                ],
                [
                    'coin_cost' => $row['cost'],
                    'effective_until' => null,
                    'is_active' => true,
                ]
            );
        }
    }
}
