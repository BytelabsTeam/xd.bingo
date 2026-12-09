<?php

namespace Tests\Feature\Referral;

use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Enums\ReferralAwardTrigger;
use App\Jobs\DispatchIntegrationWebhookJob;
use App\Models\User;
use App\Models\UserPlatform;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ReferralTestHelpers;
use Tests\TestCase;

class ReferralWebhookTest extends TestCase
{
    use ReferralTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_signup_trigger_dispatches_referral_qualified_webhook_to_referrer_platforms(): void
    {
        Queue::fake([DispatchIntegrationWebhookJob::class]);

        $this->setReferralAwardTrigger(ReferralAwardTrigger::Signup);

        $referrer = User::factory()->withWallet(0)->create(['active_platform' => Platform::Bale]);
        UserPlatform::query()->create([
            'user_id' => $referrer->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-referrer',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);
        UserPlatform::query()->create([
            'user_id' => $referrer->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-referrer',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $referee = User::factory()->create();
        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        Queue::assertPushed(DispatchIntegrationWebhookJob::class, 2);

        Queue::assertPushed(DispatchIntegrationWebhookJob::class, function (DispatchIntegrationWebhookJob $job) use ($referee): bool {
            return $job->payload->eventType === MemberEventType::ReferralQualified
                && ($job->payload->data['referee_id'] ?? null) === $referee->id
                && ($job->payload->data['qualified_count'] ?? null) === 1
                && array_key_exists('next_milestone', $job->payload->data)
                && ! array_key_exists('plan_days', $job->payload->data)
                && ! array_key_exists('coins', $job->payload->data);
        });
    }
}
