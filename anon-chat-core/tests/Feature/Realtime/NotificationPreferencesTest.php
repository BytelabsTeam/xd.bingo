<?php

namespace Tests\Feature\Realtime;

use App\Enums\MemberEventType;
use App\Events\Realtime\MemberNotificationBroadcast;
use App\Models\User;
use App\Services\Notification\MemberNotificationService;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use Illuminate\Support\Facades\Event;

class NotificationPreferencesTest extends RealtimeBroadcastTestCase
{
    public function test_disabled_event_type_is_not_broadcast(): void
    {
        Event::fake([MemberNotificationBroadcast::class]);

        $user = User::factory()->create([
            'member_preferences' => [
                'delivery_mode' => 'ActivePlatformOnly',
                'events' => [
                    MemberEventType::MatchFound->value => false,
                    MemberEventType::ChatMessageReceived->value => true,
                ],
            ],
        ]);

        $notification = app(MemberNotificationService::class)->emit(
            MemberEventType::MatchFound,
            $user,
            ['session_id' => 1],
        );

        app(MemberRealtimeBroadcaster::class)->notification($notification, $user);

        Event::assertNotDispatched(MemberNotificationBroadcast::class);
    }

    public function test_disabled_preference_still_persists_notification_row(): void
    {
        Event::fake([MemberNotificationBroadcast::class]);

        $user = User::factory()->create([
            'member_preferences' => [
                'events' => [
                    MemberEventType::MatchFound->value => false,
                ],
            ],
        ]);

        $notification = app(MemberNotificationService::class)->emit(
            MemberEventType::MatchFound,
            $user,
            ['session_id' => 1],
        );

        app(MemberRealtimeBroadcaster::class)->notification($notification, $user);

        $this->assertDatabaseHas('member_notifications', [
            'id' => $notification->id,
            'user_id' => $user->id,
            'event_type' => MemberEventType::MatchFound->value,
        ]);
    }
}
