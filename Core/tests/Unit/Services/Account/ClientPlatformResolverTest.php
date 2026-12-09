<?php

namespace Tests\Unit\Services\Account;

use App\Enums\Platform;
use App\Models\User;
use App\Services\Account\ClientPlatformResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Concerns\MemberPlatformTestHelpers;
use Tests\TestCase;

class ClientPlatformResolverTest extends TestCase
{
    use IntegrationTestHelpers;
    use MemberPlatformTestHelpers;
    use RefreshDatabase;

    private ClientPlatformResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = app(ClientPlatformResolver::class);
    }

    public function test_resolves_platform_from_integration_secret(): void
    {
        $request = Request::create('/api/account/me', 'GET');
        $request->headers->set('Authorization', 'Bearer '.self::TELEGRAM_SECRET);

        $this->assertSame(Platform::Telegram, $this->resolver->resolveFromRequest($request));
    }

    public function test_resolves_platform_from_x_platform_for_sanctum(): void
    {
        $request = Request::create('/api/account/me', 'GET');
        $request->headers->set('Authorization', 'Bearer 1|fake-token');
        $request->headers->set('X-Platform', 'bale');

        $this->assertSame(Platform::Bale, $this->resolver->resolveFromRequest($request));
    }

    public function test_prefers_cached_request_platform_attribute(): void
    {
        $request = Request::create('/api/account/me', 'GET');
        $request->attributes->set('request_platform', Platform::Rubika);
        $request->headers->set('X-Platform', 'telegram');

        $this->assertSame(Platform::Rubika, $this->resolver->resolveFromRequest($request));
    }

    public function test_integration_secret_wins_over_x_platform_header(): void
    {
        $request = Request::create('/api/account/me', 'GET');
        $request->headers->set('Authorization', 'Bearer '.self::BALE_SECRET);
        $request->headers->set('X-Platform', 'telegram');

        $this->assertSame(Platform::Bale, $this->resolver->resolveFromRequest($request));
    }

    public function test_defaults_to_web_when_no_header_and_no_secret(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $request = Request::create('/api/account/me', 'GET');
        $request->setUserResolver(fn () => auth()->user());

        $this->assertSame(Platform::Web, $this->resolver->resolveFromRequest($request));
    }

    public function test_attach_to_request_sets_attribute_and_log_context(): void
    {
        Log::spy();

        $request = Request::create('/api/account/me', 'GET');

        $this->resolver->attachToRequest($request, Platform::Telegram);

        $this->assertSame(Platform::Telegram, $request->attributes->get('request_platform'));
        $this->assertClientPlatformWasLogged('telegram');
    }

    public function test_metrics_label_is_lowercase_platform_name(): void
    {
        $this->assertSame('telegram', $this->resolver->metricsLabel(Platform::Telegram));
        $this->assertSame('web', $this->resolver->metricsLabel(Platform::Web));
    }
}
