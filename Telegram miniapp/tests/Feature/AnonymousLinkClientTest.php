<?php

namespace Tests\Feature;

use App\Contracts\Core\AnonymousLinkClientInterface;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CoreApiException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AnonymousLinkClientTest extends TestCase
{
    #[Test]
    public function resolve_sends_public_get_with_slug_query(): void
    {
        Http::fake([
            'https://core.test/api/anonymous-link/resolve*' => Http::response(['owner_id' => 5], 200),
        ]);

        $result = app(AnonymousLinkClientInterface::class)->anonymousLinkResolve('abc123');

        $this->assertSame(5, $result['owner_id']);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && str_starts_with($request->url(), 'https://core.test/api/anonymous-link/resolve')
                && ($request->data()['slug'] ?? null) === 'abc123'
                && $request->hasHeader('Authorization', 'Bearer test-telegram-secret')
                && ! $request->hasHeader('X-Acting-External-User-Id');
        });
    }

    #[Test]
    public function send_posts_public_payload_without_acting_header_by_default(): void
    {
        Http::fake([
            'https://core.test/api/anonymous-link/send' => Http::response(['message_id' => 101], 201),
        ]);

        $result = app(AnonymousLinkClientInterface::class)->anonymousLinkSend([
            'slug' => 'abc123',
            'content_type' => 'Text',
            'body' => 'hello',
        ]);

        $this->assertSame(101, $result['message_id']);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://core.test/api/anonymous-link/send'
                && $request['slug'] === 'abc123'
                && $request['content_type'] === 'Text'
                && $request['body'] === 'hello'
                && ! $request->hasHeader('X-Acting-External-User-Id');
        });
    }

    #[Test]
    public function send_includes_acting_header_when_external_user_id_provided(): void
    {
        Http::fake([
            'https://core.test/api/anonymous-link/send' => Http::response(['message_id' => 102], 201),
        ]);

        app(AnonymousLinkClientInterface::class)->anonymousLinkSend([
            'slug' => 'abc123',
            'content_type' => 'Text',
            'body' => 'member send',
        ], '999');

        Http::assertSent(fn ($request) => $request->hasHeader('X-Acting-External-User-Id', '999'));
    }

    #[Test]
    public function my_link_inbox_and_outbox_use_member_get(): void
    {
        Http::fake([
            'https://core.test/api/anonymous-link/my-link' => Http::response(['slug' => 'mine'], 200),
            'https://core.test/api/anonymous-link/inbox' => Http::response(['data' => []], 200),
            'https://core.test/api/anonymous-link/outbox' => Http::response(['data' => []], 200),
        ]);

        $client = app(AnonymousLinkClientInterface::class);

        $this->assertSame('mine', $client->anonymousLinkMyLink('888')['slug']);
        $this->assertSame([], $client->anonymousLinkInbox('888')['data']);
        $this->assertSame([], $client->anonymousLinkOutbox('888')['data']);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/anonymous-link/my-link')
            && $request->hasHeader('X-Acting-External-User-Id', '888'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/anonymous-link/inbox')
            && $request->hasHeader('X-Acting-External-User-Id', '888'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/anonymous-link/outbox')
            && $request->hasHeader('X-Acting-External-User-Id', '888'));
    }

    #[Test]
    public function thread_view_like_and_reply_use_member_routes(): void
    {
        Http::fake([
            'https://core.test/api/anonymous-link/threads/20' => Http::response(['id' => 20], 200),
            'https://core.test/api/anonymous-link/messages/101/view' => Http::response(['viewed' => true], 200),
            'https://core.test/api/anonymous-link/messages/101/like' => Http::response(['liked' => true], 200),
            'https://core.test/api/anonymous-link/threads/20/reply' => Http::response(['message_id' => 102], 201),
        ]);

        $client = app(AnonymousLinkClientInterface::class);

        $this->assertSame(20, $client->anonymousLinkThread('777', 20)['id']);
        $this->assertTrue($client->anonymousLinkViewMessage('777', 101)['viewed']);
        $this->assertTrue($client->anonymousLinkLike('777', 101)['liked']);
        $this->assertSame(102, $client->anonymousLinkReply('777', 20, [
            'content_type' => 'Text',
            'body' => 'reply',
        ])['message_id']);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/anonymous-link/threads/20/reply')
            && $request['body'] === 'reply');
    }

    #[Test]
    public function blocks_endpoints_use_member_routes(): void
    {
        Http::fake([
            'https://core.test/api/anonymous-link/blocks' => Http::sequence()
                ->push(['data' => []], 200)
                ->push(['blocked' => true], 200),
            'https://core.test/api/anonymous-link/blocks/anon%3Asender-1' => Http::response([], 204),
        ]);

        $client = app(AnonymousLinkClientInterface::class);

        $this->assertSame([], $client->anonymousLinkBlocks('666')['data']);
        $this->assertTrue($client->anonymousLinkBlock('666', 'anon:sender-1')['blocked']);
        $client->anonymousLinkUnblock('666', 'anon:sender-1');

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://core.test/api/anonymous-link/blocks'
            && $request['sender_key'] === 'anon:sender-1');
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && $request->url() === 'https://core.test/api/anonymous-link/blocks/anon%3Asender-1');
    }

    #[Test]
    public function resolve_failure_throws_core_api_exception(): void
    {
        Http::fake([
            'https://core.test/api/anonymous-link/resolve*' => Http::response(['message' => 'Not found'], 404),
        ]);

        $this->expectException(CoreApiException::class);

        app(AnonymousLinkClientInterface::class)->anonymousLinkResolve('missing');
    }

    #[Test]
    public function send_blocked_sender_throws_business_rule_exception(): void
    {
        Http::fake([
            'https://core.test/api/anonymous-link/send' => Http::response(['message' => 'Sender is blocked'], 422),
        ]);

        $this->expectException(BusinessRuleException::class);

        app(AnonymousLinkClientInterface::class)->anonymousLinkSend([
            'slug' => 'abc123',
            'content_type' => 'Text',
            'body' => 'hello',
        ]);
    }
}
