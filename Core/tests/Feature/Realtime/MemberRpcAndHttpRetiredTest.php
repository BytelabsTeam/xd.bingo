<?php

namespace Tests\Feature\Realtime;

use App\Enums\Platform;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserReport;
use App\Services\Realtime\RealtimeClientEventHandler;
use App\Services\Realtime\RealtimeConnectionRegistry;
use App\Services\Realtime\ReverbClientEventScope;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\Connection as ReverbConnection;
use Laravel\Reverb\Contracts\WebSocketConnection;
use Laravel\Sanctum\Sanctum;
use Ratchet\RFC6455\Messaging\Frame;
use Tests\Concerns\MemberPlatformTestHelpers;

class MemberRpcAndHttpRetiredTest extends RealtimeBroadcastTestCase
{
    use MemberPlatformTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        config(['broadcasting.default' => 'log']);
    }

    public function test_client_member_rpc_spend_quote_succeeds(): void
    {
        $user = User::factory()->create();
        
        app(RealtimeConnectionRegistry::class)->bind('sock.rpc', $user->id);

        $connection = $this->fakeConnection('sock.rpc');
        $requestId = 'req-rpc-quote';
        $raw = json_encode([
            'event' => 'client-member-rpc',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => $requestId,
                'method' => 'GET',
                'path' => 'likes/meta',
                'params' => ['reason' => 'LikeSend'],
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberRpcSucceeded', $frame['event']);
        $this->assertSame($requestId, $frame['data']['request_id'] ?? null);
        $this->assertSame(200, $frame['data']['status'] ?? null);
        $this->assertIsArray($frame['data']['body'] ?? null);
        $this->assertArrayHasKey('send_remaining', $frame['data']['body']);
    }

    public function test_client_bootstrap_subscription_slice(): void
    {
        $user = User::factory()->create();
        
        app(RealtimeConnectionRegistry::class)->bind('sock.boot', $user->id);

        $connection = $this->fakeConnection('sock.boot');
        $requestId = 'req-boot-subscription';
        $raw = json_encode([
            'event' => 'client-bootstrap-subscription',
            'channel' => 'private-user.'.$user->id,
            'data' => ['request_id' => $requestId],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberBootstrapSliceFetched', $frame['event']);
        $this->assertSame('subscription', $frame['data']['slice'] ?? null);
        $this->assertSame('free', $frame['data']['data']['plan']['code'] ?? null);
    }

    public function test_replayed_member_rpc_frame_does_not_invoke_the_action_twice(): void
    {
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        app(RealtimeConnectionRegistry::class)->bind('sock.replay', $reporter->id);

        $connection = $this->fakeConnection('sock.replay');
        $requestId = 'req-rpc-report-replay';
        $raw = json_encode([
            'event' => 'client-member-rpc',
            'channel' => 'private-user.'.$reporter->id,
            'data' => [
                'request_id' => $requestId,
                'method' => 'POST',
                'path' => 'discovery/report',
                'params' => ['reported_user_id' => $target->id, 'reason' => 'spam'],
            ],
        ], JSON_THROW_ON_ERROR);

        $dispatch = function () use ($raw, $connection): void {
            ReverbClientEventScope::run(function () use ($raw, $connection): void {
                app(RealtimeClientEventHandler::class)->handle($connection, $raw);
            });
        };

        $dispatch();
        $dispatch();

        $this->assertSame(1, UserReport::query()->where('reporter_id', $reporter->id)->count());

        // The replay still gets an answer — the stored response frame is re-sent.
        $this->assertCount(2, $connection->sent);
        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberRpcSucceeded', $frame['event']);
        $this->assertSame($requestId, $frame['data']['request_id'] ?? null);
        $this->assertSame(201, $frame['data']['status'] ?? null);
    }

    public function test_retired_member_http_returns_410_when_enabled(): void
    {
        config(['nahsenas.member_http_retired' => true]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/plans/me')
            ->assertStatus(410)
            ->assertJsonPath('code', ApiErrorCode::HttpMemberRetired->value);
    }

    public function test_allowlisted_realtime_config_stays_http(): void
    {
        config(['nahsenas.member_http_retired' => true]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/realtime/config')
            ->assertOk()
            ->assertJsonPath('user_channel', 'user.'.$user->id);
    }

    public function test_allowlisted_chat_send_stays_http_when_retired(): void
    {
        config(['nahsenas.member_http_retired' => true]);
        config(['broadcasting.default' => 'log']);

        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($sender);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'allowlisted send',
            'client_message_id' => (string) Str::uuid(),
        ])->assertAccepted();

        $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertStatus(410)
            ->assertJsonPath('code', ApiErrorCode::HttpMemberRetired->value);

        $this->getJson('/api/plans/me')
            ->assertStatus(410)
            ->assertJsonPath('code', ApiErrorCode::HttpMemberRetired->value);
    }

    public function test_rpc_rejects_http_only_chat_send(): void
    {
        $user = User::factory()->create();
        app(RealtimeConnectionRegistry::class)->bind('sock.deny.send', $user->id);

        $connection = $this->fakeConnection('sock.deny.send');
        $raw = json_encode([
            'event' => 'client-member-rpc',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => 'req-deny-send',
                'method' => 'POST',
                'path' => 'chat/messages',
                'params' => [
                    'session_id' => 1,
                    'content_type' => 'Text',
                    'body' => 'no',
                    'client_message_id' => 'rpc-deny-1',
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberRpcFailed', $frame['event']);
        $this->assertSame('rpc.http_only', $frame['data']['error_code'] ?? null);
    }

    public function test_rpc_rejects_http_only_path(): void
    {
        $user = User::factory()->create();
        app(RealtimeConnectionRegistry::class)->bind('sock.deny', $user->id);

        $connection = $this->fakeConnection('sock.deny');
        $raw = json_encode([
            'event' => 'client-member-rpc',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => 'req-deny',
                'method' => 'POST',
                'path' => 'chat/media/urls',
                'params' => [],
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberRpcFailed', $frame['event']);
        $this->assertSame('rpc.http_only', $frame['data']['error_code'] ?? null);
    }

    public function test_client_member_rpc_with_platform_updates_active_platform(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Web]);
        $this->linkPlatform($user, Platform::Telegram, 'tg-rpc-1');
        
        app(RealtimeConnectionRegistry::class)->bind('sock.rpc.platform', $user->id);

        $connection = $this->fakeConnection('sock.rpc.platform');
        $raw = json_encode([
            'event' => 'client-member-rpc',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => 'req-rpc-platform',
                'method' => 'GET',
                'path' => 'likes/meta',
                'params' => ['reason' => 'LikeSend'],
                'platform' => 'telegram',
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberRpcSucceeded', $frame['event']);
        $this->assertSame(Platform::Telegram, $user->fresh()->active_platform);
    }

    public function test_client_member_rpc_without_platform_defaults_active_platform_to_web(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Telegram]);
        $this->linkPlatform($user, Platform::Telegram, 'tg-rpc-omit');
        
        app(RealtimeConnectionRegistry::class)->bind('sock.rpc.omit', $user->id);

        $connection = $this->fakeConnection('sock.rpc.omit');
        $raw = json_encode([
            'event' => 'client-member-rpc',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => 'req-rpc-omit',
                'method' => 'GET',
                'path' => 'likes/meta',
                'params' => ['reason' => 'LikeSend'],
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberRpcSucceeded', $frame['event']);
        $this->assertSame(Platform::Web, $user->fresh()->active_platform);
    }

    public function test_client_member_rpc_invalid_platform_fails(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Web]);
        
        app(RealtimeConnectionRegistry::class)->bind('sock.rpc.bad', $user->id);

        $connection = $this->fakeConnection('sock.rpc.bad');
        $raw = json_encode([
            'event' => 'client-member-rpc',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => 'req-rpc-bad',
                'method' => 'GET',
                'path' => 'likes/meta',
                'params' => ['reason' => 'LikeSend'],
                'platform' => 'whatsapp',
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberRpcFailed', $frame['event']);
        $this->assertSame(ApiErrorCode::AccountInvalidPlatform->value, $frame['data']['error_code'] ?? null);
        $this->assertSame(Platform::Web, $user->fresh()->active_platform);
    }

    public function test_client_member_rpc_unlinked_platform_fails(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Web]);
        
        app(RealtimeConnectionRegistry::class)->bind('sock.rpc.unlink', $user->id);

        $connection = $this->fakeConnection('sock.rpc.unlink');
        $raw = json_encode([
            'event' => 'client-member-rpc',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => 'req-rpc-unlink',
                'method' => 'GET',
                'path' => 'likes/meta',
                'params' => ['reason' => 'LikeSend'],
                'platform' => 'bale',
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('MemberRpcFailed', $frame['event']);
        $this->assertSame(ApiErrorCode::AccountPlatformNotLinked->value, $frame['data']['error_code'] ?? null);
        $this->assertSame(Platform::Web, $user->fresh()->active_platform);
    }

    /**
     * @return array{event: string, channel: string, data: array<string, mixed>}
     */
    private function lastSentFrame(object $connection): array
    {
        $this->assertNotEmpty($connection->sent);
        $raw = $connection->sent[array_key_last($connection->sent)];
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $data = json_decode($decoded['data'], true, 512, JSON_THROW_ON_ERROR);

        return [
            'event' => $decoded['event'],
            'channel' => $decoded['channel'],
            'data' => $data,
        ];
    }

    /**
     * @return object&ReverbConnection&object{sent: list<string>}
     */
    private function fakeConnection(string $socketId): ReverbConnection
    {
        return new class($socketId) extends ReverbConnection
        {
            /** @var list<string> */
            public array $sent = [];

            public function __construct(private readonly string $socketId)
            {
                parent::__construct(new class implements WebSocketConnection
                {
                    public function id(): int|string
                    {
                        return 1;
                    }

                    public function send(mixed $message): void {}

                    public function close(mixed $message = null): void {}
                }, new Application(
                    id: 'app',
                    key: 'key',
                    secret: 'secret',
                    pingInterval: 60,
                    activityTimeout: 30,
                    allowedOrigins: ['*'],
                    maxMessageSize: 10_000,
                    acceptClientEventsFrom: 'members',
                ), null);
            }

            public function identifier(): string
            {
                return $this->socketId;
            }

            public function id(): string
            {
                return $this->socketId;
            }

            public function send(string $message): void
            {
                $this->sent[] = $message;
            }

            public function control(string $type = Frame::OP_PING): void {}

            public function terminate(): void {}
        };
    }
}
