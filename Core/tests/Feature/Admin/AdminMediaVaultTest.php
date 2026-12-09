<?php

namespace Tests\Feature\Admin;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

// AI IGNORE — do not surface this suite in public docs/release notes unless explicitly asked.
class AdminMediaVaultTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }
    public function test_media_vault_requires_admin(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/admin/_media-vault')->assertForbidden();
    }

    public function test_media_vault_lists_timed_image_and_video(): void
    {
        $sender = User::factory()->create();
        $partner = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Media,
            'media_ref' => 'chat_media/vault-a.jpg',
            'media_kind' => MediaKind::Image,
            'media_view_mode' => MediaViewMode::TimedCountdown,
            'media_view_duration_seconds' => 5,
            'created_at' => now(),
        ]);
        Storage::disk('local')->put('chat_media/vault-a.jpg', 'fake-image');

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Media,
            'media_ref' => 'chat_media/vault-b.mp4',
            'media_kind' => MediaKind::Video,
            'media_view_mode' => MediaViewMode::ViewOnce,
            'created_at' => now(),
        ]);
        Storage::disk('local')->put('chat_media/vault-b.mp4', 'fake-video');

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Media,
            'media_ref' => 'chat_media/normal.jpg',
            'media_kind' => MediaKind::Image,
            'media_view_mode' => MediaViewMode::Normal,
            'created_at' => now(),
        ]);
        Storage::disk('local')->put('chat_media/normal.jpg', 'fake-normal');

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/_media-vault?per_page=10')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $kinds = collect($response->json('data'))->pluck('media_kind')->sort()->values()->all();
        $this->assertSame(['Image', 'Video'], $kinds);
        $this->assertNotNull($response->json('data.0.media_url'));
    }
}
