<?php

namespace Tests\Feature\Presence;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\OnlineStatusVisibility;
use App\Enums\ProfileVisibility;
use App\Events\Realtime\TypingUpdatedQueuedBroadcast;
use App\Events\Realtime\UserPresenceUpdatedBroadcast;
use App\Events\Realtime\UserPresenceUpdatedQueuedBroadcast;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Presence\UserPresenceRegistry;
use App\Services\Presence\UserPresenceService;
use App\Services\Realtime\RealtimeClientEventHandler;
use App\Services\Realtime\RealtimeConnectionRegistry;
use App\Services\Realtime\ReverbClientEventScope;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\Connection as ReverbConnection;
use Laravel\Reverb\Contracts\WebSocketConnection;
use Tests\Feature\Realtime\RealtimeBroadcastTestCase;

class PresenceTypingRealtimeTest extends RealtimeBroadcastTestCase
{
    use RefreshDatabase;

    public function test_presence_heartbeat_marks_user_online_and_refreshes_last_active(): void
    {
        Cache::flush();

        $user = User::factory()->create(['last_active_at' => now()->subDay()]);
        app(RealtimeConnectionRegistry::class)->bind('sock.1', $user->id);

        $raw = json_encode([
            'event' => 'client-presence-heartbeat',
            'channel' => 'private-user.'.$user->id,
            'data' => [],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.1'), $raw);
        });

        $this->assertTrue(app(UserPresenceRegistry::class)->isOnline($user->id));
        $this->assertTrue($user->fresh()->last_active_at?->isToday() ?? false);
    }

    public function test_typing_whisper_broadcasts_typing_updated(): void
    {
        Event::fake([TypingUpdatedQueuedBroadcast::class]);

        [$session, $sender] = $this->activeSession();
        app(RealtimeConnectionRegistry::class)->bind('sock.2', $sender->id);

        $raw = json_encode([
            'event' => 'client-typing',
            'channel' => 'private-session.'.$session->id,
            'data' => ['is_typing' => true],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.2'), $raw);
        });

        Event::assertDispatched(TypingUpdatedQueuedBroadcast::class, function (TypingUpdatedQueuedBroadcast $event) use ($session, $sender): bool {
            return $event->sessionId === $session->id
                && $event->userId === $sender->id
                && $event->isTyping === true;
        });
    }

    public function test_presence_heartbeat_in_reverb_scope_queues_partner_updates(): void
    {
        Event::fake([UserPresenceUpdatedQueuedBroadcast::class]);
        Cache::flush();

        [$session, $userA, $userB] = $this->activeSessionWithInbox();
        MemberChatInbox::query()->create([
            'user_id' => $userB->id,
            'session_id' => $session->id,
            'partner_user_id' => $userA->id,
            'partner_display_name' => $userA->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'is_active' => true,
        ]);

        app(UserPresenceRegistry::class)->markOnline($userA->id);
        app(RealtimeConnectionRegistry::class)->bind('sock.heartbeat', $userA->id);

        $raw = json_encode([
            'event' => 'client-presence-heartbeat',
            'channel' => 'private-user.'.$userA->id,
            'data' => [],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.heartbeat'), $raw);
        });

        Event::assertDispatched(UserPresenceUpdatedQueuedBroadcast::class, function (UserPresenceUpdatedQueuedBroadcast $event) use ($userA, $userB): bool {
            return $event->viewerUserId === $userB->id
                && $event->subjectUserId === $userA->id
                && ($event->presence['is_online'] ?? false) === true;
        });
    }

    public function test_presence_broadcast_targets_inbox_partners(): void
    {
        Event::fake([UserPresenceUpdatedBroadcast::class]);
        Cache::flush();

        [$session, $userA, $userB] = $this->activeSessionWithInbox();
        MemberChatInbox::query()->create([
            'user_id' => $userB->id,
            'session_id' => $session->id,
            'partner_user_id' => $userA->id,
            'partner_display_name' => $userA->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'is_active' => true,
        ]);

        app(UserPresenceService::class)->heartbeat($userA);

        Event::assertDispatched(UserPresenceUpdatedBroadcast::class, function (UserPresenceUpdatedBroadcast $event) use ($userA, $userB): bool {
            return $event->viewerUserId === $userB->id
                && $event->subjectUserId === $userA->id
                && ($event->presence['is_online'] ?? false) === true;
        });
    }

