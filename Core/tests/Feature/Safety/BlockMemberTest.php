<?php

namespace Tests\Feature\Safety;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BlockMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_block_and_list(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        Sanctum::actingAs($blocker);

        $this->postJson('/api/safety/blocks', [
            'blocked_user_id' => $blocked->id,
        ])->assertCreated();

        $response = $this->getJson('/api/safety/blocks')->assertOk();
        $this->assertSame($blocked->id, $response->json('data.0.user_id'));

        $this->deleteJson("/api/safety/blocks/{$blocked->id}")
            ->assertOk();

        $this->getJson('/api/safety/blocks')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
