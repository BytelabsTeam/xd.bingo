<?php

namespace Tests\Unit;

use App\Services\Core\Transport\CoreProxyTunnel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CoreProxyTunnelTest extends TestCase
{
    #[Test]
    public function it_parses_socks_proxy_url(): void
    {
        $parsed = CoreProxyTunnel::parse('socks5h://user:p%40ss@127.0.0.1:1080');

        $this->assertSame('socks5h', $parsed['scheme']);
        $this->assertSame('127.0.0.1', $parsed['host']);
        $this->assertSame(1080, $parsed['port']);
        $this->assertSame('user', $parsed['user']);
        $this->assertSame('p@ss', $parsed['pass']);
    }

    #[Test]
    public function it_defaults_http_proxy_port(): void
    {
        $parsed = CoreProxyTunnel::parse('http://proxy.local');

        $this->assertSame('http', $parsed['scheme']);
        $this->assertSame('proxy.local', $parsed['host']);
        $this->assertSame(8080, $parsed['port']);
    }
}
