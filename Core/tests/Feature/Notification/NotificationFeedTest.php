<?php

namespace Tests\Feature\Notification;

use App\Enums\MemberEventType;
use App\Models\User;
use App\Services\Notification\MemberNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_and_mark_read(): void
    {
        $user = User::factory()->create();
        $notifications = app(MemberNotificationService::class);

        $row = $notifications->emit(MemberEventType::ChatEnded, $user, ['session_id' => 1]);

        Sanctum::actingAs($user);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson("/api/notifications/{$row->id}/read")
            ->assertOk()
            ->assertJsonPath('read_at', fn ($v) => $v !== null);
    }
}
