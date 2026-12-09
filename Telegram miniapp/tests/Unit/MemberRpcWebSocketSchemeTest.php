<?php

namespace Tests\Unit;

use App\Services\Core\Transport\MemberRpcClient;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MemberRpcWebSocketSchemeTest extends TestCase
{
    #[Test]
    public function it_uses_ws_for_https_scheme_on_plain_reverb_port(): void
    {
        $this->assertSame('ws', MemberRpcClient::resolveWebSocketScheme('https', 8080));
        $this->assertSame('ws', MemberRpcClient::resolveWebSocketScheme('https', 6001));
    }

    #[Test]
    public function it_uses_wss_for_https_on_443(): void
    {
        $this->assertSame('wss', MemberRpcClient::resolveWebSocketScheme('https', 443));
        $this->assertSame('wss', MemberRpcClient::resolveWebSocketScheme('https', 8443));
    }

    #[Test]
    public function it_uses_ws_for_http_scheme(): void
    {
        $this->assertSame('ws', MemberRpcClient::resolveWebSocketScheme('http', 8080));
        $this->assertSame('ws', MemberRpcClient::resolveWebSocketScheme('http', 443));
    }
}
