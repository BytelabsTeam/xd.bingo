<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\OpenAiRegistrationProvider;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class OpenAiCatalogExtractParseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_parse_catalog_tag_ids_drops_unknown_and_duplicates(): void
    {
        $ids = $this->invoke('parseCatalogTagIds', [
            [1, 99, 2, 1, 0, '2'],
            [['id' => 1], ['id' => 2]],
        ]);

        $this->assertSame([1, 2], $ids);
    }

    public function test_parse_appearance_by_group_omits_null_and_caps_single(): void
    {
        $groups = [
            [
                'slug' => 'height',
                'selection_mode' => 'single',
                'max' => 1,
                'options' => [['id' => 10], ['id' => 11]],
            ],
            [
                'slug' => 'style',
                'selection_mode' => 'multi',
                'max' => 2,
                'options' => [['id' => 20], ['id' => 21], ['id' => 22]],
            ],
        ];

        $parsed = $this->invoke('parseAppearanceByGroup', [
            [
                'height' => [10, 11],
                'style' => [20, 21, 22],
                'hair' => 99,
                'beard' => null,
            ],
            $groups,
        ]);

        $this->assertSame(10, $parsed['height']);
        $this->assertSame([20, 21], $parsed['style']);
        $this->assertArrayNotHasKey('hair', $parsed);
        $this->assertArrayNotHasKey('beard', $parsed);
    }

    public function test_parse_appearance_by_group_accepts_persian_name_keys_and_option_names(): void
    {
        $groups = [
            [
                'slug' => 'height',
                'name' => 'قد',
                'selection_mode' => 'single',
                'max' => 1,
                'options' => [['id' => 10, 'name' => 'قد کوتاه'], ['id' => 11, 'name' => 'قد بلند']],
            ],
            [
                'slug' => 'hair',
                'name' => 'مو',
                'selection_mode' => 'single',
                'max' => 1,
                'options' => [['id' => 40, 'name' => 'موی بلند']],
            ],
        ];

        $parsed = $this->invoke('parseAppearanceByGroup', [
            [
                'قد' => 'قد کوتاه',
                'مو' => 40,
            ],
            $groups,
        ]);

        $this->assertSame(10, $parsed['height']);
        $this->assertSame(40, $parsed['hair']);
    }

    /**
     * @param  list<mixed>  $args
     */
    private function invoke(string $method, array $args): mixed
    {
        $provider = app(OpenAiRegistrationProvider::class);
        $ref = new ReflectionMethod($provider, $method);

        return $ref->invokeArgs($provider, $args);
    }
}
