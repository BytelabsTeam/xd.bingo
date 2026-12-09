<?php

namespace Tests\Unit\MiniApp;

use App\Services\MiniApp\MiniAppTokenService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MiniAppTokenServiceTest extends TestCase
{
    #[Test]
    public function remember_stores_mapping_forever(): void
    {
        Cache::flush();

        $service = app(MiniAppTokenService::class);
        $service->remember('42|core-token', '999001');

        $this->assertSame('999001', $service->resolve('42|core-token'));

        // Forever entries have no TTL; Laravel file/array stores keep them without expiry.
        $this->assertSame('999001', Cache::get('miniapp:core_token:'.hash('sha256', '42|core-token')));
    }

    #[Test]
    public function revoke_forgets_mapping(): void
    {
        Cache::flush();

        $service = app(MiniAppTokenService::class);
        $service->remember('42|core-token', '999001');
        $service->revoke('42|core-token');

        $this->assertNull($service->resolve('42|core-token'));
    }
}
