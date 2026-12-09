<?php

namespace Tests\Feature;

use App\Contracts\Core\AccountClientInterface;
use App\DTO\Integration\IntegrationMemberSyncData;
use App\Services\MiniApp\MiniAppTokenService;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TelegramAuthMemberTokenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.debug' => true,
            'nahsenas.core_base_url' => 'https://core.test',
            'nahsenas.contract_version' => '2.17.4',
        ]);
    }

    #[Test]
    public function auth_mints_core_member_token_and_remembers_platform_mapping(): void
    {
        $account = Mockery::mock(AccountClientInterface::class);
        $account->shouldReceive('mintMemberToken')
            ->once()
            ->withArgs(function (string $externalUserId, ?IntegrationMemberSyncData $sync): bool {
                return $externalUserId === '999001' && $sync !== null;
            })
            ->andReturn([
                'token' => '42|core-sanctum-token',
                'member' => ['id' => 15, 'onboarding_completed' => true],
            ]);
        $account->shouldReceive('setActivePlatform')
            ->once()
            ->with('999001')
            ->andReturn([]);
        $this->app->instance(AccountClientInterface::class, $account);

        Http::fake();

        $response = $this->withHeader('X-Dev-Telegram-User-Id', '999001')
            ->postJson('/api/auth/telegram');

        $response->assertOk()
            ->assertJsonPath('data.token', '42|core-sanctum-token')
            ->assertJsonPath('data.member.id', 15);

        $resolved = app(MiniAppTokenService::class)->resolve('42|core-sanctum-token');
        $this->assertSame('999001', $resolved);
    }
}
