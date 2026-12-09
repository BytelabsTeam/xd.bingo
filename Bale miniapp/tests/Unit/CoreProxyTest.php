<?php

namespace Tests\Unit;

use App\Services\Core\Transport\CoreProxy;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CoreProxyTest extends TestCase
{
    #[Test]
    public function it_returns_null_when_no_proxy_configured(): void
    {
        config([
            'nahsenas.core_socks_proxy' => null,
            'nahsenas.core_http_proxy' => null,
        ]);

        $this->assertNull(CoreProxy::url());
    }

    #[Test]
    public function it_prefers_socks_over_http_and_adds_scheme(): void
    {
        config([
            'nahsenas.core_socks_proxy' => '127.0.0.1:1080',
            'nahsenas.core_http_proxy' => 'http://127.0.0.1:8080',
        ]);

        $this->assertSame('socks5h://127.0.0.1:1080', CoreProxy::url());
    }

    #[Test]
    public function it_uses_http_proxy_when_socks_empty(): void
    {
        config([
            'nahsenas.core_socks_proxy' => '',
            'nahsenas.core_http_proxy' => '127.0.0.1:8080',
        ]);

        $this->assertSame('http://127.0.0.1:8080', CoreProxy::url());
    }

    #[Test]
    public function it_keeps_explicit_proxy_schemes(): void
    {
        config([
            'nahsenas.core_socks_proxy' => 'socks5://user:pass@proxy.local:1080',
            'nahsenas.core_http_proxy' => null,
        ]);

        $this->assertSame('socks5://user:pass@proxy.local:1080', CoreProxy::url());
    }

    #[Test]
    public function apply_sets_guzzle_proxy_option(): void
    {
        config([
            'nahsenas.core_socks_proxy' => null,
            'nahsenas.core_http_proxy' => 'http://proxy.test:8080',
        ]);

        $request = CoreProxy::apply(Http::baseUrl('https://core.test'));

        $optionsProperty = new \ReflectionProperty($request, 'options');
        $options = $optionsProperty->getValue($request);

        $this->assertSame('http://proxy.test:8080', $options['proxy'] ?? null);
    }
}
