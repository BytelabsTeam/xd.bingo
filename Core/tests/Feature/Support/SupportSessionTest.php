<?php

namespace Tests\Feature\Support;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MemberEventType;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberNotification;
use App\Models\ProductSetting;
use App\Models\User;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupportSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_member_can_resolve_support_session(): void
    {
        $member = User::factory()->create();

        Sanctum::actingAs($member);

        $this->getJson('/api/support/session')
            ->assertOk()
            ->assertJsonPath('product_line', ChatProductLine::Support->value)
            ->assertJsonPath('partner.display_name', 'Support')
            ->assertJsonPath('partner.visibility', 'Anonymous');

        $this->assertDatabaseHas('chat_sessions', [
            'product_line' => ChatProductLine::Support->value,
            'member_one_id' => $member->id,
            'member_two_id' => null,
        ]);
    }

    public function test_disabled_support_blocks_new_session_for_non_beta(): void
    {
        $member = User::factory()->create(['is_beta' => false]);
        $this->setFeatureMap(['support' => false]);

        Sanctum::actingAs($member);

        $this->getJson('/api/support/session')
            ->assertStatus(503)
            ->assertJsonPath('code', ApiErrorCode::FeatureDisabled->value)
            ->assertJsonPath('params.feature', ProductFeature::Support->value);
    }

    public function test_member_can_send_support_message(): void
    {
        Http::fake();

        $member = User::factory()->create();
        $agent = User::factory()->create(['is_support' => true]);

        Sanctum::actingAs($member);

        $clientId = (string) \Illuminate\Support\Str::uuid();

        $this->assertChatMessageAccepted(
            $this->postJson('/api/support/messages', [
                'content_type' => 'Text',
                'body' => 'I need help',
                'client_message_id' => $clientId,
            ]),
            $clientId,
        );

        $this->assertDatabaseHas('chat_messages', [
            'sender_id' => $member->id,
            'body' => 'I need help',
        ]);

        $this->assertTrue(
            MemberNotification::query()
                ->where('user_id', $agent->id)
                ->where('event_type', MemberEventType::SupportUserMessageReceived)
                ->exists(),
        );
    }

    public function test_agent_can_list_support_sessions(): void
    {
        $member = User::factory()->create();
        $agent = User::factory()->create(['is_support' => true]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::Support,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => null,
            'started_at' => now(),
            'last_message_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $member->id,
            'content_type' => 'Text',
            'body' => 'Help please',
            'created_at' => now(),
        ]);

        app(\App\Services\Chat\ChatInboxService::class)->upsertForSession(
            $session->fresh(['memberOne', 'memberTwo']),
            ChatMessage::query()->where('session_id', $session->id)->first(),
        );

        Sanctum::actingAs($agent);

        $this->getJson('/api/support/sessions')
            ->assertOk()
            ->assertJsonPath('data.0.session_id', $session->id)
            ->assertJsonPath('data.0.member.id', $member->id);
    }

    public function test_registry_includes_admins_and_dedicated_agents(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_support' => false]);
        $agent = User::factory()->create(['is_admin' => false, 'is_support' => true]);
        $member = User::factory()->create(['is_admin' => false, 'is_support' => false]);

        $registry = app(\App\Services\Support\SupportAgentRegistry::class);

        $this->assertTrue($registry->isSupportAgent($admin));
        $this->assertTrue($registry->isSupportAgent($agent));
        $this->assertFalse($registry->isSupportAgent($member));
        $this->assertContains($admin->id, $registry->allSupportAgentIds());
        $this->assertContains($agent->id, $registry->allSupportAgentIds());
        $this->assertNotContains($member->id, $registry->allSupportAgentIds());
    }

    /** @param  array<string, bool>  $overrides */
    private function setFeatureMap(array $overrides): void
    {
        $map = ProductFeature::defaults();
        foreach ($overrides as $key => $enabled) {
            $map[$key] = $enabled;
        }

        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::FeaturesEnabled->value],
            ['value' => ['v' => $map], 'updated_at' => now()],
        );

        Cache::forget('product_settings:all');
    }
}
