<?php

namespace Tests\Feature;

use App\Contracts\ChatReply\ChatReplyPendingStoreInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\ChatReply\PendingChatReply;
use App\Enums\ConversationState;
use App\Enums\MediaKind;
use App\Services\Telegram\BotMessages;
use App\Services\Webhook\Handlers\DeliverChatMessageHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class ChatReplyFlowTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    private FakeTelegramMessenger $bot;

    private ChatReplyPendingStoreInterface $store;

    private const USER = '12345';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('nahsenas.core_base_url', 'https://core.test');

        $this->bot = new FakeTelegramMessenger;
        $this->app->instance(TelegramMessengerInterface::class, $this->bot);

        $this->store = $this->app->make(ChatReplyPendingStoreInterface::class);

        $this->seedConversation(self::USER, ConversationState::MainMenu);
    }

    #[Test]
    public function callback_arms_compose_mode_with_cancel_keyboard(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1], 200),
        ]);

        $this->processUpdate($this->telegramCallbackUpdateData(
            1,
            self::USER,
            DeliverChatMessageHandler::REPLY_CALLBACK_PREFIX.'7:42',
        ));

        $pending = $this->store->get(self::USER);
        $this->assertNotNull($pending);
        $this->assertSame(7, $pending->sessionId);
        $this->assertSame(42, $pending->replyToMessageId);

        $prompt = $this->bot->lastSent();
        $this->assertNotNull($prompt);
        $this->assertSame(BotMessages::replyPrompt(), $prompt['text']);
        $this->assertSame(
            BotMessages::cancelReplyButton(),
            $prompt['params']['reply_markup']['keyboard'][0][0]['text'] ?? null,
        );
        $this->assertCount(1, $this->bot->answered);
    }

    #[Test]
    public function text_reply_posts_to_core_with_reply_to_message_id(): void
    {
        $this->store->put(self::USER, new PendingChatReply(7, 42));

        Http::fake([
            'https://core.test/api/chat/messages' => Http::response([
                'client_message_id' => '11111111-1111-4111-8111-111111111111',
                'session_id' => 7,
                'status' => 'accepted',
            ], 202),
            'https://core.test/*' => Http::response(['id' => 1], 200),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(2, self::USER, 'سلام دوباره'));

        $this->assertNull($this->store->get(self::USER));

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://core.test/api/chat/messages') {
                return false;
            }

            $data = $request->data();

            return ($data['session_id'] ?? null) == 7
                && ($data['reply_to_message_id'] ?? null) == 42
                && ($data['content_type'] ?? null) === 'Text'
                && ($data['body'] ?? null) === 'سلام دوباره'
                && is_string($data['client_message_id'] ?? null);
        });

        $this->assertSame(BotMessages::replySent(), $this->bot->lastSent()['text'] ?? null);
    }

    #[Test]
    public function cancel_button_text_clears_pending_state(): void
    {
        $this->store->put(self::USER, new PendingChatReply(7, 42));

        Http::fake(['https://core.test/*' => Http::response(['id' => 1], 200)]);

        $this->processUpdate($this->telegramMessageUpdateData(
            3,
            self::USER,
            BotMessages::cancelReplyButton(),
        ));

        $this->assertNull($this->store->get(self::USER));
        $this->assertSame(BotMessages::replyCancelled(), $this->bot->lastSent()['text'] ?? null);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/chat/messages'));
    }

    #[Test]
    public function slash_command_exits_compose_and_runs_start(): void
    {
        $this->store->put(self::USER, new PendingChatReply(7, 42));

        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(4, self::USER, '/start'));

        $this->assertNull($this->store->get(self::USER));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/chat/messages'));

        $texts = array_column($this->bot->messagesTo(self::USER), 'text');
        $this->assertNotContains(BotMessages::replyCancelled(), $texts);
        // /start still produces a welcome / menu message via GlobalCommandHandler.
        $this->assertNotEmpty($this->bot->messagesTo(self::USER));
    }

    #[Test]
    public function photo_reply_uploads_media_then_sends_with_reply_to(): void
    {
        $this->store->put(self::USER, new PendingChatReply(7, 42));

        $token = '123456:TEST';

        Http::fake([
            'https://api.telegram.test/bot'.$token.'/getFile' => Http::response([
                'ok' => true,
                'result' => ['file_id' => 'photo-1', 'file_path' => 'photos/a.jpg'],
            ], 200),
            'https://api.telegram.test/file/bot'.$token.'/photos/a.jpg' => Http::response('image-bytes', 200, [
                'Content-Type' => 'image/jpeg',
            ]),
            'https://core.test/api/chat/media' => Http::response([
                'media_ref' => 'chat_media/uuid.jpg',
                'media_kind' => 'Image',
            ], 201),
            'https://core.test/api/chat/messages' => Http::response([
                'client_message_id' => '22222222-2222-4222-8222-222222222222',
                'session_id' => 7,
                'status' => 'accepted',
            ], 202),
            'https://core.test/*' => Http::response(['id' => 1], 200),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(
            5,
            self::USER,
            null,
            photoFileId: 'photo-1',
            caption: 'با کپشن',
            mediaFileId: 'photo-1',
            mediaKind: MediaKind::Image,
        ));

        $this->assertNull($this->store->get(self::USER));

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/chat/media'));
        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://core.test/api/chat/messages') {
                return false;
            }

            $data = $request->data();

            return ($data['content_type'] ?? null) === 'Media'
                && ($data['media_ref'] ?? null) === 'chat_media/uuid.jpg'
                && ($data['media_kind'] ?? null) === 'Image'
                && ($data['body'] ?? null) === 'با کپشن'
                && ($data['reply_to_message_id'] ?? null) == 42;
        });
    }
}
