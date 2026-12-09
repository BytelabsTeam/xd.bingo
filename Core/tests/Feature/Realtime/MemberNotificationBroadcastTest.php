<?php

namespace Tests\Feature\Realtime;

use App\Enums\MemberEventType;
use App\Events\Realtime\MemberNotificationBroadcast;
use App\Models\User;
use App\Services\Integration\IntegrationEventDispatcher;
use Illuminate\Support\Facades\Event;

class MemberNotificationBroadcastTest extends RealtimeBroadcastTestCase
{
    public function test_dispatch_to_all_platforms_broadcasts_member_notification(): void
    {
        Event::fake([MemberNotificationBroadcast::class]);

        $user = User::factory()->create();
        

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::MatchFound,
            $user,
            ['session_id' => 42, 'partner_user_id' => 7],
        );

        Event::assertDispatched(MemberNotificationBroadcast::class, function (MemberNotificationBroadcast $event) use ($user): bool {
            return $event->userId === $user->id
                && $event->notification->event_type === MemberEventType::MatchFound;
        });
    }
}
