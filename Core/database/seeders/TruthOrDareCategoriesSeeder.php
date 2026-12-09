<?php

namespace Database\Seeders;

use App\Enums\TruthOrDareCategoryCode;
use App\Models\TruthOrDareQuestionCategory;
use Illuminate\Database\Seeder;

class TruthOrDareCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'code' => TruthOrDareCategoryCode::Truth,
                'name_en' => 'Truth',
                'name_fa' => 'حقیقت',
                'sort_order' => 1,
            ],
            [
                'code' => TruthOrDareCategoryCode::TruthAdult,
                'name_en' => 'Truth +18',
                'name_fa' => 'حقیقت +۱۸',
                'sort_order' => 2,
            ],
            [
                'code' => TruthOrDareCategoryCode::Dare,
                'name_en' => 'Dare',
                'name_fa' => 'جرأت',
                'sort_order' => 3,
            ],
            [
                'code' => TruthOrDareCategoryCode::DareAdult,
                'name_en' => 'Dare +18',
                'name_fa' => 'جرأت +۱۸',
                'sort_order' => 4,
            ],
        ];

        foreach ($categories as $category) {
            TruthOrDareQuestionCategory::query()->updateOrCreate(
                ['code' => $category['code']],
                [
                    'name_en' => $category['name_en'],
                    'name_fa' => $category['name_fa'],
                    'sort_order' => $category['sort_order'],
                    'is_active' => true,
                ],
            );
        }
    }
}
