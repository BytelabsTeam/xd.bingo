<?php

namespace Tests\Feature\Integration;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MediaKind;
use App\Enums\MessageContentType;
use App\Enums\Platform;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationCrossPlatformMediaTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_bale_sender_media_dispatches_webhook_to_telegram_recipient_only(): void
    {
        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
            self::BALE_WEBHOOK_URL => Http::response('', 200),
        ]);

        [$session, $senderExternalId] = $this->seedCrossPlatformSession(
            senderPlatform: Platform::Bale,
            recipientPlatform: Platform::Telegram,
            senderExternalId: 'bale-media-sender',
            recipientExternalId: 'tg-media-recipient',
        );

        $upload = $this->uploadMediaViaIntegration($senderExternalId, MediaKind::Image);
        $upload->assertCreated();

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Image->value,
            'body' => 'سلام از بله',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->baleHeaders($senderExternalId))->assertAccepted();

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            if ($request->url() !== self::TELEGRAM_WEBHOOK_URL) {
                return false;
            }

            $payload = $request->data();
            $data = $payload['data'] ?? [];

            return ($payload['external_user_id'] ?? null) === 'tg-media-recipient'
                && ($payload['event_type'] ?? null) === 'ChatMessageReceived'
                && ($data['content_type'] ?? null) === MessageContentType::Media->value
                && ($data['media_kind'] ?? null) === MediaKind::Image->value
                && ! empty($data['media_url'])
                && ($data['body'] ?? null) === 'سلام از بله';
        });
    }

    public function test_web_sender_media_dispatches_webhook_to_bale_recipient(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $sender = User::factory()->create();
        $recipient = User::factory()->create(['active_platform' => Platform::Bale]);
        
        

        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-web-recipient',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($sender);

        $upload = $this->uploadMediaViaWeb(MediaKind::Voice);
        $upload->assertCreated();

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Voice->value,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        Http::assertSent(function ($request): bool {
            if ($request->url() !== self::BALE_WEBHOOK_URL) {
                return false;
            }

            $data = $request->data()['data'] ?? [];

            return ($request->data()['external_user_id'] ?? null) === 'bale-web-recipient'
                && ($data['media_kind'] ?? null) === MediaKind::Voice->value
                && ! empty($data['media_url']);
        });
    }

    public function test_integration_sender_media_skips_webhook_for_web_recipient(): void
    {
        Http::fake();

        [$session, $senderExternalId] = $this->seedCrossPlatformSession(
            senderPlatform: Platform::Telegram,
            recipientPlatform: Platform::Web,
            senderExternalId: 'tg-to-web-sender',
            recipientExternalId: 'web-recipient',
            recipientActive: Platform::Web,
        );

        $upload = $this->uploadMediaViaIntegration($senderExternalId, MediaKind::Document);
        $upload->assertCreated();

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Document->value,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->telegramHeaders($senderExternalId))->assertAccepted();

        Http::assertNothingSent();

        $recipient = User::query()->where('active_platform', Platform::Web)->firstOrFail();
        Sanctum::actingAs($recipient);

        $list = $this->getJson('/api/chat/messages?session_id='.$session->id.'&page=1');
        $list->assertOk();

        $messages = $list->json('data') ?? $list->json();
        $this->assertNotEmpty($messages);
        $mediaMessage = collect($messages)->firstWhere('content_type', MessageContentType::Media->value);
        $this->assertNotNull($mediaMessage);
        $this->assertSame(MessageContentType::Media->value, $mediaMessage['content_type']);
        $this->assertSame(MediaKind::Document->value, $mediaMessage['media_kind']);
        $this->assertNotEmpty($mediaMessage['media_ref']);
    }

    public function test_bale_sender_media_routes_to_rubika_recipient(): void
    {
        Http::fake([
            self::RUBIKA_WEBHOOK_URL => Http::response('', 200),
            self::BALE_WEBHOOK_URL => Http::response('', 200),
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        [$session, $senderExternalId] = $this->seedCrossPlatformSession(
            senderPlatform: Platform::Bale,
            recipientPlatform: Platform::Rubika,
            senderExternalId: 'bale-to-rubika-sender',
            recipientExternalId: 'rubika-recipient',
            recipientActive: Platform::Rubika,
        );

        $upload = $this->uploadMediaViaIntegration($senderExternalId, MediaKind::Video);
        $upload->assertCreated();

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Video->value,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->baleHeaders($senderExternalId))->assertAccepted();

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            if ($request->url() !== self::RUBIKA_WEBHOOK_URL) {
                return false;
            }

            $data = $request->data()['data'] ?? [];

            return ($request->data()['external_user_id'] ?? null) === 'rubika-recipient'
                && ($data['media_kind'] ?? null) === MediaKind::Video->value
                && ! empty($data['media_url']);
        });
    }

    public function test_same_platform_bale_media_uses_bale_webhook_only(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        [$session, $senderExternalId] = $this->seedCrossPlatformSession(
            senderPlatform: Platform::Bale,
            recipientPlatform: Platform::Bale,
            senderExternalId: 'bale-sender-same',
            recipientExternalId: 'bale-recipient-same',
            recipientActive: Platform::Bale,
        );

        $upload = $this->uploadMediaViaIntegration($senderExternalId, MediaKind::Image);
        $upload->assertCreated();

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $upload->json('media_ref'),
            'media_kind' => MediaKind::Image->value,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->baleHeaders($senderExternalId))->assertAccepted();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === self::BALE_WEBHOOK_URL
            && ($request->data()['external_user_id'] ?? null) === 'bale-recipient-same');
    }

    /**
     * @return array{0: ChatSession, 1: string}
     */
    private function seedCrossPlatformSession(
        Platform $senderPlatform,
        Platform $recipientPlatform,
        string $senderExternalId,
        string $recipientExternalId,
        ?Platform $recipientActive = null,
    ): array {
        $recipient = User::factory()->create([
            'active_platform' => $recipientActive ?? $recipientPlatform,
        ]);
        $sender = User::factory()->create();

        
        

        UserPlatform::query()->create([
            'user_id' => $sender->id,
            'platform' => $senderPlatform,
            'external_user_id' => $senderExternalId,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => $recipientPlatform,
            'external_user_id' => $recipientExternalId,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'started_at' => now(),
        ]);

        return [$session, $senderExternalId];
    }

    private function uploadMediaViaIntegration(string $externalUserId, MediaKind $kind): \Illuminate\Testing\TestResponse
    {
        $headers = match (true) {
            str_starts_with($externalUserId, 'bale-') => $this->baleHeaders($externalUserId),
            str_starts_with($externalUserId, 'tg-') => $this->telegramHeaders($externalUserId),
            default => $this->telegramHeaders($externalUserId),
        };

        return $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('media.bin', 50, $this->mimeForKind($kind)),
            'media_kind' => $kind->value,
        ], array_merge($headers, ['Accept' => 'application/json']));
    }

    private function uploadMediaViaWeb(MediaKind $kind): \Illuminate\Testing\TestResponse
    {
        return $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('media.bin', 50, $this->mimeForKind($kind)),
            'media_kind' => $kind->value,
        ], ['Accept' => 'application/json']);
    }

    private function mimeForKind(MediaKind $kind): string
    {
        return match ($kind) {
            MediaKind::Image => 'image/jpeg',
            MediaKind::Voice => 'audio/ogg',
            MediaKind::Video => 'video/mp4',
            MediaKind::Document => 'application/pdf',
        };
    }
}
