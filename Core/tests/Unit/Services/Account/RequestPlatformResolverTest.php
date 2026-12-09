<?php

namespace Tests\Unit\Services\Account;

use App\Enums\Platform;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Account\RequestPlatformResolver;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RequestPlatformResolverTest extends TestCase
{
    use RefreshDatabase;

    private RequestPlatformResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = app(RequestPlatformResolver::class);
    }

    public function test_missing_header_defaults_to_web(): void
    {
        $this->assertSame(Platform::Web, $this->resolver->resolveFromHeader(Request::create('/')));
    }

    public function test_empty_header_defaults_to_web(): void
    {
        $request = Request::create('/');
        $request->headers->set('X-Platform', '   ');

        $this->assertSame(Platform::Web, $this->resolver->resolveFromHeader($request));
    }

    #[DataProvider('platformHeaderProvider')]
    public function test_parses_platform_header_case_insensitively(string $header, Platform $expected): void
    {
        $request = Request::create('/');
        $request->headers->set('X-Platform', $header);

        $this->assertSame($expected, $this->resolver->resolveFromHeader($request));
    }

    /** @return array<string, array{0: string, 1: Platform}> */
    public static function platformHeaderProvider(): array
    {
        return [
            'web lower' => ['web', Platform::Web],
            'web upper' => ['WEB', Platform::Web],
            'bale lower' => ['bale', Platform::Bale],
            'bale mixed' => ['BaLe', Platform::Bale],
            'telegram lower' => ['telegram', Platform::Telegram],
            'telegram canonical' => ['Telegram', Platform::Telegram],
            'rubika lower' => ['rubika', Platform::Rubika],
            'rubika upper' => ['RUBIKA', Platform::Rubika],
        ];
    }

    public function test_invalid_header_throws_business_rule_exception(): void
    {
        $request = Request::create('/');
        $request->headers->set('X-Platform', 'whatsapp');

        try {
            $this->resolver->resolveFromHeader($request);
            $this->fail('Expected BusinessRuleException');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AccountInvalidPlatform->value, $e->errorCode);
        }
    }

    public function test_apply_for_user_updates_active_platform_when_linked(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Web]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-1',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->resolver->applyForUser($user, Platform::Telegram);

        $this->assertSame(Platform::Telegram, $user->fresh()->active_platform);
    }

    public function test_apply_for_user_skips_db_write_when_platform_unchanged(): void
    {
        $user = User::factory()->create([
            'active_platform' => Platform::Bale,
            'active_platform_at' => now()->subHour(),
        ]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-1',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $before = $user->fresh()->active_platform_at;

        $this->resolver->applyForUser($user, Platform::Bale);

        $this->assertSame($before?->toIso8601String(), $user->fresh()->active_platform_at?->toIso8601String());
    }

    public function test_apply_for_user_rejects_unlinked_non_web_platform(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Web]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('This platform is not linked to your account.');

        $this->resolver->applyForUser($user, Platform::Bale);
    }

    public function test_apply_for_user_allows_web_without_platform_link(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Telegram]);

        $this->resolver->applyForUser($user, Platform::Web);

        $this->assertSame(Platform::Web, $user->fresh()->active_platform);
    }
}
