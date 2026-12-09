<?php

namespace Database\Seeders;

use App\Models\QuizBattleCategory;
use Illuminate\Database\Seeder;

class QuizBattleCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['slug' => 'general-knowledge', 'title_fa' => 'اطلاعات عمومی', 'sort_order' => 10],
            ['slug' => 'sports', 'title_fa' => 'ورزش', 'sort_order' => 20],
            ['slug' => 'football', 'title_fa' => 'فوتبالی', 'sort_order' => 30],
            ['slug' => 'science-tech', 'title_fa' => 'علم و تکنولوژی', 'sort_order' => 40],
            ['slug' => 'geography', 'title_fa' => 'جغرافیا', 'sort_order' => 50],
            ['slug' => 'food-cooking', 'title_fa' => 'غذا و آشپزی', 'sort_order' => 60],
            ['slug' => 'brands', 'title_fa' => 'برندها', 'sort_order' => 70],
            ['slug' => 'english', 'title_fa' => 'زبان انگلیسی', 'sort_order' => 80],
            ['slug' => 'history-iran', 'title_fa' => 'تاریخ', 'sort_order' => 90],
            ['slug' => 'cinema', 'title_fa' => 'فیلم و سینما', 'sort_order' => 100],
        ];

        foreach ($categories as $category) {
            QuizBattleCategory::query()->updateOrCreate(
                ['slug' => $category['slug']],
                [
                    'title_fa' => $category['title_fa'],
                    'sort_order' => $category['sort_order'],
                    'is_active' => true,
                ],
            );
        }
    }
}
