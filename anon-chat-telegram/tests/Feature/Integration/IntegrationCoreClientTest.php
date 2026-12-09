<?php

namespace Tests\Feature\Integration;

use App\DTO\Integration\IntegrationMemberSyncData;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CoreApiException;
use App\Exceptions\PlanGateException;
use App\Services\Core\NahsenasCoreClient;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CoreClientTestHelpers;
use Tests\TestCase;

class IntegrationCoreClientTest extends TestCase
{
    use CoreClientTestHelpers;

    #[Test]
    public function it_sends_contract_version_and_integration_headers(): void
    {
        config(['nahsenas.contract_version' => '1']);

        Http::fake([
            'https://core.test/api/account/me' => Http::response(['id' => 1], 200),
        ]);

        app(NahsenasCoreClient::class)->me('777');

        Http::assertSent(function ($request) {
            return $request->hasHeader('Authorization', 'Bearer test-telegram-secret')
                && $request->hasHeader('X-Acting-External-User-Id', '777')
                && $request->hasHeader('X-Contract-Version', '1');
        });
    }

    #[Test]
    public function it_attaches_member_sync_to_me_request_body(): void
    {
        Http::fake([
            'https://core.test/api/account/me' => Http::response(['id' => 1], 200),
        ]);

        $sync = IntegrationMemberSyncData::fromTelegramUser([
            'id' => 123,
            'first_name' => 'Ali',
            'last_name' => 'Rezaei',
            'username' => 'alire',
            'language_code' => 'fa',
        ]);

        app(NahsenasCoreClient::class)->me('123', $sync);

        Http::assertSent(function ($request) {
            $body = $request->data();

            // display_name is intentionally NOT sent in profile_snapshot — Core
            // asks the user to confirm/enter their name via base_data_display_name.
            return ! isset($body['member_sync']['profile_snapshot'])
                && ($body['member_sync']['metadata']['telegram_username'] ?? '') === '@alire'
                && ($body['member_sync']['metadata']['language_code'] ?? '') === 'fa';
        });
    }

    #[Test]
    public function it_attaches_referral_code_in_member_sync_when_provided(): void
    {
        Http::fake([
            'https://core.test/api/account/me' => Http::response(['id' => 1], 200),
        ]);

        $sync = IntegrationMemberSyncData::fromTelegramUser([
            'id' => 123,
            'username' => 'alire',
            'language_code' => 'fa',
        ], 'FRIEND1');

        app(NahsenasCoreClient::class)->me('123', $sync);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['member_sync']['referral_code'] ?? '') === 'FRIEND1';
        });
    }

    #[Test]
    public function it_maps_plan_quota_exceeded_to_plan_gate_exception(): void
    {
        Http::fake([
            'https://core.test/api/random-match/join' => Http::response([
                'message' => 'Plan quota exceeded.',
                'code' => 'plan.quota_exceeded',
                'params' => ['feature' => 'random_match'],
            ], 429),
        ]);

        $this->expectException(PlanGateException::class);

        try {
            app(NahsenasCoreClient::class)->joinRandomMatch('1', ['match_preference' => 'Anyone']);
        } catch (PlanGateException $e) {
            $this->assertSame('plan.quota_exceeded', $e->errorCode);
            $this->assertSame('random_match', $e->feature());
            throw $e;
        }
    }

    #[Test]
    public function it_maps_422_to_business_rule_exception(): void
    {
        Http::fake([
            'https://core.test/api/chat/messages' => Http::response(['message' => 'Not a participant'], 422),
        ]);

        $this->expectException(BusinessRuleException::class);

        app(NahsenasCoreClient::class)->sendChatMessage('1', [
            'session_id' => 1,
            'content_type' => 'Text',
            'body' => 'hi',
        ]);
    }

    #[Test]
    public function it_maps_other_errors_to_core_api_exception(): void
    {
        Http::fake([
            'https://core.test/api/account/me' => Http::response(['message' => 'Server error'], 500),
        ]);

        $this->expectException(CoreApiException::class);

        app(NahsenasCoreClient::class)->me('1');
    }

    #[Test]
    public function it_sets_active_platform_to_telegram(): void
    {
        Http::fake([
            'https://core.test/api/account/active-platform' => Http::response([], 200),
        ]);

        app(NahsenasCoreClient::class)->setActivePlatform('55');

        Http::assertSent(fn ($r) => $r->url() === 'https://core.test/api/account/active-platform'
            && $r['platform'] === 'Telegram');
    }
}
