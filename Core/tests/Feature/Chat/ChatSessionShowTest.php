<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\ProfileVisibility;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatSessionShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_active_session(): void
    {
        $userA = User::factory()->create(['display_name' => 'A']);
        $userB = User::factory()->create([
            'display_name' => 'B',
            'gender' => Gender::Male,
            'avatar_path' => 'avatars/b.jpg',
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->getJson("/api/chat/sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('id', $session->id)
            ->assertJsonPath('status', ChatSessionStatus::Active->value)
            ->assertJsonPath('partner.visibility', ProfileVisibility::Anonymous->value)
            ->assertJsonPath('partner.gender', Gender::Male->value)
            ->assertJsonPath('partner.avatar_url', null);
    }

    public function test_show_revealed_session_includes_avatar_url_and_gender(): void
    {
        $userA = User::factory()->create(['display_name' => 'A']);
        $userB = User::factory()->create([
            'display_name' => 'B',
            'gender' => Gender::Female,
            'avatar_path' => 'avatars/b.jpg',
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'initiator_id' => $userB->id,
            'recipient_id' => $userA->id,
            'request_status' => \App\Enums\ChatRequestStatus::Accepted,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->getJson("/api/chat/sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('partner.visibility', ProfileVisibility::Revealed->value)
            ->assertJsonPath('partner.gender', Gender::Female->value)
            ->assertJsonPath('partner.avatar_url', asset('storage/avatars/b.jpg'));
    }

    public function test_show_ended_session(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'ended_at' => now(),
        ]);

        Sanctum::actingAs($userB);

        $this->getJson("/api/chat/sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('status', ChatSessionStatus::Ended->value);
    }

    public function test_show_denied_for_non_participant(): void
    {
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => User::factory()->create()->id,
            'member_two_id' => User::factory()->create()->id,
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/chat/sessions/{$session->id}")
            ->assertStatus(422);
    }
}
