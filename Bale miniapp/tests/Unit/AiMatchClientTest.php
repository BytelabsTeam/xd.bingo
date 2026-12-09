<?php

namespace Tests\Unit;

use App\Contracts\Core\CoreHttpClientInterface;
use App\Services\Core\AiMatch\AiMatchClient;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AiMatchClientTest extends TestCase
{
    private CoreHttpClientInterface $http;

    private AiMatchClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = $this->createMock(CoreHttpClientInterface::class);
        $this->client = new AiMatchClient($this->http);
    }

    #[Test]
    public function ai_match_meta_calls_correct_endpoint(): void
    {
        $this->http->expects($this->once())
            ->method('memberRequest')
            ->with('GET', '/api/ai-match/meta', 'user-1')
            ->willReturn(['period_id' => '2026-06-27', 'list_size' => 5, 'unlock_profile_coins' => 10]);

        $result = $this->client->aiMatchMeta('user-1');

        $this->assertSame('2026-06-27', $result['period_id']);
        $this->assertSame(5, $result['list_size']);
    }

    #[Test]
    public function ai_match_list_calls_correct_endpoint(): void
    {
        $this->http->expects($this->once())
            ->method('memberRequest')
            ->with('GET', '/api/ai-match/list', 'user-2')
            ->willReturn(['period_id' => '2026-06-27', 'items' => []]);

        $result = $this->client->aiMatchList('user-2');

        $this->assertArrayHasKey('items', $result);
    }

    #[Test]
    public function ai_match_profile_calls_correct_endpoint_with_user_id(): void
    {
        $this->http->expects($this->once())
            ->method('memberRequest')
            ->with('GET', '/api/ai-match/profile/42', 'user-3')
            ->willReturn(['id' => 42, 'display_name' => 'رضا']);

        $result = $this->client->aiMatchProfile('user-3', 42);

        $this->assertSame(42, $result['id']);
    }

    #[Test]
    public function ai_match_unlock_posts_candidate_user_id(): void
    {
        $this->http->expects($this->once())
            ->method('memberRequest')
            ->with('POST', '/api/ai-match/unlock', 'user-4', ['candidate_user_id' => 7])
            ->willReturn(['profile' => ['id' => 7], 'balance' => 90]);

        $result = $this->client->aiMatchUnlock('user-4', 7);

        $this->assertSame(90, $result['balance']);
        $this->assertSame(7, $result['profile']['id']);
    }
}
