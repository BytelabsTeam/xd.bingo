<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\MessageContentType;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\ReferralStatus;
use App\Models\AiOnboardingSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberMatchHistory;
use App\Models\Payment;
use App\Models\User;
use App\Services\Admin\AdminMemberAnalyticsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;

class AdminMemberAnalyticsTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_requires_admin(): void
    {
        $member = User::factory()->create();
        Sanctum::actingAs($member);

        $this->getJson('/api/admin/analytics/members')->assertForbidden();
        $this->postJson('/api/admin/analytics/members/refresh')->assertForbidden();
    }

    public function test_returns_expected_json_shape(): void
    {
        User::factory()->count(2)->create(['is_admin' => false]);
        $this->actingAsAdmin();

        $this->getJson('/api/admin/analytics/members')
            ->assertOk()
            ->assertJsonStructure([
                'meta' => ['generated_at', 'cached_at', 'expires_at', 'ttl_seconds'],
                'summary' => [
                    'total_active_members',
                    'gender_balance_score',
                    'gender_is_balanced',
                    'onboarding_completion_rate',
                    'dau',
                    'wau',
                    'mau',
                    'stickiness',
                    'verified_percent',
                    'match_rate',
                    'payer_conversion',
                    'retention_7d',
                ],
                'demographics' => [
                    'gender',
                    'gender_balance_score',
                    'age_buckets',
                    'avg_age',
                    'median_age',
                    'gender_by_age_bucket',
                    'top_provinces',
                    'top_cities',
                ],
                'onboarding_funnel' => ['steps', 'conversion_rates'],
                'profile_completeness' => [
                    'score_buckets',
                    'avg_score',
                    'median_score',
                    'has_primary_photo',
                    'has_bio',
                    'profile_hidden',
                    'tag_coverage_matrix',
                ],
                'engagement' => [
                    'active_7d',
                    'active_30d',
                    'inactive_30d_plus',
                    'last_seen_buckets',
                    'signup_trend',
                    'avg_sessions_per_user',
                    'avg_messages_sent',
                ],
                'hourly_activity' => [
                    'timezone',
                    'label',
                    'windows' => ['today', 'last_7d', 'last_30d'],
                ],
                'retention' => [
                    'weeks',
                    'cohorts',
                    'classic',
                    'reactivation_rate_7d',
                    'reactivated_count',
                    'churn_risk_count',
                ],
                'social_interactions' => [
                    'summary' => [
                        'active_chats_today',
                        'messages_today',
                        'chat_requests_today',
                        'direct_messages_today',
                    ],
                    'chat_requests' => ['today', 'last_7d', 'all_time'],
                    'direct_chats' => ['today', 'last_7d', 'all_time'],
                    'post_onboarding',
                ],
                'social_funnel' => [
                    'likes',
                    'like_rate',
                    'like_to_match_percent',
                    'match_to_first_message_percent',
                    'median_messages_per_thread',
                    'reply_latency_p50_seconds',
                ],
                'time_to_value' => [
                    'ttfm_median_hours',
                    'ttf_match_median_hours',
                    'day0_activation_percent',
                    'cohort_size',
                ],
                'market_health' => [
                    'gender_engagement_gap_by_hour',
                    'outbound_pressure',
                    'fresh_supply_percent',
                ],
                'engagement_tiers' => [
                    'tiers',
                    'messages_from_top_10_percent',
                ],
                'monetization' => [
                    'payers_count',
                    'payer_conversion_percent',
                    'users_with_quota_usage',
                    'quota_by_feature',
                    'bonus_grants',
                ],
                'referral' => [
                    'organic',
                    'referred',
                    'funnel',
                    'avg_invites_per_referrer',
                ],
                'trust_moderation' => [
                    'suspended',
                    'banned',
                    'deleted',
                    'verification_rejected',
                    'account_status_breakdown',
                    'reports_by_reason',
                    'reports_by_status',
                    'blocks_given_total',
                    'blocks_received_total',
                    'deletion_reasons',
                ],
            ])
            ->assertJsonMissing(['onboarding_micro_funnel' => true])
            ->assertJsonMissing(['matching_social' => true])
            ->assertJsonPath('meta.ttl_seconds', 900)
            ->assertJsonPath('summary.total_active_members', 2);
    }

    public function test_summary_counts_active_only(): void
    {
        User::factory()->create(['is_admin' => false, 'account_status' => AccountStatus::Active]);
        User::factory()->create(['is_admin' => false, 'account_status' => AccountStatus::Banned]);
        User::factory()->create(['is_admin' => false, 'account_status' => AccountStatus::Suspended]);
        User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Deleted,
            'deleted_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson('/api/admin/analytics/members')
            ->assertOk()
            ->assertJsonPath('summary.total_active_members', 1)
            ->assertJsonPath('trust_moderation.banned', 1)
            ->assertJsonPath('trust_moderation.suspended', 1)
            ->assertJsonPath('trust_moderation.deleted', 1);
    }

    public function test_demographics_requires_name_age_city(): void
    {
        $withBase = User::factory()->create([
            'is_admin' => false,
            'gender' => Gender::Male,
            'display_name' => 'Ali',
            'birth_date' => now()->subYears(22),
        ]);
        AiOnboardingTestSupport::seedLocation($withBase);

        User::factory()->create([
            'is_admin' => false,
            'gender' => Gender::Female,
            'display_name' => 'Sara',
            'birth_date' => now()->subYears(25),
            'city_id' => null,
            'province_id' => null,
        ]);

        User::factory()->create([
            'is_admin' => false,
            'gender' => Gender::Female,
            'display_name' => null,
            'birth_date' => now()->subYears(20),
        ]);

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/analytics/members')->assertOk();
        $gender = collect($response->json('demographics.gender'));

        $this->assertSame(1, $gender->firstWhere('key', 'Male')['count']);
        $this->assertSame(0, $gender->firstWhere('key', 'Female')['count']);
        $this->assertEquals(0.0, $response->json('demographics.gender_balance_score'));
    }

    public function test_gender_distribution_for_demographics_cohort(): void
    {
        $male1 = User::factory()->create(['is_admin' => false, 'gender' => Gender::Male]);
        $male2 = User::factory()->create(['is_admin' => false, 'gender' => Gender::Male]);
        $female = User::factory()->create(['is_admin' => false, 'gender' => Gender::Female]);
        AiOnboardingTestSupport::seedLocation($male1);
        AiOnboardingTestSupport::seedLocation($male2);
        AiOnboardingTestSupport::seedLocation($female);

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/analytics/members')->assertOk();
        $gender = collect($response->json('demographics.gender'));

        $this->assertSame(2, $gender->firstWhere('key', 'Male')['count']);
        $this->assertSame(1, $gender->firstWhere('key', 'Female')['count']);
        $this->assertEquals(50.0, $response->json('demographics.gender_balance_score'));
    }

    public function test_age_buckets_include_under_16_and_16_to_18(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-17'));

        $under16 = User::factory()->create([
            'is_admin' => false,
            'birth_date' => '2011-01-01',
            'display_name' => 'Under16',
        ]);
        AiOnboardingTestSupport::seedLocation($under16);

        $teen = User::factory()->create([
            'is_admin' => false,
            'birth_date' => '2009-01-01',
            'display_name' => 'Teen',
        ]);
        AiOnboardingTestSupport::seedLocation($teen);

        $adult = User::factory()->create([
            'is_admin' => false,
            'birth_date' => '2005-01-01',
            'display_name' => 'Adult',
        ]);
        AiOnboardingTestSupport::seedLocation($adult);

        $this->actingAsAdmin();

        $buckets = collect($this->getJson('/api/admin/analytics/members')
            ->assertOk()
            ->json('demographics.age_buckets'))
            ->keyBy('key');

        $this->assertSame(1, $buckets['under-16']['count']);
        $this->assertSame(1, $buckets['16-18']['count']);
        $this->assertSame(1, $buckets['18-24']['count']);

        Carbon::setTestNow();
    }

    public function test_onboarding_funnel_steps(): void
    {
        User::factory()->create([
            'is_admin' => false,
            'display_name' => null,
            'onboarding_completed' => false,
        ]);
        $named = User::factory()->create([
            'is_admin' => false,
            'display_name' => 'Ali',
            'onboarding_completed' => false,
        ]);
        AiOnboardingSession::query()->create([
            'user_id' => $named->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'messages' => [],
            'missing_requirements' => [],
        ]);
        User::factory()->create([
            'is_admin' => false,
            'display_name' => 'Sara',
            'onboarding_completed' => true,
        ]);

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/analytics/members')->assertOk();
        $steps = collect($response->json('onboarding_funnel.steps'))->keyBy('key');

        $this->assertSame([
            'signed_up',
            'onboarding_started',
            'onboarding_in_progress',
            'onboarding_completed',
            'first_interaction',
        ], $steps->keys()->all());

        $this->assertSame(3, $steps['signed_up']['count']);
        $this->assertSame(1, $steps['onboarding_started']['count']);
        $this->assertSame(1, $steps['onboarding_in_progress']['count']);
        $this->assertSame(1, $steps['onboarding_completed']['count']);
        $this->assertEquals(100.0, $steps['signed_up']['percent_of_total']);
        $this->assertEquals(33.3, $steps['onboarding_started']['percent_of_total']);
        $this->assertArrayNotHasKey('abandonment_rate', $response->json('onboarding_funnel.conversion_rates'));
    }

    public function test_onboarding_in_progress_excludes_completed(): void
    {
        $inProgress = User::factory()->create([
            'is_admin' => false,
            'onboarding_completed' => false,
        ]);
        AiOnboardingSession::query()->create([
            'user_id' => $inProgress->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'messages' => [],
            'missing_requirements' => [],
        ]);

        $abandoned = User::factory()->create([
            'is_admin' => false,
            'onboarding_completed' => false,
        ]);
        AiOnboardingSession::query()->create([
            'user_id' => $abandoned->id,
            'status' => AiOnboardingSessionStatus::Abandoned,
            'messages' => [],
            'missing_requirements' => [],
        ]);

        $this->actingAsAdmin();

        $steps = collect($this->getJson('/api/admin/analytics/members')
            ->assertOk()
            ->json('onboarding_funnel.steps'))
            ->keyBy('key');

        $this->assertSame(1, $steps['onboarding_in_progress']['count']);
        $this->assertArrayNotHasKey('onboarding_abandoned', $steps->all());
    }

    public function test_trust_section_includes_banned_suspended(): void
    {
        $active = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);
        AiOnboardingTestSupport::seedLocation($active);

        User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Banned,
            'gender' => Gender::Female,
        ]);

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/analytics/members')->assertOk();

        $this->assertSame(1, $response->json('summary.total_active_members'));
        $gender = collect($response->json('demographics.gender'));
        $this->assertSame(1, $gender->firstWhere('key', 'Male')['count']);
        $this->assertSame(0, $gender->firstWhere('key', 'Female')['count']);
        $this->assertSame(1, $response->json('trust_moderation.banned'));
    }

    public function test_cache_returns_same_payload_within_ttl(): void
    {
        User::factory()->create(['is_admin' => false]);
        $this->actingAsAdmin();

        $first = $this->getJson('/api/admin/analytics/members')->assertOk()->json('meta.generated_at');
        $second = $this->getJson('/api/admin/analytics/members')->assertOk()->json('meta.generated_at');

        $this->assertSame($first, $second);
    }

    public function test_refresh_busts_cache(): void
    {
        User::factory()->create(['is_admin' => false]);
        $this->actingAsAdmin();

        Carbon::setTestNow(Carbon::parse('2026-07-17 12:00:00'));
        Cache::flush();

        $first = $this->getJson('/api/admin/analytics/members')->assertOk()->json('meta.generated_at');

        Carbon::setTestNow(Carbon::parse('2026-07-17 12:00:30'));

        $refreshed = $this->postJson('/api/admin/analytics/members/refresh')
            ->assertOk()
            ->json('meta.generated_at');

        $this->assertNotSame($first, $refreshed);
        $this->assertSame(
            $refreshed,
            $this->getJson('/api/admin/analytics/members')->assertOk()->json('meta.generated_at'),
        );

        Carbon::setTestNow();
    }

    public function test_empty_database_edge_cases(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/analytics/members')->assertOk();

        $this->assertSame(0, $response->json('summary.total_active_members'));
        $this->assertEquals(0.0, $response->json('summary.gender_balance_score'));
        $this->assertEquals(0.0, $response->json('summary.onboarding_completion_rate'));
        $this->assertEquals(0.0, $response->json('summary.match_rate'));
        $this->assertEquals(0.0, $response->json('summary.payer_conversion'));
        $this->assertSame([], $response->json('engagement.signup_trend'));
        $this->assertSame(0, $response->json('social_interactions.summary.chat_requests_today'));
    }

    public function test_match_rate_computation(): void
    {
        $a = User::factory()->create(['is_admin' => false]);
        $b = User::factory()->create(['is_admin' => false]);
        User::factory()->create(['is_admin' => false]);

        MemberMatchHistory::query()->create([
            'user_a_id' => $a->id,
            'user_b_id' => $b->id,
            'matched_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson('/api/admin/analytics/members')
            ->assertOk()
            ->assertJsonPath('summary.match_rate', 66.7);
    }

    public function test_social_interactions_chat_request_and_direct_chat(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-17 15:00:00'));

        $sender = User::factory()->create([
            'is_admin' => false,
            'onboarding_completed' => true,
        ]);
        $recipient = User::factory()->create([
            'is_admin' => false,
            'onboarding_completed' => true,
        ]);
        User::factory()->create([
            'is_admin' => false,
            'onboarding_completed' => true,
        ]);

        $otherRecipient = User::factory()->create([
            'is_admin' => false,
            'onboarding_completed' => true,
        ]);

        $request = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'initiator_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'member_one_id' => $recipient->id,
            'member_two_id' => $sender->id,
            'request_status' => ChatRequestStatus::Accepted,
            'request_expires_at' => now()->addDay(),
        ]);

        $olderRequest = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'initiator_id' => $sender->id,
            'recipient_id' => $otherRecipient->id,
            'member_one_id' => $otherRecipient->id,
            'member_two_id' => $sender->id,
            'request_status' => ChatRequestStatus::Rejected,
            'request_expires_at' => now()->addDay(),
        ]);
        $olderRequest->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();

        $dm = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'direct_chat_pair_key' => min($sender->id, $recipient->id).':'.max($sender->id, $recipient->id),
            'started_at' => now(),
            'last_message_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $dm->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'hello',
            'created_at' => now(),
        ]);

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/analytics/members')->assertOk();

        $this->assertSame(1, $response->json('social_interactions.summary.chat_requests_today'));
        $this->assertSame(1, $response->json('social_interactions.summary.direct_messages_today'));
        $this->assertSame(1, $response->json('social_interactions.summary.active_chats_today'));
        $this->assertSame(2, $response->json('social_interactions.chat_requests.all_time.sent'));
        $this->assertEquals(50.0, $response->json('social_interactions.chat_requests.all_time.acceptance_rate'));
        $this->assertSame(1, $response->json('social_interactions.direct_chats.today.new_threads'));
        $this->assertSame(1, $response->json('social_interactions.direct_chats.today.messages_sent'));
        // 4 completed members; sender sent a request
        $this->assertEquals(25.0, $response->json('social_interactions.post_onboarding.sent_chat_request_percent'));
        $this->assertEquals(50.0, $response->json('social_interactions.post_onboarding.opened_direct_chat_percent'));
        $this->assertEquals(25.0, $response->json('social_interactions.post_onboarding.sent_message_percent'));

        $this->assertSame('Asia/Tehran', $response->json('hourly_activity.timezone'));
        $this->assertCount(24, $response->json('hourly_activity.windows.last_7d.by_hour'));
        $this->assertNotNull($response->json('social_funnel.like_rate'));
        $this->assertNotNull($response->json('engagement_tiers.tiers'));

        unset($request, $olderRequest);

        Carbon::setTestNow();
    }

    public function test_payer_conversion(): void
    {
        $payer = User::factory()->create(['is_admin' => false]);
        User::factory()->create(['is_admin' => false]);
        

        Payment::query()->create([
            'user_id' => $payer->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Paid,
            'amount_irr' => 150000,
            'paid_at' => now(),
            'created_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson('/api/admin/analytics/members')
            ->assertOk()
            ->assertJsonPath('summary.payer_conversion', 50)
            ->assertJsonPath('monetization.payers_count', 1)
            ->assertJsonPath('monetization.payer_conversion_percent', 50);
    }

    public function test_signup_trend_shape(): void
    {
        User::factory()->create(['is_admin' => false, 'created_at' => now()->subDays(2)]);
        User::factory()->create(['is_admin' => false, 'created_at' => now()]);

        $this->actingAsAdmin();

        $trend = $this->getJson('/api/admin/analytics/members')
            ->assertOk()
            ->json('engagement.signup_trend');

        $this->assertIsArray($trend);
        $this->assertNotEmpty($trend);
        $this->assertArrayHasKey('date', $trend[0]);
        $this->assertArrayHasKey('count', $trend[0]);
    }

    public function test_cohort_retention_matrix_shape(): void
    {
        User::factory()->create(['is_admin' => false, 'created_at' => now()]);

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/analytics/members')->assertOk();

        $this->assertSame([0, 1, 2, 4, 8], $response->json('retention.weeks'));
        $cohorts = $response->json('retention.cohorts');
        $this->assertCount(12, $cohorts);
        $this->assertArrayHasKey('week_start', $cohorts[0]);
        $this->assertArrayHasKey('cohort_size', $cohorts[0]);
        $this->assertArrayHasKey('retention', $cohorts[0]);
        $this->assertArrayHasKey('0', $cohorts[0]['retention']);
    }

    public function test_referral_funnel(): void
    {
        $referrer = User::factory()->create(['is_admin' => false]);
        User::factory()->create([
            'is_admin' => false,
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Invited,
        ]);
        User::factory()->create([
            'is_admin' => false,
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Qualified,
        ]);

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/analytics/members')->assertOk();

        $this->assertSame(1, $response->json('referral.organic.count'));
        $this->assertSame(2, $response->json('referral.referred.count'));
    }

    public function test_warm_command_populates_cache(): void
    {
        User::factory()->create(['is_admin' => false]);

        $this->artisan('admin:warm-member-analytics')->assertSuccessful();

        $this->assertTrue(Cache::has(AdminMemberAnalyticsService::CACHE_KEY));
    }
}
