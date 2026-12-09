<?php

namespace Tests\Unit\Services\Realtime;

use App\Services\Realtime\RealtimeConnectionRegistry;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RealtimeConnectionRegistryTest extends TestCase
{
    public function test_resolve_user_id_accepts_integer_cache_values(): void
    {
        Cache::put('reverb:socket-user:socket-int', 7, 60);

        $this->assertSame(7, app(RealtimeConnectionRegistry::class)->resolveUserId('socket-int'));
    }

    public function test_resolve_user_id_accepts_numeric_string_cache_values(): void
    {
        Cache::put('reverb:socket-user:socket-str', '7', 60);

        $this->assertSame(7, app(RealtimeConnectionRegistry::class)->resolveUserId('socket-str'));
    }

    public function test_bind_and_resolve_round_trip(): void
    {
        $registry = app(RealtimeConnectionRegistry::class);
        $registry->bind('socket-roundtrip', 42);

        $this->assertSame(42, $registry->resolveUserId('socket-roundtrip'));
    }
}
