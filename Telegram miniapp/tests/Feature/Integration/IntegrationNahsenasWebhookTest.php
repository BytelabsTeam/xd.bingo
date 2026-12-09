<?php

namespace Tests\Feature\Integration;

use App\Enums\ConversationState;
use App\Models\ProcessedWebhookEvent;
use App\Services\MiniApp\Chat\ChatPresenceStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationNahsenasWebhookTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    #[Test]
    public function it_pushes_notification_with_deep_link_for_incoming_text_message(): void
    {
        // Chat lives in the Mini App: an incoming text produces two push
        // messages (emoji, then sender + preview) with a deep link into the conversation.
        Http::fake([
            'https://core.test/api/chat/sessions/*' => Http::response([
                'id' => 7,
                'direct_chat_gate' => [
                    'status' => 'accepted',
                    'can_compose' => true,
                    'show_resend_cta' => false,
                    'show_accept_prompt' => false,
                ],
            ], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatMessageReceived', [
            'message_id' => 42,
            'session_id' => 7,
            'sender_id' => 77,
            'sender_display_name' => 'Sina',
            'content_type' => 'Text',
            'body' => 'Hello partner',
        ]))->assertOk()->assertJson(['status' => 'accepted']);

        $sendMessages = [];
        Http::assertSent(function ($request) use (&$sendMessages) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $sendMessages[] = $request->data();

            return true;
        });

        $this->assertCount(2, $sendMessages);
        $this->assertSame('💬', $sendMessages[0]['text'] ?? null);

        $second = json_encode($sendMessages[1], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Sina بهت پیام جدید ارسال کرده', $second);
        $this->assertStringContainsString('Hello partner', $second);
        $this->assertStringContainsString('<blockquote>', $second);
        $this->assertSame('HTML', $sendMessages[1]['parse_mode'] ?? null);

        // Reply button must appear above the Mini App open button in the markup.
        $markup = $sendMessages[1]['reply_markup'] ?? null;
        $this->assertIsArray($markup);
        $rows = $markup['inline_keyboard'] ?? [];
        $this->assertCount(2, $rows);
        $this->assertSame('پاسخ دادن', $rows[0][0]['text'] ?? null);
        $this->assertSame('cr:7:42', $rows[0][0]['callback_data'] ?? null);
        $this->assertSame('مشاهده پروفایل', $rows[1][0]['text'] ?? null);
        $this->assertArrayHasKey('web_app', $rows[1][0] ?? []);
        $this->assertStringContainsString('profile-77', (string) ($rows[1][0]['web_app']['url'] ?? ''));
        $this->assertSame('باز کردن گفتگو', $rows[1][1]['text'] ?? null);
        $this->assertArrayHasKey('web_app', $rows[1][1] ?? []);
        $this->assertStringContainsString('chat-7', (string) ($rows[1][1]['web_app']['url'] ?? ''));


        // Name comes from webhook; Core profile is not queried.
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/profile/'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/chat/messages'));
    }

    #[Test]
    public function it_omits_quick_reply_for_pending_direct_chat_accept_prompt(): void
    {
        Http::fake([
            'https://core.test/api/chat/sessions/*' => Http::response([
                'id' => 7,
                'direct_chat_gate' => [
                    'status' => 'pending',
                    'viewer_is_initiator' => false,
                    'can_compose' => false,
                    'show_resend_cta' => false,
                    'show_accept_prompt' => true,
                ],
            ], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatMessageReceived', [
            'message_id' => 42,
            'session_id' => 7,
            'sender_id' => 77,
            'sender_display_name' => 'Sina',
            'content_type' => 'Text',
            'body' => 'Hello partner',
        ]))->assertOk()->assertJson(['status' => 'accepted']);

        $sendMessages = [];
        Http::assertSent(function ($request) use (&$sendMessages) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $sendMessages[] = $request->data();

            return true;
        });

        $this->assertCount(2, $sendMessages);
        $second = json_encode($sendMessages[1], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Sina بهت پیام مستقیم ارسال کرده', $second);
        $this->assertStringContainsString('Hello partner', $second);
        $this->assertStringContainsString('<blockquote>', $second);
        $this->assertStringContainsString('مینی‌اپ', $second);
        $this->assertSame('HTML', $sendMessages[1]['parse_mode'] ?? null);
        $this->assertStringNotContainsString('پاسخ دادن', $second);
        $this->assertStringNotContainsString('cr:7:42', $second);
        $this->assertStringContainsString('مشاهده درخواست', $second);

        $markup = $sendMessages[1]['reply_markup'] ?? null;
        $this->assertIsArray($markup);
        $rows = $markup['inline_keyboard'] ?? [];
        $this->assertCount(1, $rows);
        $this->assertSame('مشاهده درخواست', $rows[0][1]['text'] ?? null);
    }

    #[Test]
    public function it_uses_anonymous_label_when_sender_display_name_is_null(): void
    {
        Http::fake([
            'https://core.test/api/chat/sessions/*' => Http::response(['id' => 7], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatMessageReceived', [
            'session_id' => 7,
            'sender_id' => 77,
            'sender_display_name' => null,
            'content_type' => 'Text',
            'body' => 'hi',
        ]))->assertOk();

        $sendMessages = [];
        Http::assertSent(function ($request) use (&$sendMessages) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $sendMessages[] = $request->data();

            return true;
        });

        $this->assertCount(2, $sendMessages);
        $this->assertStringContainsString('ناشناس بهت پیام جدید ارسال کرده', json_encode($sendMessages[1], JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('hi', json_encode($sendMessages[1], JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    public function it_skips_bot_push_when_recipient_is_viewing_session_in_mini_app(): void
    {
        app(ChatPresenceStore::class)->touch('12345', 7);

        Http::fake([
            'https://core.test/api/profile/77' => Http::response(['display_name' => 'Sina'], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatMessageReceived', [
            'message_id' => 42,
            'session_id' => 7,
            'sender_id' => 77,
            'content_type' => 'Text',
            'body' => 'Hello partner',
        ]))->assertOk()->assertJson(['status' => 'accepted']);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sendMessage'));
    }

    #[Test]
    public function it_still_pushes_when_recipient_views_a_different_session(): void
    {
        app(ChatPresenceStore::class)->touch('12345', 99);

        Http::fake([
            'https://core.test/api/chat/sessions/*' => Http::response(['id' => 7], 200),
            'https://core.test/api/profile/77' => Http::response(['display_name' => 'Sina'], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatMessageReceived', [
            'message_id' => 42,
            'session_id' => 7,
            'sender_id' => 77,
            'content_type' => 'Text',
            'body' => 'Hello partner',
        ]))->assertOk()->assertJson(['status' => 'accepted']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage'));
    }

    #[Test]
    public function it_pushes_media_notification_for_incoming_media_message(): void
    {
        Http::fake([
            'https://core.test/api/chat/sessions/*' => Http::response(['id' => 9], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatMessageReceived', [
            'session_id' => 9,
            'content_type' => 'Media',
            'media_ref' => 'https://cdn.test/photo.jpg',
        ]))->assertOk();

        $sendMessages = [];
        Http::assertSent(function ($request) use (&$sendMessages) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $sendMessages[] = $request->data();

            return true;
        });

        $this->assertCount(2, $sendMessages);
        $this->assertSame('📎', $sendMessages[0]['text'] ?? null);

        $second = json_encode($sendMessages[1], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('📎 یک رسانه', $second);
        $this->assertStringContainsString('<blockquote>', $second);
        $this->assertStringContainsString('chat-9', $second);
        // The media URL is never exposed in the bot notification.
        $this->assertStringNotContainsString('cdn.test/photo.jpg', $second);
    }

    #[Test]
    public function it_skips_match_found_system_chat_message(): void
    {
        Http::fake();

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatMessageReceived', [
            'session_id' => 12,
            'content_type' => 'System',
            'system_event' => 'MatchFound',
            'body' => '',
        ]))->assertOk();

        // MatchFound system messages are intentionally ignored here;
        // the MatchFound webhook event handles the notification instead.
        Http::assertNothingSent();
    }

    #[Test]
    public function it_skips_any_system_chat_message(): void
    {
        // System lines (match found, profile shared, etc.) are owned by their
        // dedicated webhook handlers — the message handler always ignores them.
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatMessageReceived', [
            'session_id' => 3,
            'content_type' => 'System',
            'system_event' => 'Custom',
            'body' => 'System line text',
        ]))->assertOk();

        Http::assertNothingSent();
    }

    #[Test]
    public function it_delivers_match_found_notification_with_open_chat_deep_link(): void
    {
        // A random match is now just a notification with a deep link into the
        // matched session in the Mini App — no in-bot "stop chat" controls.
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('MatchFound', [
            'session_id' => 12,
            'partner_user_id' => 99,
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $data = $request->data();
            $text = (string) ($data['text'] ?? '');
            $markup = json_encode($data['reply_markup'] ?? [], JSON_UNESCAPED_UNICODE);

            return str_contains($text, 'هم‌صحبت پیدا شد')
                && str_contains($markup, 'شروع گفتگو')
                && str_contains($markup, 'chat-12')
                && ! str_contains($markup, 'توقف چت');
        });
    }

    #[Test]
    public function it_delivers_chat_request_received_with_mini_app_button(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        Http::fake([
            'https://core.test/api/profile/10' => Http::response(['display_name' => 'Sina'], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 901]]),
        ]);

        $this->seedConversation('12345', ConversationState::MainMenu);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatRequestReceived', [
            'request_id' => 5,
            'from_user_id' => 10,
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $encoded = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

            return str_contains($encoded, 'درخواست چت جدید')
                && str_contains($encoded, 'Sina می‌خواهد با شما گفتگو کند')
                && str_contains($encoded, 'مشاهده پروفایل')
                && str_contains($encoded, 'request-5')
                && ! str_contains($encoded, 'cr:a:5');
        });

        $conversation = $this->assertConversationState('12345', ConversationState::MainMenu);
        $this->assertSame(901, $conversation->context['chat_request_message_ids']['5'] ?? null);
    }

    #[Test]
    public function it_notifies_sender_with_deep_link_when_request_accepted_via_webhook(): void
    {
        // Acceptance no longer activates an in-bot chat. The initiator just gets
        // a notification with a deep link straight into the new DM thread; the
        // bot conversation state is left untouched.
        $this->seedConversation('sender-1', ConversationState::MainMenu);

        Http::fake([
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatRequestUpdated', [
            'request_id' => 5,
            'status' => 'Accepted',
            'chat_session_id' => 42,
        ], ['external_user_id' => 'sender-1']))->assertOk();

        $this->assertConversationState('sender-1', ConversationState::MainMenu);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $encoded = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

            return str_contains($encoded, 'پذیرفته شد')
                && str_contains($encoded, 'شروع گفتگو')
                && str_contains($encoded, 'chat-42')
                && ! str_contains($encoded, 'توقف چت');
        });

        // No Core lookups happen for the acceptance notification.
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'core.test'));
    }

    #[Test]
    public function it_delivers_chat_request_rejected_message(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatRequestUpdated', [
            'request_id' => 5,
            'status' => 'Rejected',
        ]))->assertOk();

        Http::assertSent(fn ($r) => str_contains(json_encode($r->data(), JSON_UNESCAPED_UNICODE), 'درخواست شما رد شد'));
    }

    #[Test]
    public function it_delivers_generic_update_for_other_request_statuses(): void
    {
        // Statuses without a dedicated message (e.g. the legacy "Waiting" queue
        // status, now irrelevant under multi-session) fall back to a generic
        // status-updated notification.
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ChatRequestUpdated', [
            'request_id' => 5,
            'status' => 'Waiting',
        ]))->assertOk();

        Http::assertSent(fn ($r) => str_contains(json_encode($r->data(), JSON_UNESCAPED_UNICODE), 'وضعیت درخواست گفتگو به‌روزرسانی شد'));
    }

    #[Test]
    public function it_delivers_anonymous_message_received(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('AnonymousMessageReceived', [
            'session_id' => 1,
            'message_id' => 2,
        ]))->assertOk();

        Http::assertSent(fn ($r) => str_contains(json_encode($r->data()), 'al:inbox'));
    }

    #[Test]
    public function it_swallows_wallet_balance_changed_without_telegram_delivery(): void
    {
        Http::fake([
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('WalletBalanceChanged', [
            'balance' => 10,
        ]))->assertOk();

        Http::assertNothingSent();
    }

    #[Test]
    public function it_delivers_profile_revealed_event(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ProfileRevealed', [
            'session_id' => 8,
            'by_user_id' => 3,
        ]))->assertOk();

        $this->assertTelegramApiCalled('sendMessage');
    }

    #[Test]
    public function it_delivers_referral_qualified_progress(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ReferralQualified', [
            'referee_id' => 5,
            'qualified_count' => 3,
            'next_milestone' => [
                'milestone_key' => 'pro',
                'plan_code' => 'pro',
                'threshold' => 5,
                'remaining' => 2,
            ],
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $text = (string) ($request->data()['text'] ?? '');

            return str_contains($text, '3')
                && str_contains($text, 'پرو')
                && ! str_contains($text, 'سکه');
        });
    }

    #[Test]
    public function it_delivers_referral_milestone_reached(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ReferralMilestoneReached', [
            'milestone_key' => 'pro',
            'plan_code' => 'pro',
            'threshold' => 5,
            'qualified_count' => 5,
            'duration' => '1_month',
            'subscription_id' => 123,
            'granted' => true,
            'next_milestone' => [
                'milestone_key' => 'plus',
                'plan_code' => 'plus',
                'threshold' => 10,
                'remaining' => 5,
            ],
            'cta_key' => 'referral.milestone.cta.next_plus',
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $text = (string) ($request->data()['text'] ?? '');

            return str_contains($text, 'پرو')
                && str_contains($text, 'پلاس');
        });
    }

    #[Test]
    public function it_delivers_ai_match_daily_ready_with_sparkles_deep_link(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('AiMatchDailyReady', [
            'period_id' => '2026-07-05',
            'list_size' => 5,
            'first_period_free' => false,
            'preview' => 'Your daily AI matches are ready',
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $text = (string) ($data['text'] ?? '');
            $markup = json_encode($data['reply_markup'] ?? [], JSON_UNESCAPED_UNICODE);

            return str_contains($text, 'مچ‌های روزانه AI آماده‌اند')
                && str_contains($markup, 'مشاهده مچ AI')
                && str_contains($markup, 'sparkles')
                && ! str_contains($text, 'Your daily AI matches are ready');
        });
    }

    #[Test]
    public function it_delivers_ai_match_daily_ready_first_period_free_copy(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('AiMatchDailyReady', [
            'period_id' => '2026-07-05',
            'list_size' => 5,
            'first_period_free' => true,
            'preview' => 'Your daily AI matches are ready',
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $text = (string) ($request->data()['text'] ?? '');

            return str_contains($text, 'اولین لیستت کاملاً رایگانه');
        });
    }

    #[Test]
    public function it_delivers_onboarding_incomplete_reminder_with_admin_copy_and_root_miniapp(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('OnboardingIncompleteReminder', [
            'body' => 'بیا انبوردینگ رو تموم کن',
            'button_text' => 'ورود به اپ',
            'reminder_index' => 1,
            'max_repeats' => 3,
            'preview' => 'بیا انبوردینگ رو تموم کن',
        ], [
            'event_id' => '550e8400-e29b-41d4-a716-4466554400a1',
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $text = (string) ($data['text'] ?? '');
            $markupRaw = $data['reply_markup'] ?? [];
            $markup = is_string($markupRaw)
                ? $markupRaw
                : json_encode($markupRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return str_contains($text, 'بیا انبوردینگ رو تموم کن')
                && str_contains($markup, 'ورود به اپ')
                && str_contains($markup, 'https://example.com/miniapp/stranger-chat')
                && ! str_contains($markup, 'sparkles');
        });
    }

    #[Test]
    public function it_skips_onboarding_incomplete_reminder_when_body_empty(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('OnboardingIncompleteReminder', [
            'body' => '   ',
            'button_text' => 'باز کردن اپ',
            'reminder_index' => 1,
            'max_repeats' => 3,
        ], [
            'event_id' => '550e8400-e29b-41d4-a716-4466554400a2',
        ]))->assertOk();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sendMessage'));
    }

    #[Test]
    public function it_delivers_liked_you_bot_notification_with_likes_deep_link(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('LikedYou', [
            'like_id' => 99,
            'from_user_id' => 42,
            'from_display_name' => 'سارا',
            'preview' => 'سارا liked you',
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $text = (string) ($data['text'] ?? '');
            $markup = json_encode($data['reply_markup'] ?? [], JSON_UNESCAPED_UNICODE);

            return str_contains($text, 'یه نفر لایکت کرده')
                && str_contains($text, 'ببین کی بوده 👇')
                && str_contains($markup, 'مشاهده لایک‌ها')
                && str_contains($markup, 'likes')
                && ! str_contains($text, 'Someone liked you')
                && ! str_contains($text, 'هویت تا قبل از باز کردن');
        });
    }

    #[Test]
    public function it_delivers_profile_viewed_bot_notification_with_views_deep_link(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('ProfileViewed', [
            'profile_view_id' => 17,
            'from_user_id' => 42,
            'preview' => 'Someone viewed your profile — open the app to see who',
        ]))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $text = (string) ($data['text'] ?? '');
            $markup = json_encode($data['reply_markup'] ?? [], JSON_UNESCAPED_UNICODE);

            return str_contains($text, 'یکی پروفایلت رو دید')
                && str_contains($text, 'بزن ببین کیه 👇')
                && str_contains($markup, 'مشاهده بازدیدها')
                && str_contains($markup, 'views')
                && ! str_contains($text, 'سارا')
                && ! str_contains($text, 'Someone viewed');
        });
    }

    #[Test]
    public function it_delivers_likes_matched_as_three_telegram_messages(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('LikesMatched', [
            'like_id' => 99,
            'from_user_id' => 42,
            'from_display_name' => 'سارا',
            'chat_session_id' => 77,
            'preview' => 'matched',
        ]))->assertOk();

        $texts = [];
        Http::assertSent(function ($request) use (&$texts) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $texts[] = (string) ($request->data()['text'] ?? '');

            return true;
        });

        $this->assertSame(['🎉', '👍'], array_slice($texts, 0, 2));
        $this->assertTrue(collect($texts)->contains(fn (string $t) => str_contains($t, 'تبریک')
            && str_contains($t, '"سارا"')
            && str_contains($t, 'مچ شدید')));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $data = $request->data();
            $text = (string) ($data['text'] ?? '');
            if (! str_contains($text, 'تبریک')) {
                return false;
            }
            $markup = json_encode($data['reply_markup'] ?? [], JSON_UNESCAPED_UNICODE);

            return str_contains($markup, 'شروع گفتگو')
                && str_contains($markup, 'chat-77');
        });
    }

    #[Test]
    public function it_delivers_discovery_list_refreshed_event(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('DiscoveryListRefreshed', [
            'period_id' => 9,
        ]))->assertOk();

        $this->assertTelegramApiCalled('sendMessage');
    }

    #[Test]
    public function it_deduplicates_webhook_by_event_id(): void
    {
        Http::fake(['https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []])]);

        $payload = $this->nahsenasWebhookPayload('MatchFound', ['session_id' => 1], [
            'event_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        ]);

        $this->postNahsenasWebhook($payload)->assertOk()->assertJson(['status' => 'accepted']);
        $this->postNahsenasWebhook($payload)->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertSame(1, $this->countHttpCallsTo('api.telegram.test'));
        $this->assertSame(1, ProcessedWebhookEvent::query()->count());
    }

    #[Test]
    #[DataProvider('ignoredPlatformProvider')]
    public function it_ignores_non_telegram_platform_webhooks(string $platform): void
    {
        Http::fake();

        $this->postNahsenasWebhook($this->nahsenasWebhookPayload('MatchFound', [], [
            'platform' => $platform,
            'event_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        ]))->assertOk()->assertJson(['status' => 'ignored']);

        Http::assertNothingSent();
    }

    /** @return array<string, array{0: string}> */
    public static function ignoredPlatformProvider(): array
    {
        return [
            'bale' => ['Bale'],
            'web' => ['Web'],
        ];
    }

    #[Test]
    #[DataProvider('invalidWebhookPayloadProvider')]
    public function it_returns_unprocessable_for_invalid_webhook_payload(array $payload): void
    {
        $this->postNahsenasWebhook($payload)->assertStatus(422);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function invalidWebhookPayloadProvider(): array
    {
        return [
            'empty' => [[]],
            'missing event_id' => [[
                'event_type' => 'MatchFound',
                'platform' => 'Telegram',
                'external_user_id' => '1',
                'occurred_at' => '2026-06-03T12:00:00+00:00',
                'data' => [],
            ]],
            'invalid event_type' => [[
                'event_id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
                'event_type' => 'UnknownEvent',
                'platform' => 'Telegram',
                'external_user_id' => '1',
                'occurred_at' => '2026-06-03T12:00:00+00:00',
                'data' => [],
            ]],
            'invalid platform' => [[
                'event_id' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
                'event_type' => 'MatchFound',
                'platform' => 'InvalidPlatform',
                'external_user_id' => '1',
                'occurred_at' => '2026-06-03T12:00:00+00:00',
                'data' => [],
            ]],
        ];
    }
}
