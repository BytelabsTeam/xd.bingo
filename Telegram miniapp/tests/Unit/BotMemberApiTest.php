<?php

namespace Tests\Unit;

use App\Contracts\Core\MemberRpcClientInterface;
use App\Services\BotProduct\BotMemberApi;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BotMemberApiTest extends TestCase
{
    #[Test]
    public function it_delegates_discovery_list_to_member_rpc(): void
    {
        $rpc = $this->mock(MemberRpcClientInterface::class);
        $rpc->shouldReceive('call')
            ->once()
            ->with('103063134', 'GET', 'discovery/list', ['page' => 2])
            ->andReturn(['items' => [], 'has_more' => false]);

        $api = new BotMemberApi($rpc);
        $result = $api->discoveryList('103063134', 2);

        $this->assertFalse($result['has_more']);
    }

    #[Test]
    public function it_sends_direct_message_via_member_rpc(): void
    {
        $rpc = $this->mock(MemberRpcClientInterface::class);
        $rpc->shouldReceive('call')
            ->once()
            ->withArgs(function (string $userId, string $method, string $path, array $params): bool {
                return $userId === '103063134'
                    && $method === 'POST'
                    && $path === 'direct-chat/messages'
                    && ($params['target_user_id'] ?? null) === 42
                    && ($params['content_type'] ?? null) === 'Text'
                    && ($params['body'] ?? null) === 'سلام'
                    && is_string($params['client_message_id'] ?? null)
                    && $params['client_message_id'] !== '';
            })
            ->andReturn(['session_id' => 9, 'status' => 'accepted']);

        $api = new BotMemberApi($rpc);
        $result = $api->sendDirectMessage('103063134', 42, 'سلام');

        $this->assertSame(9, $result['session_id']);
    }

    #[Test]
    public function ask_direct_message_omits_coin_cost(): void
    {
        $text = \App\Services\BotProduct\BotProductMessages::askDirectMessage('سارا');

        $this->assertStringNotContainsString('بدون نیاز به تأیید', $text);
        $this->assertStringContainsString('قبول', $text);
        $this->assertStringContainsString('سارا', $text);
        $this->assertStringNotContainsString('سکه', $text);
    }

    #[Test]
    public function direct_message_sent_mentions_awaiting_acceptance_by_default(): void
    {
        $pending = \App\Services\BotProduct\BotProductMessages::directMessageSent();
        $this->assertStringContainsString('منتظر تأیید', $pending);

        $free = \App\Services\BotProduct\BotProductMessages::directMessageSent(false);
        $this->assertStringContainsString('نوتیف', $free);
        $this->assertStringNotContainsString('منتظر تأیید', $free);
    }
}
