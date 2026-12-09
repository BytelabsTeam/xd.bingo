<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use Illuminate\Database\Seeder;

class IranLocationsSeeder extends Seeder
{
    public function run(): void
    {
        $iran = Country::query()->updateOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );

        $path = database_path('data/iran_provinces.json');
        $provinces = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        foreach ($provinces as $index => $row) {
            $province = Province::query()->updateOrCreate(
                ['slug' => $row['slug']],
                [
                    'country_id' => $iran->id,
                    'name' => $row['name'],
                    'sort_order' => $index + 1,
                ]
            );

            foreach ($row['cities'] as $cityIndex => $city) {
                City::query()->updateOrCreate(
                    [
                        'province_id' => $province->id,
                        'name' => $city['name'],
                    ],
                    [
                        'slug' => $city['slug'],
                        'sort_order' => $cityIndex + 1,
                    ]
                );
            }
        }
    }
}
