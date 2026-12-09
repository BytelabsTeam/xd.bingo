<?php

namespace Tests\Feature\MiniApp;

use App\Services\MiniApp\MiniAppTokenService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Telegram-only onboarding helpers (Bot API photo import).
 * Core JSON onboarding is WS RPC in the Mini App (contract 5.0.0+).
 */
class AiOnboardingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.debug' => true,
            'nahsenas.core_base_url' => 'https://core.test',
            'nahsenas.max_profile_photos' => 6,
        ]);
    }

    /**
     * @return array{token: string, dev_header: array<string, string>}
     */
    private function authHeaders(string $externalUserId): array
    {
        $token = app(MiniAppTokenService::class)->issue($externalUserId);

        return ['token' => $token, 'dev_header' => ['X-Dev-Telegram-User-Id' => $externalUserId]];
    }

    #[Test]
    public function import_telegram_photo_uses_the_mock_provider_in_local_dev(): void
    {
        config(['telegram.mock_profile_photo' => true]);

        Http::fake([
            'https://core.test/api/ai-onboarding/photos' => Http::response([
                'photo' => ['id' => 11, 'is_primary' => true],
            ], 201),
        ]);
        Http::preventStrayRequests();

        $auth = $this->authHeaders('u16');

        $response = $this->withToken($auth['token'])
            ->withHeaders($auth['dev_header'])
            ->postJson('/api/miniapp/onboarding/photos/telegram-import');

        $response->assertOk()
            ->assertJsonPath('data.imported', true)
            ->assertJsonPath('data.photo.id', 11);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.telegram'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/ai-onboarding/status'));
    }

    #[Test]
    public function import_telegram_photo_degrades_gracefully_when_telegram_has_no_photo(): void
    {
        config(['telegram.mock_profile_photo' => false]);

        Http::fake([
            'https://api.telegram.test/*getUserProfilePhotos' => Http::response([
                'ok' => true,
                'result' => ['photos' => []],
            ], 200),
        ]);
        Http::preventStrayRequests();

        $auth = $this->authHeaders('u17');

        $response = $this->withToken($auth['token'])
            ->withHeaders($auth['dev_header'])
            ->postJson('/api/miniapp/onboarding/photos/telegram-import');

        $response->assertOk()
            ->assertJsonPath('data.imported', false)
            ->assertJsonMissingPath('data.status');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/ai-onboarding/status'));
    }

    #[Test]
    public function import_telegram_photo_accepts_gallery_files_only_via_multipart(): void
    {
        config(['telegram.mock_profile_photo' => false]);

        Http::fake([
            'https://api.telegram.test/*getUserProfilePhotos' => Http::response([
                'ok' => true,
                'result' => ['total_count' => 0, 'photos' => []],
            ], 200),
            'https://core.test/api/ai-onboarding/photos' => Http::response([
                'photos' => [['id' => 21, 'is_primary' => true]],
                'rejected' => [],
                'status' => ['session_id' => 1],
            ], 201),
        ]);

        $auth = $this->authHeaders('u19');

        $response = $this->withToken($auth['token'])
            ->withHeaders($auth['dev_header'])
            ->post('/api/miniapp/onboarding/photos/telegram-import', [
                'indices' => [],
                'photos' => [UploadedFile::fake()->image('gallery.jpg', 200, 200)],
                'is_primary' => true,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.imported', true)
            ->assertJsonPath('data.photos.0.id', 21)
            ->assertJsonMissingPath('data.face_preflight_rejected');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/ai-onboarding/status'));
    }

    #[Test]
    public function import_telegram_photo_rejects_more_than_absolute_max_photos(): void
    {
        $auth = $this->authHeaders('u20');

        $response = $this->withToken($auth['token'])
            ->withHeaders($auth['dev_header'])
            ->post('/api/miniapp/onboarding/photos/telegram-import', [
                'indices' => range(0, 20),
            ]);

        $response->assertStatus(422);
    }

    #[Test]
    public function telegram_check_does_not_call_retired_core_status(): void
    {
        config(['telegram.mock_profile_photo' => false]);

        Http::fake([
            'https://api.telegram.test/*getUserProfilePhotos' => Http::response([
                'ok' => true,
                'result' => [
                    'total_count' => 1,
                    'photos' => [[
                        [
                            'file_id' => 'file-1',
                            'file_unique_id' => 'uniq-1',
                            'width' => 160,
                            'height' => 160,
                            'file_size' => 100,
                        ],
                    ]],
                ],
            ], 200),
            'https://api.telegram.test/*getFile*' => Http::response([
                'ok' => true,
                'result' => ['file_id' => 'file-1', 'file_path' => 'photos/file-1.jpg'],
            ], 200),
            'https://api.telegram.test/*file/*' => Http::response('fake-image-bytes', 200),
            'https://core.test/api/profile/photos/detect-faces' => Http::response([
                'results' => [
                    ['index' => 0, 'face_detected' => true],
                ],
            ], 200),
        ]);

        $auth = $this->authHeaders('u21');

        $response = $this->withToken($auth['token'])
            ->withHeaders($auth['dev_header'])
            ->getJson('/api/miniapp/onboarding/photos/telegram-check');

        $response->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonCount(1, 'data.photos');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/ai-onboarding/status'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/profile/photos/detect-faces'));
    }

    #[Test]
    public function telegram_onboarding_helpers_require_authentication(): void
    {
        $this->getJson('/api/miniapp/onboarding/photos/telegram-check')->assertStatus(401);
    }
}
