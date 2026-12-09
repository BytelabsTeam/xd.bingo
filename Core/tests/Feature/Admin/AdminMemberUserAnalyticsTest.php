<?php

namespace Tests\Feature\Admin;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\ProfileVisibility;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\MemberLike;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserActivityEvent;
use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;

class AdminMemberUserAnalyticsTest extends AdminTestCase
{
    public function test_analytics_requires_admin(): void
    {
        $member = User::factory()->create();
        Sanctum::actingAs($member);

        $this->getJson("/api/admin/members/{$member->id}/analytics")->assertForbidden();
    }

    public function test_analytics_returns_feature_usage_and_health(): void
    {
        $member = User::factory()->create([
            'onboarding_completed' => true,
            'last_active_at' => now()->subHour(),
            'created_at' => now()->subDays(20),
        ]);
        $partner = User::factory()->create();

        

        UserActivityEvent::query()->create([
            'user_id' => $member->id,
            'activity_hour' => now()->startOfHour()->utc(),
            'source' => 'presence',
            'created_at' => now(),
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => $partner->id,
            'started_at' => now()->subDay(),
        ]);

        MemberChatInbox::query()->create([
            'user_id' => $member->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::DirectChat,
            'partner_user_id' => $partner->id,
            'partner_display_name' => $partner->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'is_active' => true,
            'unread_count' => 0,
            'created_at' => now()->subDay(),
            'last_message_at' => now()->subHour(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $member->id,
            'content_type' => 'Text',
            'body' => 'hello',
            'created_at' => now()->subHours(2),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $partner->id,
            'content_type' => 'Text',
            'body' => 'hi',
            'created_at' => now()->subHour(),
        ]);

        MemberLike::query()->create([
            'liker_id' => $member->id,
            'liked_id' => $partner->id,
            'matched_at' => now()->subHours(3),
            'chat_session_id' => $session->id,
            'created_at' => now()->subHours(4),
        ]);

        Payment::query()->create([
            'user_id' => $member->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Paid,
            'amount_irr' => 150000,
            'paid_at' => now()->subDays(2),
            'created_at' => now()->subDays(2),
        ]);

        $this->actingAsAdmin();

        $response = $this->getJson("/api/admin/members/{$member->id}/analytics?range=30d")
            ->assertOk()
            ->assertJsonPath('range', '30d')
            ->assertJsonPath('health.is_payer', true)
            ->assertJsonPath('health.activation.first_message', true)
            ->assertJsonStructure([
                'persona',
                'health' => [
                    'stickiness',
                    'feature_breadth',
                    'primary_feature',
                    'activation',
                    'risk',
                ],
                'features',
                'activity' => [
                    'daily_trend',
                    'hourly_presence',
                    'hourly_volume',
                    'dow_hour_heatmap',
                ],
                'social_funnel' => ['steps'],
                'time_to_value',
                'chat_behavior',
                'economy_behavior',
                'trust',
                'chat_requests',
                'engagement_tier',
            ]);

        $features = collect($response->json('features'));
        $likes = $features->firstWhere('key', 'likes');
        $this->assertNotNull($likes);
        $this->assertGreaterThan(0, $likes['window_count']);
        $this->assertSame('never', $features->firstWhere('key', 'discovery')['status']);
        $this->assertFalse($features->firstWhere('key', 'discovery')['paid_only_signal']);

        $this->assertSame(1, $response->json('social_funnel.steps.0.count'));
        $this->assertGreaterThan(0, $response->json('chat_behavior.messages_sent'));
    }

    public function test_analytics_rejects_invalid_range(): void
    {
        $member = User::factory()->create();
        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/analytics?range=year")
            ->assertStatus(422);
    }

    public function test_analytics_all_range_works(): void
    {
        Carbon::setTestNow(now());
        $member = User::factory()->create(['created_at' => now()->subDays(5)]);
        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/analytics?range=all")
            ->assertOk()
            ->assertJsonPath('range', 'all');
    }
}
