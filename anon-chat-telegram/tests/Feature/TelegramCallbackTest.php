<?php

namespace Tests\Feature;

use App\Services\Conversation\ConversationOrchestrator;
use App\DTO\Telegram\TelegramUpdateData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TelegramCallbackTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_answers_callback_query_on_menu_navigation(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => true]),
        ]);

        $conversation = \App\Models\TelegramConversation::query()->create([
            'external_user_id' => '42',
            'state' => \App\Enums\ConversationState::RandomMatchMenu->value,
            'context' => [],
        ]);

        $update = new TelegramUpdateData(
            updateId: 10,
            type: 'callback_query',
            externalUserId: '42',
            text: null,
            callbackQueryId: 'cb-99',
            callbackData: 'nav:menu',
            messageId: 3,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => 42, 'first_name' => 'Ali'],
            chat: ['id' => 42, 'type' => 'private'],
        );

        app(ConversationOrchestrator::class)->process($update);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'answerCallbackQuery'));
    }
}
