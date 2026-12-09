<?php

namespace Tests\Feature\Admin;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\ProfileVisibility;
use App\Enums\ReferralStatus;
use App\Enums\ReportSource;
use App\Enums\ReportStatus;
use App\Enums\VerificationStatus;
use App\Models\AiOnboardingSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Models\UserReport;
use Laravel\Sanctum\Sanctum;

class AdminMemberInsightsTest extends AdminTestCase
{
    public function test_insights_requires_admin(): void
    {
        $member = User::factory()->create();
        Sanctum::actingAs($member);

        $this->getJson("/api/admin/members/{$member->id}/insights")->assertForbidden();
    }

    public function test_insights_returns_engagement_counts(): void
    {
        $member = User::factory()->create();
        $partner = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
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
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $member->id,
            'content_type' => 'Text',
            'body' => 'hello',
            'created_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $partner->id,
            'content_type' => 'Text',
            'body' => 'reply',
            'created_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/insights")
            ->assertOk()
            ->assertJsonPath('engagement.total_sessions', 1)
            ->assertJsonPath('engagement.messages_sent', 1)
            ->assertJsonPath('engagement.messages_received', 1)
            ->assertJsonPath('engagement.sessions_by_product_line.DirectChat', 1);
    }

    public function test_insights_funnel_and_economy(): void
    {
        $member = User::factory()->create([
            'verification_status' => VerificationStatus::Verified,
            'onboarding_completed' => true,
        ]);

        

        ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $member->id,
            'member_two_id' => User::factory()->create()->id,
            'started_at' => now()->subHour(),
            'ended_at' => now(),
        ]);

        $this->actingAsAdmin();

        $response = $this->getJson("/api/admin/members/{$member->id}/insights")->assertOk();

        $response->assertJsonPath('funnel.signed_up', fn ($v) => $v !== null);
        $response->assertJsonPath('funnel.first_random_match', fn ($v) => $v !== null);
        $response->assertJsonPath('economy.current_plan.code', fn ($v) => is_string($v) && $v !== '');
        $response->assertJsonPath('economy.lifetime_purchased_irr', 0);
    }

    public function test_insights_referral_summary(): void
    {
        $referrer = User::factory()->withWallet()->create();
        User::factory()->create([
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Qualified,
        ]);
        User::factory()->create([
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Invited,
        ]);

        User::factory()->create([
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Rewarded,
            'referral_rewarded_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$referrer->id}/insights")
            ->assertOk()
            ->assertJsonPath('referrals.invites_count', 3)
            ->assertJsonPath('referrals.qualified_count', 2)
            ->assertJsonPath('referrals.milestone_qualified_count', 1)
            ->assertJsonPath('referrals.milestones.0.milestone_key', 'pro');
    }

    public function test_sessions_paginated(): void
    {
        $member = User::factory()->create();

        for ($i = 0; $i < 3; $i++) {
            $partner = User::factory()->create();
            $session = ChatSession::query()->create([
                'product_line' => ChatProductLine::DirectChat,
                'status' => ChatSessionStatus::Ended,
                'member_one_id' => $member->id,
                'member_two_id' => $partner->id,
            ]);

            MemberChatInbox::query()->create([
                'user_id' => $member->id,
                'session_id' => $session->id,
                'product_line' => ChatProductLine::DirectChat,
                'partner_user_id' => $partner->id,
                'partner_display_name' => $partner->display_name,
                'partner_visibility' => ProfileVisibility::Revealed,
                'is_active' => false,
                'unread_count' => 0,
            ]);
        }

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/sessions?per_page=2")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3);
    }

    public function test_reports_filed_and_received(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        UserReport::query()->create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'source' => ReportSource::Discovery->value,
            'reason' => 'spam',
            'status' => ReportStatus::Open,
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$reporter->id}/reports?side=filed")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reported_user.id', $reported->id);

        $this->getJson("/api/admin/members/{$reported->id}/reports?side=received")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reporter.id', $reporter->id);
    }

    public function test_member_detail_includes_masked_phone(): void
    {
        $member = User::factory()->create(['phone' => '09123456789']);
        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('member.phone', '09** ***6789');
    }

    public function test_funnel_ai_onboarding_started_and_completed_timestamps(): void
    {
        $member = User::factory()->create(['onboarding_completed' => true]);
        $startedAt = now()->subDays(2);
        $completedAt = now()->subDay();

        AiOnboardingSession::query()->create([
            'user_id' => $member->id,
            'status' => AiOnboardingSessionStatus::Completed,
            'messages' => [],
            'created_at' => $startedAt,
            'updated_at' => $completedAt,
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/insights")
            ->assertOk()
            ->assertJsonPath('funnel.ai_onboarding_started', fn ($v) => $v !== null)
            ->assertJsonPath('funnel.onboarding_completed', fn ($v) => $v !== null)
            ->assertJsonPath('funnel_states.onboarding_completed', 'completed');
    }

    public function test_funnel_shows_abandoned_when_session_abandoned(): void
    {
        $member = User::factory()->create(['onboarding_completed' => false]);
        $abandonedAt = now()->subHours(3);

        AiOnboardingSession::query()->create([
            'user_id' => $member->id,
            'status' => AiOnboardingSessionStatus::Abandoned,
            'messages' => [],
            'created_at' => now()->subDay(),
            'updated_at' => $abandonedAt,
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/insights")
            ->assertOk()
            ->assertJsonPath('funnel.onboarding_abandoned', fn ($v) => $v !== null)
            ->assertJsonPath('funnel_states.onboarding_completed', 'abandoned')
            ->assertJsonPath('funnel_states.onboarding_abandoned', 'abandoned');
    }

    public function test_funnel_shows_verification_rejected(): void
    {
        $rejectedAt = now()->subHour();
        $member = User::factory()->create([
            'verification_rejected_at' => $rejectedAt,
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/insights")
            ->assertOk()
            ->assertJsonPath('funnel.verification_rejected', fn ($v) => $v !== null)
            ->assertJsonPath('funnel_states.verification_rejected', 'rejected');
    }

    public function test_insights_section_engagement(): void
    {
        $member = User::factory()->create();
        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/insights/engagement")
            ->assertOk()
            ->assertJsonStructure(['engagement' => ['total_sessions', 'messages_sent', 'messages_received']])
            ->assertJsonMissingPath('economy');
    }

    public function test_insights_section_economy(): void
    {
        $member = User::factory()->withWallet()->create();
        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/insights/economy")
            ->assertOk()
            ->assertJsonStructure(['economy' => ['current_plan', 'remaining_quotas', 'payments', 'subscriptions']])
            ->assertJsonMissingPath('engagement');
    }

    public function test_overview_includes_funnel_and_engagement_compact(): void
    {
        $member = User::factory()->create();
        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonStructure([
                'member' => ['id', 'display_name'],
                'onboarding',
                'funnel',
                'funnel_states',
                'engagement' => ['total_sessions', 'active_sessions', 'messages_sent', 'messages_received'],
            ]);
    }
}
