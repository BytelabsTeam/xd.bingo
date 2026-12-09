<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Models\MemberNotification;
use App\Models\ProductSetting;
use App\Models\User;
use App\Models\UserPlatform;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Support\Facades\Http;

class AdminSettingsTest extends AdminTestCase
{
    public function test_update_signup_bonus_plan_days_applies_on_signup(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'economy' => [
                'signup_bonus_plan_days' => 5,
            ],
        ])->assertOk()->assertJsonPath('economy.signup_bonus_plan_days', 5);

        $response = $this->postJson('/api/account/login', [
            'platform' => Platform::Web->value,
            'external_user_id' => 'new-user-signup-bonus',
            'display_name' => 'New User',
        ]);

        $response->assertOk();
        $userId = $response->json('member.id');

        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $userId,
            'source' => 'reward',
        ]);
    }

    public function test_get_settings_returns_seeded_defaults(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('matching.match_cooldown_days', 7)
            ->assertJsonPath('matching.ai_match_cooldown_days', 7)
            ->assertJsonPath('integration.realtime_bridge_token_ttl_hours', 24)
            ->assertJsonPath('chat.chat_media_signed_url_expiry_enabled', true)
            ->assertJsonPath('chat.chat_media_signed_url_ttl_hours', 1)
            ->assertJsonPath('chat.direct_request_max_pending_outgoing', 3)
            ->assertJsonPath('chat.direct_request_ttl_hours', 48)
            ->assertJsonPath('onboarding.ai_onboarding_photo_analysis_enabled', true)
            ->assertJsonPath('referral.referral_award_trigger', 'onboarding_completed')
            ->assertJsonPath('referral.referral_share_url_templates.Web', '{app_url}/invite/{code}');
    }

    public function test_get_settings_normalizes_missing_referral_keys(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('referral.referral_award_trigger', 'onboarding_completed')
            ->assertJsonPath('referral.referral_share_url_templates.Web', '{app_url}/invite/{code}')
            ->assertJsonPath('referral.referral_share_url_templates.Telegram', '');
    }

    public function test_update_photo_analysis_enabled_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'onboarding' => [
                'ai_onboarding_photo_analysis_enabled' => false,
            ],
        ])->assertOk()->assertJsonPath('onboarding.ai_onboarding_photo_analysis_enabled', false);

        $this->assertDatabaseHas('product_settings', ['key' => 'ai_onboarding_photo_analysis_enabled']);

        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('onboarding.ai_onboarding_photo_analysis_enabled', false);
    }

    public function test_update_realtime_bridge_token_ttl(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'integration' => [
                'realtime_bridge_token_ttl_hours' => 48,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('integration.realtime_bridge_token_ttl_hours', 48);
    }

    public function test_update_realtime_bridge_token_ttl_rejects_out_of_range(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'integration' => [
                'realtime_bridge_token_ttl_hours' => 200,
            ],
        ])->assertUnprocessable();
    }

    public function test_update_ai_match_daily_reminder_settings_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'matching' => [
                'ai_match_daily_reminder_enabled' => false,
                'ai_match_daily_reminder_time' => '18:30',
                'ai_match_reminder_interval_days' => 5,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('matching.ai_match_daily_reminder_enabled', false)
            ->assertJsonPath('matching.ai_match_daily_reminder_time', '18:30')
            ->assertJsonPath('matching.ai_match_reminder_interval_days', 5);

        $this->assertDatabaseHas('product_settings', ['key' => 'ai_match_daily_reminder_enabled']);
        $this->assertDatabaseHas('product_settings', ['key' => 'ai_match_daily_reminder_time']);
        $this->assertDatabaseHas('product_settings', ['key' => 'ai_match_reminder_interval_days']);
    }

    public function test_update_onboarding_incomplete_reminder_settings_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'onboarding' => [
                'onboarding_incomplete_reminder_enabled' => false,
                'onboarding_incomplete_reminder_delay_hours' => 48,
                'onboarding_incomplete_reminder_interval_hours' => 12,
                'onboarding_incomplete_reminder_max_repeats' => 2,
                'onboarding_incomplete_reminder_message' => 'بیا اپ رو باز کن',
                'onboarding_incomplete_reminder_button_text' => 'ورود به اپ',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('onboarding.onboarding_incomplete_reminder_enabled', false)
            ->assertJsonPath('onboarding.onboarding_incomplete_reminder_delay_hours', 48)
            ->assertJsonPath('onboarding.onboarding_incomplete_reminder_interval_hours', 12)
            ->assertJsonPath('onboarding.onboarding_incomplete_reminder_max_repeats', 2)
            ->assertJsonPath('onboarding.onboarding_incomplete_reminder_message', 'بیا اپ رو باز کن')
            ->assertJsonPath('onboarding.onboarding_incomplete_reminder_button_text', 'ورود به اپ');

        $this->assertDatabaseHas('product_settings', ['key' => 'onboarding_incomplete_reminder_enabled']);
        $this->assertDatabaseHas('product_settings', ['key' => 'onboarding_incomplete_reminder_message']);
    }

    public function test_update_onboarding_incomplete_reminder_rejects_out_of_range(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'onboarding' => [
                'onboarding_incomplete_reminder_max_repeats' => 11,
            ],
        ])->assertUnprocessable();

        $this->putJson('/api/admin/settings', [
            'onboarding' => [
                'onboarding_incomplete_reminder_delay_hours' => 0,
            ],
        ])->assertUnprocessable();
    }

    public function test_onboarding_incomplete_reminder_test_send_by_telegram_chat_id(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        Http::fake([
            'https://telegram-integration.test/webhook' => Http::response('', 200),
        ]);

        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => '99887766',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->postJson('/api/admin/settings/onboarding-incomplete-reminder/test', [
            'telegram_chat_id' => '99887766',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('telegram_chat_id', '99887766');

        Http::assertSent(fn ($request) => $request->url() === 'https://telegram-integration.test/webhook'
            && ($request['event_type'] ?? null) === 'OnboardingIncompleteReminder'
            && ($request['external_user_id'] ?? null) === '99887766'
            && ($request['data']['is_test'] ?? null) === true);

        $this->assertSame(1, MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->count());
    }

    public function test_onboarding_incomplete_reminder_test_send_not_found(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->postJson('/api/admin/settings/onboarding-incomplete-reminder/test', [
            'telegram_chat_id' => 'missing-chat',
        ])
            ->assertNotFound()
            ->assertJsonPath('code', 'onboarding_incomplete_reminder.telegram_chat_not_found');
    }

    public function test_update_ai_match_cooldown_days_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'matching' => [
                'ai_match_cooldown_days' => 14,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('matching.ai_match_cooldown_days', 14);

        $this->assertDatabaseHas('product_settings', ['key' => 'ai_match_cooldown_days']);
    }

    public function test_update_ai_match_daily_reminder_time_rejects_invalid_format(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'matching' => [
                'ai_match_daily_reminder_time' => '25:99',
            ],
        ])->assertUnprocessable();
    }

    public function test_update_chat_media_signed_url_settings_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'chat_media_signed_url_expiry_enabled' => false,
                'chat_media_signed_url_ttl_hours' => 12,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('chat.chat_media_signed_url_expiry_enabled', false)
            ->assertJsonPath('chat.chat_media_signed_url_ttl_hours', 12);

        $this->assertDatabaseHas('product_settings', ['key' => 'chat_media_signed_url_expiry_enabled']);
        $this->assertDatabaseHas('product_settings', ['key' => 'chat_media_signed_url_ttl_hours']);
    }

    public function test_update_chat_media_signed_url_ttl_rejects_out_of_range(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'chat_media_signed_url_ttl_hours' => 9000,
            ],
        ])->assertUnprocessable();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'chat_media_signed_url_ttl_hours' => 0,
            ],
        ])->assertUnprocessable();
    }

    public function test_update_chat_media_signed_url_expiry_enabled_only_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'chat_media_signed_url_expiry_enabled' => false,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('chat.chat_media_signed_url_expiry_enabled', false)
            ->assertJsonPath('chat.chat_media_signed_url_ttl_hours', 1);
    }

    public function test_update_chat_request_settings_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_max_pending_outgoing' => 5,
                'direct_request_ttl_hours' => 72,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('chat.direct_request_max_pending_outgoing', 5)
            ->assertJsonPath('chat.direct_request_ttl_hours', 72);

        $this->assertDatabaseHas('product_settings', ['key' => 'direct_request_max_pending_outgoing']);
        $this->assertDatabaseHas('product_settings', ['key' => 'direct_request_ttl_hours']);

        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('chat.direct_request_max_pending_outgoing', 5)
            ->assertJsonPath('chat.direct_request_ttl_hours', 72);
    }

    public function test_update_chat_request_max_pending_only_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_max_pending_outgoing' => 10,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('chat.direct_request_max_pending_outgoing', 10)
            ->assertJsonPath('chat.direct_request_ttl_hours', 48);
    }

    public function test_update_chat_request_ttl_only_round_trips(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_ttl_hours' => 24,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('chat.direct_request_max_pending_outgoing', 3)
            ->assertJsonPath('chat.direct_request_ttl_hours', 24);
    }

    public function test_update_chat_request_settings_accepts_boundary_values(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_max_pending_outgoing' => 1,
                'direct_request_ttl_hours' => 1,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('chat.direct_request_max_pending_outgoing', 1)
            ->assertJsonPath('chat.direct_request_ttl_hours', 1);

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_max_pending_outgoing' => 50,
                'direct_request_ttl_hours' => 720,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('chat.direct_request_max_pending_outgoing', 50)
            ->assertJsonPath('chat.direct_request_ttl_hours', 720);
    }

    public function test_update_chat_request_settings_rejects_out_of_range(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_max_pending_outgoing' => 0,
            ],
        ])->assertUnprocessable();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_max_pending_outgoing' => 51,
            ],
        ])->assertUnprocessable();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_ttl_hours' => 0,
            ],
        ])->assertUnprocessable();

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'direct_request_ttl_hours' => 721,
            ],
        ])->assertUnprocessable();
    }

    public function test_update_referral_award_trigger_and_share_templates(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'referral' => [
                'referral_award_trigger' => 'signup',
                'referral_share_url_templates' => [
                    'Web' => '{app_url}/invite/{code}',
                    'Telegram' => 'https://t.me/Bot?start={code}',
                    'Bale' => '',
                    'Rubika' => '',
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('referral.referral_award_trigger', 'signup')
            ->assertJsonPath('referral.referral_share_url_templates.Telegram', 'https://t.me/Bot?start={code}');
    }
}
