<?php

namespace Tests\Feature\Profile;

use App\Enums\TagType;
use App\Http\Requests\Api\Admin\AdminOwnTagBulkRequest;
use App\Support\OwnTagAppearanceGroups;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OwnTagsStarterPackDatasetTest extends TestCase
{
    private const DATASET_DIR = __DIR__.'/../../../database/data/own-tags';

    /** @return array<string, array{0: string}> */
    public static function categoryFileProvider(): array
    {
        return [
            'appearance' => ['appearance.json'],
            'personality' => ['personality.json'],
            'habits' => ['habits.json'],
            'lifestyle' => ['lifestyle.json'],
            'interests' => ['interests.json'],
            'values' => ['values.json'],
        ];
    }

    #[DataProvider('categoryFileProvider')]
    public function test_category_file_matches_bulk_import_schema(string $filename): void
    {
        $rows = $this->loadRows($filename);

        $this->assertNotEmpty($rows, "{$filename} has no rows");
        $this->assertNoDuplicates($rows, $filename);
        $this->assertPassesBulkValidation($rows, $filename);
    }

    public function test_all_file_is_the_union_of_category_files(): void
    {
        $all = $this->loadRows('all.json');
        $this->assertNoDuplicates($all, 'all.json');
        $this->assertPassesBulkValidation($all, 'all.json');

        $expectedTotal = 0;
        foreach (self::categoryFileProvider() as [$filename]) {
            $expectedTotal += count($this->loadRows($filename));
        }

        $this->assertSame($expectedTotal, count($all), 'all.json row count must equal the sum of per-category files');
    }

    public function test_every_collectable_category_is_represented(): void
    {
        $all = $this->loadRows('all.json');

        $present = collect($all)->pluck('category')->unique()->sort()->values()->all();

        $expected = collect(TagType::collectableCases())
            ->map(static fn (TagType $type): string => $type->value)
            ->sort()
            ->values()
            ->all();

        $this->assertSame($expected, $present);
    }

    public function test_appearance_rows_include_valid_group_slug_and_bald(): void
    {
        $rows = $this->loadRows('appearance.json');
        $validSlugs = collect(OwnTagAppearanceGroups::definitions())->pluck('slug')->all();

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertSame('Appearance', $row['category'] ?? null);
            $this->assertArrayHasKey('group_slug', $row);
            $this->assertContains(
                $row['group_slug'],
                $validSlugs,
                'Unknown group_slug: '.($row['group_slug'] ?? ''),
            );
        }

        $names = collect($rows)->pluck('name')->all();
        $this->assertContains('کچل', $names);
        $this->assertContains('تاتو ندارم', $names);
        $this->assertContains('پیرسینگ ندارم', $names);
        $this->assertNotContains('چهره مهربون', $names);
    }

    /** @return list<array<string, mixed>> */
    private function loadRows(string $filename): array
    {
        $path = self::DATASET_DIR.'/'.$filename;
        $this->assertFileExists($path, "Missing dataset file: {$filename}");

        $decoded = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($decoded, "{$filename} is not valid JSON");
        $this->assertArrayHasKey('rows', $decoded, "{$filename} is missing a \"rows\" key");
        $this->assertIsArray($decoded['rows']);

        return $decoded['rows'];
    }

    /** @param list<array<string, mixed>> $rows */
    private function assertNoDuplicates(array $rows, string $context): void
    {
        $seen = [];
        foreach ($rows as $row) {
            $key = ($row['category'] ?? '').'|'.mb_strtolower(trim((string) ($row['name'] ?? '')));
            $this->assertArrayNotHasKey($key, $seen, "Duplicate (category, name) in {$context}: {$key}");
            $seen[$key] = true;
        }
    }

    /** @param list<array<string, mixed>> $rows */
    private function assertPassesBulkValidation(array $rows, string $context): void
    {
        $rules = (new AdminOwnTagBulkRequest())->rules();
        $validator = Validator::make(['rows' => $rows], $rules);

        $this->assertTrue(
            $validator->passes(),
            "{$context} failed bulk-import validation: ".json_encode($validator->errors()->toArray()),
        );
    }
}
