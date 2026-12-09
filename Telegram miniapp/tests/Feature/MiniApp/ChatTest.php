<?php

namespace Tests\Feature\MiniApp;

use App\Services\MiniApp\Chat\ChatPresenceStore;
use App\Services\MiniApp\MiniAppTokenService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Telegram-only chat presence (skip bot push while viewing a thread).
 * Chat REST/WS go directly to Core (contract 2.14.0).
 */
class ChatTest extends TestCase
{
    private const MEMBER = 'chat-member-1';

    private function request()
    {
        $token = app(MiniAppTokenService::class)->issue(self::MEMBER);

        return $this->withToken($token)->withHeader('X-Dev-Telegram-User-Id', self::MEMBER);
    }

    #[Test]
    public function it_updates_and_clears_chat_presence(): void
    {
        $this->request()
            ->putJson('/api/miniapp/chat/presence', ['session_id' => 42])
            ->assertOk()
            ->assertJsonPath('data.ok', true);

        $store = app(ChatPresenceStore::class);
        $this->assertTrue($store->isViewing(self::MEMBER, 42));

        $this->request()
            ->deleteJson('/api/miniapp/chat/presence')
            ->assertOk()
            ->assertJsonPath('data.ok', true);

        $this->assertFalse($store->isViewing(self::MEMBER, 42));
    }

    #[Test]
    public function it_validates_presence_session_id(): void
    {
        $this->request()
            ->putJson('/api/miniapp/chat/presence', [])
            ->assertStatus(422);
    }
}
