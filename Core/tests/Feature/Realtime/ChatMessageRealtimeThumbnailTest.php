<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessageBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatMediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

class ChatMessageRealtimeThumbnailTest extends RealtimeBroadcastTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_realtime_payload_includes_thumbnail_url_for_normal_image(): void
    {
        if (! ChatMediaService::gdAvailable()) {
            $this->markTestSkipped('GD extension required for thumbnail generation.');
        }

        [$session, $recipient, $message] = $this->seedImageMessage(useValidJpeg: true);

        $payload = (new ChatMessageBroadcast($message, $session, $recipient, null))->broadcastWith();

        $this->assertIsString($payload['media_url'] ?? null);
        $this->assertStringContainsString('signature=', (string) $payload['media_url']);

        $thumbUrl = $payload['thumbnail_url'] ?? null;
        $this->assertIsString($thumbUrl);
        $this->assertStringContainsString('signature=', $thumbUrl);
    }

    public function test_realtime_payload_omits_thumbnail_url_for_locked_restricted_image(): void
    {
        [$session, $recipient, $message] = $this->seedRestrictedImageMessage();

        $payload = (new ChatMessageBroadcast($message, $session, $recipient, null))->broadcastWith();

        $this->assertSame('locked', $payload['media_state'] ?? null);
        $this->assertNull($payload['media_url']);
        $this->assertNull($payload['thumbnail_url']);
    }

    public function test_realtime_payload_omits_thumbnail_url_for_video(): void
    {
        [$session, $recipient, $message] = $this->seedVideoMessage();

        $payload = (new ChatMessageBroadcast($message, $session, $recipient, null))->broadcastWith();

        $this->assertSame(MediaKind::Video->value, $payload['media_kind'] ?? null);
        $this->assertIsString($payload['media_url'] ?? null);
        $this->assertNull($payload['thumbnail_url']);
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: ChatMessage}
     */
    private function seedImageMessage(bool $useValidJpeg = false): array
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

        $file = $useValidJpeg
            ? $this->makeValidJpegUpload()
            : UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg');

        $upload = $this->post('/api/chat/media', [
            'file' => $file,
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $mediaRef = (string) $upload->json('media_ref');

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Media,
            'media_ref' => $mediaRef,
            'media_kind' => MediaKind::Image,
            'created_at' => now(),
        ]);

        return [$session, $recipient, $message];
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: ChatMessage}
     */
    private function seedRestrictedImageMessage(): array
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

        $mediaRef = (string) $upload->json('media_ref');

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Media,
            'media_ref' => $mediaRef,
            'media_kind' => MediaKind::Image,
            'media_view_mode' => MediaViewMode::ViewOnce,
            'created_at' => now(),
        ]);

        return [$session, $recipient, $message];
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: ChatMessage}
     */
    private function seedVideoMessage(): array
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
            'file' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4'),
            'media_kind' => MediaKind::Video->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $mediaRef = (string) $upload->json('media_ref');

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Media,
            'media_ref' => $mediaRef,
            'media_kind' => MediaKind::Video,
            'created_at' => now(),
        ]);

        return [$session, $recipient, $message];
    }

    private function makeValidJpegUpload(): UploadedFile
    {
        $image = imagecreatetruecolor(640, 480);
        $path = tempnam(sys_get_temp_dir(), 'chat_realtime_thumb_test_');
        imagejpeg($image, $path, 90);
        imagedestroy($image);

        return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
    }
}
