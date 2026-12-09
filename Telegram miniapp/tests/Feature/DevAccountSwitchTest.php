<?php

namespace Tests\Feature;

use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;
use App\Services\MiniApp\MiniAppTokenService;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DevAccountSwitchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.debug' => true,
            'app.env' => 'local',
            'miniapp.telegram_mock' => true,
        ]);
    }

    #[Test]
    public function telegram_mode_returns_external_user_id(): void
    {
        $this->postJson('/api/dev/account-switch', [
            'type' => 'telegram',
            'id' => '123456789',
        ])
            ->assertOk()
            ->assertJsonPath('data.external_user_id', '123456789')
            ->assertJsonMissingPath('data.token');
    }

    #[Test]
    public function core_mode_attaches_telegram_and_mints_token(): void
    {
        $http = Mockery::mock(CoreHttpClientInterface::class);
        $http->shouldReceive('request')
            ->once()
            ->withArgs(function (string $method, string $path, ?array $body): bool {
                return $method === 'POST'
                    && $path === '/api/dev/attach-telegram'
                    && ($body['user_id'] ?? null) === 15;
            })
            ->andReturn([
                'external_user_id' => '9876543210',
                'member' => ['id' => 15, 'onboarding_completed' => true],
            ]);
        $this->app->instance(CoreHttpClientInterface::class, $http);

        $account = Mockery::mock(AccountClientInterface::class);
        $account->shouldReceive('mintMemberToken')
            ->once()
            ->with('9876543210')
            ->andReturn([
                'token' => '42|switched-token',
                'member' => ['id' => 15, 'onboarding_completed' => true],
            ]);
        $account->shouldReceive('setActivePlatform')
            ->once()
            ->with('9876543210')
            ->andReturn([]);
        $this->app->instance(AccountClientInterface::class, $account);

        $response = $this->postJson('/api/dev/account-switch', [
            'type' => 'core',
            'id' => 15,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.external_user_id', '9876543210')
            ->assertJsonPath('data.token', '42|switched-token')
            ->assertJsonPath('data.member.id', 15);

        $this->assertSame(
            '9876543210',
            app(MiniAppTokenService::class)->resolve('42|switched-token'),
        );
    }

    #[Test]
    public function disabled_when_telegram_mock_is_off(): void
    {
        config(['miniapp.telegram_mock' => false]);

        $this->postJson('/api/dev/account-switch', [
            'type' => 'telegram',
            'id' => '1',
        ])->assertNotFound();
    }

    #[Test]
    public function validates_payload(): void
    {
        $this->postJson('/api/dev/account-switch', [
            'type' => 'core',
            'id' => 'not-a-number',
        ])->assertStatus(422);
    }
}
