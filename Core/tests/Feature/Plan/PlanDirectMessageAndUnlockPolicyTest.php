<?php

namespace Tests\Feature\Plan;

use App\Enums\Gender;
use App\Enums\MessageContentType;
use App\Models\User;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class PlanDirectMessageAndUnlockPolicyTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_free_and_pro_cannot_send_direct_message(): void
    {
        foreach (['free', 'pro'] as $code) {
            $sender = User::factory()->create(['gender' => Gender::Male]);
            $target = User::factory()->create();
            if ($code !== 'free') {
                $this->grantPlan($sender, $code);
            }

            Sanctum::actingAs($sender);
            $this->postJson('/api/direct-chat/messages', [
                'target_user_id' => $target->id,
                'content_type' => MessageContentType::Text->value,
                'body' => 'hello',
                'client_message_id' => (string) Str::uuid(),
            ])
                ->assertStatus(403)
                ->assertJsonPath('code', ApiErrorCode::PlanAccessDenied->value);
        }
    }

    public function test_plus_direct_message_quota_is_two_per_discovery_period(): void
    {
        $sender = User::factory()->create(['gender' => Gender::Male]);
        $this->grantPlan($sender, 'plus');
        Sanctum::actingAs($sender);

        for ($i = 0; $i < 2; $i++) {
            $target = User::factory()->create();
            $this->postJson('/api/direct-chat/messages', [
                'target_user_id' => $target->id,
                'content_type' => MessageContentType::Text->value,
                'body' => "msg {$i}",
                'client_message_id' => (string) Str::uuid(),
            ])->assertAccepted();
        }

        $target = User::factory()->create();
        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'over',
            'client_message_id' => (string) Str::uuid(),
        ])
            ->assertStatus(429)
            ->assertJsonPath('code', ApiErrorCode::PlanQuotaExceeded->value);
    }

    public function test_ultra_direct_message_quota_is_five_per_discovery_period(): void
    {
        $sender = User::factory()->create(['gender' => Gender::Male]);
        $this->grantPlan($sender, 'ultra');
        Sanctum::actingAs($sender);

        for ($i = 0; $i < 5; $i++) {
            $target = User::factory()->create();
            $this->postJson('/api/direct-chat/messages', [
                'target_user_id' => $target->id,
                'content_type' => MessageContentType::Text->value,
                'body' => "msg {$i}",
                'client_message_id' => (string) Str::uuid(),
            ])->assertAccepted();
        }

        $target = User::factory()->create();
        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'over',
            'client_message_id' => (string) Str::uuid(),
        ])
            ->assertStatus(429)
            ->assertJsonPath('code', ApiErrorCode::PlanQuotaExceeded->value);
    }
}
