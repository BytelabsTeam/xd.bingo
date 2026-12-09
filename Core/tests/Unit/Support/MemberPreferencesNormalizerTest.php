<?php

namespace Tests\Unit\Support;

use App\Support\MemberPreferencesNormalizer;
use PHPUnit\Framework\TestCase;

class MemberPreferencesNormalizerTest extends TestCase
{
    public function test_returns_array_unchanged(): void
    {
        $input = ['online_status_visibility' => 'Nobody'];

        $this->assertSame($input, MemberPreferencesNormalizer::normalize($input));
    }

    public function test_decodes_json_object_string(): void
    {
        $this->assertSame(
            ['events' => ['MatchFound' => true]],
            MemberPreferencesNormalizer::normalize('{"events":{"MatchFound":true}}'),
        );
    }

    public function test_returns_empty_array_for_plain_string(): void
    {
        $this->assertSame([], MemberPreferencesNormalizer::normalize('corrupt'));
    }

    public function test_returns_empty_array_for_null(): void
    {
        $this->assertSame([], MemberPreferencesNormalizer::normalize(null));
    }
}
