<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatMediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatMediaUrlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_batch_urls_returns_signed_urls_for_session_images(): void
    {
        [$session, $viewer, $mediaRef] = $this->seedImageMessage();

        Sanctum::actingAs($viewer);

        $response = $this->postJson('/api/chat/media/urls', [
            'session_id' => $session->id,
            'media_refs' => [$mediaRef],
        ]);

        $response->assertOk();

        $urls = $response->json('urls');
        $this->assertIsArray($urls);
        $this->assertArrayHasKey($mediaRef, $urls);
        $this->assertIsString($urls[$mediaRef]['media_url'] ?? null);
        $this->assertStringContainsString('signature=', (string) $urls[$mediaRef]['media_url']);

        $thumbUrl = $urls[$mediaRef]['thumbnail_url'] ?? null;
        $this->assertTrue($thumbUrl === null || (is_string($thumbUrl) && str_contains($thumbUrl, 'signature=')));
    }

    public function test_batch_urls_rejects_outsider(): void
    {
        [$session, , $mediaRef] = $this->seedImageMessage();
        $outsider = User::factory()->create();
        

        Sanctum::actingAs($outsider);

        $this->postJson('/api/chat/media/urls', [
            'session_id' => $session->id,
            'media_refs' => [$mediaRef],
        ])->assertStatus(422);
    }

    public function test_batch_urls_omits_unknown_refs(): void
    {
        [$session, $viewer, $mediaRef] = $this->seedImageMessage();

        Sanctum::actingAs($viewer);

        $response = $this->postJson('/api/chat/media/urls', [
            'session_id' => $session->id,
            'media_refs' => [$mediaRef, 'chat_media/unknown.jpg'],
        ]);

        $response->assertOk();
        $this->assertArrayHasKey($mediaRef, $response->json('urls'));
        $this->assertArrayNotHasKey('chat_media/unknown.jpg', $response->json('urls'));
    }

    public function test_batch_urls_returns_null_for_locked_timed_media(): void
    {
        [$session, $recipient, $mediaRef] = $this->seedRestrictedImageMessage();

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'media_ref' => $mediaRef,
        ]);

        Sanctum::actingAs($recipient);

        $response = $this->postJson('/api/chat/media/urls', [
            'session_id' => $session->id,
            'media_refs' => [$mediaRef],
        ]);

        $response->assertOk();

        $urls = $response->json('urls');
        $this->assertIsArray($urls);
        $this->assertArrayHasKey($mediaRef, $urls);
        $this->assertNull($urls[$mediaRef]['media_url']);
        $this->assertNull($urls[$mediaRef]['thumbnail_url']);
    }

    public function test_batch_urls_includes_thumbnail_when_generated(): void
    {
        if (! ChatMediaService::gdAvailable()) {
            $this->markTestSkipped('GD extension required for thumbnail generation.');
        }

        [$session, $viewer, $mediaRef] = $this->seedImageMessage(useValidJpeg: true);

        Sanctum::actingAs($viewer);

        $response = $this->postJson('/api/chat/media/urls', [
            'session_id' => $session->id,
            'media_refs' => [$mediaRef],
        ]);

        $response->assertOk();

        $thumbUrl = $response->json('urls')[$mediaRef]['thumbnail_url'] ?? null;
        $this->assertIsString($thumbUrl);
        $this->assertStringContainsString('signature=', $thumbUrl);
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: string}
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

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $mediaRef,
            'media_kind' => MediaKind::Image->value,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        return [$session, $recipient, $mediaRef];
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: string}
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

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $mediaRef,
            'media_kind' => MediaKind::Image->value,
            'media_view_mode' => MediaViewMode::ViewOnce->value,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        return [$session, $recipient, $mediaRef];
    }

    private function makeValidJpegUpload(): UploadedFile
    {
        $image = imagecreatetruecolor(640, 480);
        $path = tempnam(sys_get_temp_dir(), 'chat_media_urls_test_');
        imagejpeg($image, $path, 90);
        imagedestroy($image);

        return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
    }
}
