<?php

namespace Tests\Feature\Profile;

use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use Database\Seeders\OwnTagsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnTagsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_upserts_full_catalog_and_appearance_groups(): void
    {
        $this->seed(OwnTagsSeeder::class);

        $this->assertGreaterThanOrEqual(10, OwnTagGroup::query()->count());
        $this->assertTrue(OwnTagGroup::query()->where('slug', 'hair')->exists());

        $datasetCount = count(json_decode(
            (string) file_get_contents(database_path('data/own-tags/all.json')),
            true,
        )['rows']);

        $this->assertSame($datasetCount, OwnTag::query()->count());
        $this->assertTrue(
            OwnTag::query()->where('name', 'کچل')->where('is_active', true)->exists(),
        );
        $this->assertTrue(
            OwnTag::query()
                ->where('name', 'کچل')
                ->whereHas('group', static fn ($q) => $q->where('slug', 'hair'))
                ->exists(),
        );
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(OwnTagsSeeder::class);
        $count = OwnTag::query()->count();

        $this->seed(OwnTagsSeeder::class);

        $this->assertSame($count, OwnTag::query()->count());
    }
}
