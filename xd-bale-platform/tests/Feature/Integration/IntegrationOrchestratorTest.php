<?php

namespace Tests\Feature\Integration;

use App\Enums\ConversationState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationOrchestratorTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    #[Test]
    public function it_syncs_member_profile_on_first_interaction(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 99], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(6, '15', 'چت تصادفی'));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/account/me')) {
                return false;
            }

            $body = $request->data();

            // display_name is intentionally NOT sent in profile_snapshot.
            return ! isset($body['member_sync']['profile_snapshot'])
                && ($body['member_sync']['metadata']['telegram_username'] ?? '') === '@ali'
                && ($body['member_sync']['metadata']['language_code'] ?? '') === 'fa';
        });
    }

    #[Test]
    public function it_persists_core_user_id_from_me_response(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 42], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(7, '16', '/start'));

        $conversation = $this->assertConversationState('16', ConversationState::MainMenu);
        $this->assertSame(42, $conversation->core_user_id);
    }

    #[Test]
    public function it_blocks_unsupported_media_before_handler(): void
    {
        $this->fakeHttpDefaults();

        $this->seedConversation('18', ConversationState::MainMenu);

        $update = $this->telegramMessageUpdateData(9, '18', null, null, true);
        $this->processUpdate($update);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/chat/messages'));
        $this->assertTelegramApiCalled('sendMessage');
    }
}
