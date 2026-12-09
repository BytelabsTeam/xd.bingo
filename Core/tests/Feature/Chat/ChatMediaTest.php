<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MediaKind;
use App\Enums\MessageContentType;
use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Chat\ChatMediaService;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class ChatMediaTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'nahsenas.integrations.telegram.secret' => self::TELEGRAM_SECRET,
            'nahsenas.integrations.telegram.webhook_url' => self::TELEGRAM_WEBHOOK_URL,
        ]);
        Http::fake();
    }

    public function test_upload_media_returns_ref_and_signed_url(): void
    {
        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonStructure(['media_ref', 'media_kind', 'mime_type', 'size_bytes', 'media_url']);

        $this->assertSame(MediaKind::Image->value, $response->json('media_kind'));
        Storage::disk('local')->assertExists($response->json('media_ref'));
    }

    public function test_upload_image_includes_thumbnail_when_gd_available(): void
    {
        if (! ChatMediaService::gdAvailable()) {
            $this->markTestSkipped('GD extension required for thumbnail generation.');
        }

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => $this->makeValidJpegUpload(),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonStructure(['thumbnail_ref', 'thumbnail_url']);

        $thumbRef = (string) $response->json('thumbnail_ref');
        $this->assertNotSame('', $thumbRef);
        Storage::disk('local')->assertExists($thumbRef);
        $this->assertNotNull($response->json('thumbnail_url'));
    }

    public function test_upload_rejects_file_over_max_bytes(): void
    {
        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $max = (int) config('nahsenas.chat_media.max_bytes.image');
        $overKb = (int) ceil(($max + 1024) / 1024);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('huge.bin', $overKb, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'chat.media_too_large');
    }

    public function test_upload_image_compresses_when_gd_available(): void
    {
        if (! ChatMediaService::gdAvailable()) {
            $this->markTestSkipped('GD extension required for image compression.');
        }

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => $this->makeValidJpegUpload(3200, 2400),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $mediaRef = (string) $response->json('media_ref');
        Storage::disk('local')->assertExists($mediaRef);

        $stored = Storage::disk('local')->get($mediaRef);
        $image = @imagecreatefromstring($stored);
        $this->assertNotFalse($image);
        $this->assertLessThanOrEqual(2048, max(imagesx($image), imagesy($image)));
        imagedestroy($image);

        $mime = (string) $response->json('mime_type');
        $this->assertContains($mime, ['image/webp', 'image/jpeg']);
    }

    public function test_upload_voice_is_not_image_compressed(): void
    {
        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('clip.ogg', 200, 'audio/ogg'),
            'media_kind' => MediaKind::Voice->value,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('media_kind', MediaKind::Voice->value)
            ->assertJsonPath('mime_type', 'audio/ogg');

        $this->assertNull($response->json('thumbnail_ref'));
        Storage::disk('local')->assertExists($response->json('media_ref'));
    }

    public function test_send_media_message_and_receive_media_url_in_response(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create(['active_platform' => Platform::Web]);
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.png', 100, 'image/png'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $clientId = (string) \Illuminate\Support\Str::uuid();

        $send = $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Image->value,
            'body' => 'Look at this',
            'client_message_id' => $clientId,
        ]);

        $this->assertChatMessageAccepted($send, $clientId, $session->id);

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'body' => 'Look at this',
            'content_type' => MessageContentType::Media->value,
        ]);

        $mediaRef = $upload->json('media_ref');
        $urls = $this->postJson('/api/chat/media/urls', [
            'session_id' => $session->id,
            'media_refs' => [$mediaRef],
        ])->assertOk();

        $resolved = $urls->json('urls');
        $this->assertIsArray($resolved);
        $this->assertNotNull($resolved[$mediaRef]['media_url'] ?? null);
    }

    public function test_send_media_message_without_caption(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create(['active_platform' => Platform::Web]);
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.png', 100, 'image/png'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertChatMessageAccepted(
            $this->postJson('/api/chat/messages', [
                'session_id' => $session->id,
                'content_type' => MessageContentType::Media->value,
                'media_ref' => $upload->json('media_ref'),
                'media_kind' => MediaKind::Image->value,
                'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
            ]),
            sessionId: $session->id,
        );

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'body' => null,
            'content_type' => MessageContentType::Media->value,
        ]);
    }

    public function test_media_caption_appears_in_inbox_preview(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create(['active_platform' => Platform::Web]);
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Image->value,
            'body' => 'Sunset at the beach',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        Sanctum::actingAs($userB);

        $this->getJson('/api/chat/sessions')
            ->assertOk()
            ->assertJsonPath('data.0.session_id', $session->id)
            ->assertJsonPath('data.0.last_message_preview', 'Sunset at the beach');
    }

    public function test_signed_media_url_allows_download_without_auth(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $mediaRef = $upload->json('media_ref');
        $service = app(ChatMediaService::class);
        $signedUrl = $service->signedUrl($mediaRef);
        $this->assertNotNull($signedUrl);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Media,
            'media_ref' => $mediaRef,
            'media_kind' => MediaKind::Image,
            'created_at' => now(),
        ]);

        $this->get($signedUrl)->assertOk();
    }

    public function test_signed_url_expiry_disabled_allows_download_after_ttl(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => false,
        ]);

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $mediaRef = $upload->json('media_ref');
        $service = app(ChatMediaService::class);
        $signedUrl = $service->signedUrl($mediaRef);
        $this->assertStringContainsString('expires=0', (string) $signedUrl);

        Carbon::setTestNow(now()->addHours(2));

        $this->get($signedUrl)->assertOk();

        Carbon::setTestNow();
    }

    public function test_signed_url_expiry_enabled_rejects_after_ttl(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => true,
            ProductSettingKey::ChatMediaSignedUrlTtlHours->value => 1,
        ]);

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $mediaRef = $upload->json('media_ref');
        $signedUrl = app(ChatMediaService::class)->signedUrl($mediaRef);

        Carbon::setTestNow(now()->addHours(2));

        $this->get($signedUrl)->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_explicit_ttl_still_expires_when_global_expiry_disabled(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => false,
        ]);

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $mediaRef = $upload->json('media_ref');
        $signedUrl = app(ChatMediaService::class)->signedUrl($mediaRef, 60);

        Carbon::setTestNow(now()->addMinutes(2));

        $this->get($signedUrl)->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_signed_url_still_valid_within_custom_ttl(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => true,
            ProductSettingKey::ChatMediaSignedUrlTtlHours->value => 2,
        ]);

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $mediaRef = $this->uploadMediaRef($user);
        $signedUrl = app(ChatMediaService::class)->signedUrl($mediaRef);

        Carbon::setTestNow(now()->addHour());

        $this->get($signedUrl)->assertOk();

        Carbon::setTestNow();
    }

    public function test_custom_ttl_hours_expires_after_window(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => true,
            ProductSettingKey::ChatMediaSignedUrlTtlHours->value => 2,
        ]);

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $mediaRef = $this->uploadMediaRef($user);
        $signedUrl = app(ChatMediaService::class)->signedUrl($mediaRef);

        Carbon::setTestNow(now()->addHours(3));

        $this->get($signedUrl)->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_upload_media_url_uses_no_expiry_when_disabled(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => false,
        ]);

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(0, $this->expiresFromUrl((string) $response->json('media_url')));
    }

    public function test_upload_media_url_respects_custom_ttl_hours(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => true,
            ProductSettingKey::ChatMediaSignedUrlTtlHours->value => 3,
        ]);

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $expires = $this->expiresFromUrl((string) $response->json('media_url'));
        $expected = now()->addHours(3)->getTimestamp();

        $this->assertGreaterThan(0, $expires);
        $this->assertTrue(abs($expires - $expected) <= 2);
    }

    public function test_invalid_signature_rejected_when_expiry_disabled(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => false,
        ]);

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $mediaRef = $this->uploadMediaRef($user);
        $signedUrl = (string) app(ChatMediaService::class)->signedUrl($mediaRef);
        $tampered = preg_replace('/signature=[^&]+/', 'signature=invalid', $signedUrl);

        $this->get($tampered)->assertForbidden();
    }

    public function test_admin_setting_change_applies_to_upload_response(): void
    {
        $this->seed(ProductSettingsSeeder::class);

        $admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/settings', [
            'chat' => [
                'chat_media_signed_url_expiry_enabled' => false,
            ],
        ])->assertOk();

        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(0, $this->expiresFromUrl((string) $response->json('media_url')));
    }

    public function test_config_fallback_when_chat_settings_missing_from_db(): void
    {
        $settings = app(ProductSettingsService::class);

        $this->assertTrue((bool) $settings->get(ProductSettingKey::ChatMediaSignedUrlExpiryEnabled));
        $this->assertSame(1, $settings->getInt(ProductSettingKey::ChatMediaSignedUrlTtlHours));
    }

    public function test_webhook_includes_media_url_for_cross_platform_delivery(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $userA = User::factory()->create();
        $userB = User::factory()->create(['active_platform' => Platform::Telegram]);
        
        

        UserPlatform::query()->create([
            'user_id' => $userB->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-99',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $upload = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Image->value,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        Http::assertSent(function ($request): bool {
            if ($request->url() !== self::TELEGRAM_WEBHOOK_URL) {
                return false;
            }

            $data = $request->data()['data'] ?? [];

            return ($data['content_type'] ?? null) === MessageContentType::Media->value
                && ($data['media_kind'] ?? null) === MediaKind::Image->value
                && ! empty($data['media_url']);
        });
    }

    private function uploadMediaRef(User $user): string
    {
        Sanctum::actingAs($user);

        return (string) $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
            'media_kind' => MediaKind::Image->value,
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('media_ref');
    }

    private function expiresFromUrl(string $url): int
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return (int) ($query['expires'] ?? -1);
    }

    private function makeValidJpegUpload(int $width = 640, int $height = 480): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        $path = tempnam(sys_get_temp_dir(), 'chat_media_test_');
        imagejpeg($image, $path, 90);
        imagedestroy($image);

        return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
    }
}
