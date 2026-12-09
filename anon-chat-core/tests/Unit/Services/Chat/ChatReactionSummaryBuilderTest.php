<?php

namespace Tests\Unit\Services\Chat;

use App\Enums\ChatReactionEmoji;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatReactionSummaryBuilder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatReactionSummaryBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_build_for_message_detail_after_pending_action_set_on_empty_message(): void
    {
        [$message, $actor] = $this->messageWithActor();

        $summary = app(ChatReactionSummaryBuilder::class)->buildForMessageDetailAfterPendingAction(
            $message->id,
            $actor->id,
            'set',
            ChatReactionEmoji::ThumbsUp,
        );

        $this->assertSame([
            ['emoji' => '👍', 'count' => 1, 'reacted' => false],
        ], $summary);
    }

    public function test_build_for_message_detail_after_pending_action_swaps_emoji(): void
    {
        [$message, $actor] = $this->messageWithActor();

        ChatMessageReaction::query()->create([
            'message_id' => $message->id,
            'user_id' => $actor->id,
            'emoji' => ChatReactionEmoji::ThumbsUp,
            'created_at' => now(),
        ]);

        $summary = app(ChatReactionSummaryBuilder::class)->buildForMessageDetailAfterPendingAction(
            $message->id,
            $actor->id,
            'set',
            ChatReactionEmoji::Heart,
        );

        $this->assertSame([
            ['emoji' => '❤️', 'count' => 1, 'reacted' => false],
        ], $summary);
    }

    public function test_build_for_message_detail_after_pending_action_remove_last_reaction(): void
    {
        [$message, $actor] = $this->messageWithActor();

        ChatMessageReaction::query()->create([
            'message_id' => $message->id,
            'user_id' => $actor->id,
            'emoji' => ChatReactionEmoji::Heart,
            'created_at' => now(),
        ]);

        $summary = app(ChatReactionSummaryBuilder::class)->buildForMessageDetailAfterPendingAction(
            $message->id,
            $actor->id,
            'remove',
        );

        $this->assertSame([], $summary);
    }

    /**
     * @return array{0: ChatMessage, 1: User}
     */
    private function messageWithActor(): array
    {
        $actor = User::factory()->create();
        $partner = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $actor->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $partner->id,
            'content_type' => MessageContentType::Text,
            'body' => 'react me',
            'created_at' => now(),
        ]);

        return [$message, $actor];
    }
}
