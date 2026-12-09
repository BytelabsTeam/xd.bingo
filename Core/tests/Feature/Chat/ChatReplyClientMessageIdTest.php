<?php

namespace Tests\Feature\Chat;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Jobs\PersistChatMessageJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatOutboundPersistService;
use App\Services\Chat\ChatOutboundPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatReplyClientMessageIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_reply_to_client_message_id_links_after_parent_persists(): void
    {
        [$session, $sender] = $this->activeSession();

        $parentClientId = 'dddddddd-dddd-dddd-dddd-dddddddddddd';
        $childClientId = 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee';

        $parentPayload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'parent',
            clientMessageId: $parentClientId,
        );

        $pipeline = app(ChatOutboundPipeline::class);
        $pipeline->acceptOutboundMessage($sender, $session, $parentPayload);

        $childPayload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'child reply',
            clientMessageId: $childClientId,
            replyToClientMessageId: $parentClientId,
        );

        $pipeline->acceptOutboundMessage($sender, $session, $childPayload);

        $parentJob = new PersistChatMessageJob($session->id, $sender->id, $parentPayload, microtime(true));
        $parentJob->handle(app(\App\Services\Chat\ChatOutboundPersistService::class));

        $childJob = new PersistChatMessageJob($session->id, $sender->id, $childPayload, microtime(true));
        $childJob->handle(app(\App\Services\Chat\ChatOutboundPersistService::class));

        $parent = ChatMessage::query()->where('body', 'parent')->sole();
        $child = ChatMessage::query()->where('body', 'child reply')->sole();

        $this->assertSame($parent->id, $child->reply_to_message_id);
    }

    /**
     * @return array{0: ChatSession, 1: User}
     */
    private function activeSession(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        return [$session, $userA];
    }
}
