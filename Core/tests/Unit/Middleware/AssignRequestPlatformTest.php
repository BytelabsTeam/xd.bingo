<?php

namespace Tests\Unit\Middleware;

use App\Enums\Platform;
use App\Http\Middleware\AssignRequestPlatform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MemberPlatformTestHelpers;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class AssignRequestPlatformTest extends TestCase
{
    use IntegrationTestHelpers;
    use MemberPlatformTestHelpers;
    use RefreshDatabase;

    public function test_sets_request_platform_from_integration_secret(): void
    {
        Log::spy();

        $user = $this->createLinkedUser(Platform::Bale, 'bale-mw-1');
        $request = $this->integrationRequest('/api/account/me', self::BALE_SECRET, 'bale-mw-1', $user);

        $this->runMiddleware($request);

        $this->assertSame(Platform::Bale, $request->attributes->get('request_platform'));
        $this->assertClientPlatformWasLogged('bale');
    }

    public function test_sets_request_platform_from_x_platform_for_sanctum_user(): void
    {
        Log::spy();

        $user = $this->createLinkedUser(Platform::Telegram, 'tg-mw-1', Platform::Web);
        Sanctum::actingAs($user);

        $request = Request::create('/api/account/me', 'GET');
        $request->headers->set('X-Platform', 'telegram');
        $request->setUserResolver(fn () => $user);

        $this->runMiddleware($request);

        $this->assertSame(Platform::Telegram, $request->attributes->get('request_platform'));
        $this->assertSame(Platform::Telegram, $user->fresh()->active_platform);
        $this->assertClientPlatformWasLogged('telegram');
    }

    public function test_ignores_x_platform_when_bearer_is_integration_secret(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-mw-2');
        $request = $this->integrationRequest('/api/account/me', self::BALE_SECRET, 'bale-mw-2', $user);
        $request->headers->set('X-Platform', 'telegram');

        $this->runMiddleware($request);

        $this->assertSame(Platform::Bale, $request->attributes->get('request_platform'));
    }

    public function test_defaults_sanctum_request_without_header_to_web(): void
    {
        Log::spy();

        $user = User::factory()->create(['active_platform' => Platform::Telegram]);
        Sanctum::actingAs($user);

        $request = Request::create('/api/account/me', 'GET');
        $request->setUserResolver(fn () => $user);

        $this->runMiddleware($request);

        $this->assertSame(Platform::Web, $request->attributes->get('request_platform'));
        $this->assertClientPlatformWasLogged('web');
    }

    public function test_skips_when_no_authenticated_user_and_not_integration(): void
    {
        $request = Request::create('/api/account/me', 'GET');

        $this->runMiddleware($request);

        $this->assertNull($request->attributes->get('request_platform'));
    }

    private function integrationRequest(string $uri, string $secret, string $externalUserId, User $user): Request
    {
        $request = Request::create($uri, 'GET');
        $request->headers->set('Authorization', 'Bearer '.$secret);
        $request->headers->set('X-Acting-External-User-Id', $externalUserId);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function runMiddleware(Request $request): void
    {
        $middleware = app(AssignRequestPlatform::class);

        $middleware->handle($request, fn (Request $passed) => response()->noContent());
    }
}
