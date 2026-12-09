<?php

namespace Tests\Unit\Support;

use App\Support\ReadModelPayloadNormalizer;
use PHPUnit\Framework\TestCase;
use stdClass;

class ReadModelPayloadNormalizerTest extends TestCase
{
    public function test_converts_nested_objects_to_plain_arrays(): void
    {
        $province = new stdClass;
        $province->id = 7;
        $province->name = 'Tehran';

        $normalized = ReadModelPayloadNormalizer::toPlainArray([
            'id' => 1,
            'province' => $province,
        ]);

        $this->assertSame([
            'id' => 1,
            'province' => ['id' => 7, 'name' => 'Tehran'],
        ], $normalized);
    }

    public function test_preserves_nested_arrays(): void
    {
        $input = [
            'province' => ['id' => 3, 'name' => 'Tabriz'],
            'own_tags' => [],
        ];

        $this->assertSame($input, ReadModelPayloadNormalizer::toPlainArray($input));
    }
}
