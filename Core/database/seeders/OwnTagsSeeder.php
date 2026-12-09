<?php

namespace Database\Seeders;

use App\Services\OwnTags\OwnTagAppearanceMigrator;
use App\Services\OwnTags\OwnTagCatalogService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Bus;
use RuntimeException;

/**
 * Upserts the curated own-tags starter pack from database/data/own-tags/all.json.
 * Idempotent — safe to re-run locally or in any environment after migrations.
 */
class OwnTagsSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/own-tags/all.json');
        if (! is_file($path)) {
            throw new RuntimeException("Own tags dataset missing: {$path}");
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded) || ! isset($decoded['rows']) || ! is_array($decoded['rows'])) {
            throw new RuntimeException("Own tags dataset invalid JSON shape: {$path}");
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $decoded['rows'];
        if ($rows === []) {
            throw new RuntimeException("Own tags dataset has no rows: {$path}");
        }

        // Groups must exist before Appearance rows with group_slug are upserted.
        app(OwnTagAppearanceMigrator::class)->seedGroups();

        // Avoid firing TranslateTagJob for every new tag during seed (provider noise / queue flood).
        Bus::fake();

        $result = app(OwnTagCatalogService::class)->bulkUpsert($rows);

        $this->command?->info(sprintf(
            'Own tags seeded: upserted=%d skipped=%d (from %d dataset rows).',
            $result['upserted'],
            $result['skipped'],
            count($rows),
        ));
    }
}
