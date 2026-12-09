<?php

namespace Tests\Feature\AnonymousLink;

use App\Models\User;
use App\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnonymousLinkGuestAndMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_send_and_member_inbox(): void
    {
        $owner = User::factory()->create();
        app(ProfileService::class)->ensureAnonymousLinkSlug($owner);

        $send = $this->postJson('/api/anonymous-link/send', [
            'slug' => $owner->fresh()->anonymous_link_slug,
            'content_type' => 'Text',
            'body' => 'Hello anonymously',
        ])->assertCreated();

        $send->assertJsonStructure(['guest_sender_token', 'message', 'session']);

        Sanctum::actingAs($owner);

        $this->getJson('/api/anonymous-link/inbox')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