    public function test_chat_session_includes_redacted_partner_presence(): void
    {
        Cache::flush();

        [$session, $userA, $userB] = $this->activeSessionWithInbox();
        $userA->update([
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Nobody->value],
            'last_active_at' => now()->subDays(10),
        ]);

        $response = $this->actingAs($userB)->getJson('/api/chat/sessions/'.$session->id);

        $response->assertOk()
            ->assertJsonPath('partner.presence.visibility', OnlineStatusVisibility::Nobody->value)
            ->assertJsonPath('partner.presence.is_online', false)
            ->assertJsonPath('partner.presence.last_seen_at', null)
            ->assertJsonPath('partner.presence.last_seen_bucket', 'WeekAgo');
    }

    public function test_settings_round_trip_online_status_visibility(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/api/settings', [
                'preferences' => [
                    'online_status_visibility' => OnlineStatusVisibility::Nobody->value,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('preferences.online_status_visibility', OnlineStatusVisibility::Nobody->value);

        $this->actingAs($user)
            ->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('preferences.online_status_visibility', OnlineStatusVisibility::Nobody->value);
    }

    public function test_socket_disconnect_broadcasts_offline_presence(): void
    {
        Event::fake([UserPresenceUpdatedBroadcast::class]);
        Cache::flush();

        [$session, $userA, $userB] = $this->activeSessionWithInbox();
        MemberChatInbox::query()->create([
            'user_id' => $userB->id,
            'session_id' => $session->id,
            'partner_user_id' => $userA->id,
            'partner_display_name' => $userA->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'is_active' => true,
        ]);

        app(UserPresenceRegistry::class)->bindSocket($userA->id, 'sock.disconnect');
        app(UserPresenceRegistry::class)->markOnline($userA->id);

        app(UserPresenceService::class)->handleSocketDisconnected('sock.disconnect');

        $this->assertFalse(app(UserPresenceRegistry::class)->isOnline($userA->id));

        Event::assertDispatched(UserPresenceUpdatedBroadcast::class, function (UserPresenceUpdatedBroadcast $event) use ($userA, $userB): bool {
            return $event->viewerUserId === $userB->id
                && $event->subjectUserId === $userA->id
                && ($event->presence['is_online'] ?? true) === false;
        });
    }

    public function test_multi_tab_disconnect_keeps_user_online_until_last_socket(): void
    {
        Cache::flush();

        $user = User::factory()->create();
        $registry = app(UserPresenceRegistry::class);
        $registry->bindSocket($user->id, 'sock.a');
        $registry->bindSocket($user->id, 'sock.b');
        $registry->markOnline($user->id);

        app(UserPresenceService::class)->handleSocketDisconnected('sock.a');

        $this->assertTrue($registry->isOnline($user->id));

        app(UserPresenceService::class)->handleSocketDisconnected('sock.b');

        $this->assertFalse($registry->isOnline($user->id));
    }

    private function fakeConnection(string $id): ReverbConnection
    {
        return new class($id, new FakeWebSocketConnection) extends ReverbConnection
        {
            public function __construct(private readonly string $connectionId, private readonly WebSocketConnection $socket) {}

            public function id(): string
            {
                return $this->connectionId;
            }

            public function identifier(): string
            {
                return $this->connectionId;
            }

            public function app(): Application
            {
                return new Application(
                    id: 'app-id',
                    key: 'app-key',
                    secret: 'app-secret',
                    pingInterval: 30,
                    activityTimeout: 30,
                    allowedOrigins: ['*'],
                    maxMessageSize: 10_000,
                );
            }

            public function send(string $message): void {}

            public function control(string $type = 'ping'): void {}

            public function terminate(): void {}
        };
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: User}
     */
    private function activeSessionWithInbox(): array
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

        MemberChatInbox::query()->create([
            'user_id' => $userA->id,
            'session_id' => $session->id,
            'partner_user_id' => $userB->id,
            'partner_display_name' => $userB->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'is_active' => true,
        ]);

        return [$session, $userA, $userB];
    }

    /**
     * @return array{0: ChatSession, 1: User}
     */
    private function activeSession(): array
    {
        [$session, $userA] = $this->activeSessionWithInbox();

        return [$session, $userA];
    }
}

final class FakeWebSocketConnection implements WebSocketConnection
{
    public function id(): int|string
    {
        return 1;
    }

    public function send(mixed $message): void {}

    public function close(mixed $message = null): void {}
}
