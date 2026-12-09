<?php

namespace Tests\Feature\Referral;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ReferralStatus;
use App\Models\ChatSession;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class ReferralChatNoRewardTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_first_chat_message_does_not_reward_with_default_onboarding_completed_trigger(): void
    {
        $referrer = User::factory()->withWallet(0)->create();
        $referee = User::factory()->create([
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Invited,
            'onboarding_completed' => false,
        ]);

        $partner = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $referee->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($referee);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $this->assertSame(ReferralStatus::Invited, $referee->fresh()->referral_status);
        $this->assertSame(0, $this->rewardPlanDays($referrer->fresh()));
    }
}
