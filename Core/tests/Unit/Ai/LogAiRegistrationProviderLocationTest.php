<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\LogAiRegistrationProvider;
use Tests\TestCase;

class LogAiRegistrationProviderLocationTest extends TestCase
{
    public function test_resolve_location_rejects_gibberish(): void
    {
        $provider = new LogAiRegistrationProvider;

        $result = $provider->resolveLocation([
            ['role' => 'user', 'content' => 'asdf'],
        ]);

        $this->assertFalse($result->locationValid);
        $this->assertSame([], $result->location);
    }

    public function test_resolve_location_parses_london(): void
    {
        $provider = new LogAiRegistrationProvider;

        $result = $provider->resolveLocation([
            ['role' => 'user', 'content' => 'London'],
        ]);

        $this->assertTrue($result->locationValid);
        $this->assertSame('London', $result->location['city_name']);
        $this->assertSame('United Kingdom', $result->location['country_name']);
    }

    public function test_resolve_location_parses_tehran(): void
    {
        $provider = new LogAiRegistrationProvider;

        $result = $provider->resolveLocation([
            ['role' => 'user', 'content' => 'تهران'],
        ]);

        $this->assertTrue($result->locationValid);
        $this->assertSame('تهران', $result->location['city_name']);
        $this->assertSame('ایران', $result->location['country_name']);
    }
}
