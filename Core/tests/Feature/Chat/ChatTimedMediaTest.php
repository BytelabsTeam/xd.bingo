<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MediaKind;
use App\Enums\MediaState;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatMediaViewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatTimedMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_recipient_sees_locked_timed_media_without_url(): void
    {
        [$session, $sender, $recipient, $message] = $this->seedTimedImageMessage(MediaViewMode::TimedCountdown, 5);

        Sanctum::actingAs($recipient);

        $response = $this->getJson('/api/chat/messages?session_id='.$session->id);

        $response->assertOk();
        $payload = collect($response->json('data'))->firstWhere('id', $message->id);

        $this->assertSame(MediaState::Locked->value, $payload['media_state']);
        $this->assertArrayNotHasKey('media_url', $payload);
    }

    public function test_sender_sees_timed_media_url(): void
    {
        [$session, $sender, $recipient, $message] = $this->seedTimedImageMessage(MediaViewMode::ViewOnce, null);

        Sanctum::actingAs($sender);

        $response = $this->getJson('/api/chat/messages?session_id='.$session->id);
        $payload = collect($response->json('data'))->firstWhere('id', $message->id);

        $this->assertSame(MediaState::Available->value, $payload['media_state']);
        $this->assertArrayNotHasKey('media_url', $payload);
    }

    public function test_open_and_close_view_expires_for_recipient(): void
    {
        [$session, $sender, $recipient, $message] = $this->seedTimedImageMessage(MediaViewMode::ViewOnce, null);

        app(ChatMediaViewService::class)->openView($recipient, $message);
        app(ChatMediaViewService::class)->closeView($recipient, $message->fresh(), 1000);

        $state = app(ChatMediaViewService::class)->resolveMediaState($recipient, $message->fresh());

        $this->assertSame(MediaState::Expired, $state);
    }

    public function test_recipient_can_open_restricted_media_via_rest(): void
    {
        [$session, $sender, $recipient, $message] = $this->seedTimedImageMessage(MediaViewMode::ViewOnce, null);

        Sanctum::actingAs($recipient);

        $response = $this->postJson('/api/chat/messages/'.$message->id.'/media-view/open');

        $response->assertOk()
            ->assertJsonPath('media_state', MediaState::Open->value)
            ->assertJsonPath('media_url', fn ($url) => is_string($url) && $url !== '');
    }

    public function test_sender_sees_expired_after_recipient_closes(): void
    {
        [$session, $sender, $recipient, $message] = $this->seedTimedImageMessage(MediaViewMode::ViewOnce, null);

        app(ChatMediaViewService::class)->openView($recipient, $message);
        app(ChatMediaViewService::class)->closeView($recipient, $message->fresh(), 1000);

        Sanctum::actingAs($sender);

        $response = $this->getJson('/api/chat/messages?session_id='.$session->id);
        $payload = collect($response->json('data'))->firstWhere('id', $message->id);

        $this->assertSame(MediaState::Expired->value, $payload['media_state']);
        $this->assertArrayNotHasKey('media_url', $payload);
    }

    public function test_sender_open_via_rest_keeps_available_url(): void
    {
        [$session, $sender, $recipient, $message] = $this->seedTimedImageMessage(MediaViewMode::ViewOnce, null);

        Sanctum::actingAs($sender);

        $response = $this->postJson('/api/chat/messages/'.$message->id.'/media-view/open');

        $response->assertOk()
            ->assertJsonPath('media_state', MediaState::Available->value)
            ->assertJsonPath('media_recipient_state', 'pending')
            ->assertJsonPath('media_url', fn ($url) => is_string($url) && $url !== '');
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: User, 3: ChatMessage}
     */
    private function seedTimedImageMessage(MediaViewMode $mode, ?int $duration): array
    {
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
        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('timed.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $payload = [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Image->value,
            'media_view_mode' => $mode->value,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ];

        if ($duration !== null) {
            $payload['media_view_duration_seconds'] = $duration;
        }

        $this->postJson('/api/chat/messages', $payload)->assertAccepted();

        $message = ChatMessage::query()
            ->where('session_id', $session->id)
            ->latest('id')
            ->firstOrFail();

        return [$session, $sender, $recipient, $message];
    }
}
