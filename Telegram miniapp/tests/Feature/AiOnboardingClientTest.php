<?php

namespace Tests\Feature;

use App\Contracts\Core\AiOnboardingClientInterface;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AiOnboardingClientTest extends TestCase
{
    #[Test]
    public function upload_photo_posts_multipart_with_integration_and_language_headers(): void
    {
        Http::fake([
            'https://core.test/api/ai-onboarding/photos' => Http::response([
                'photo' => ['id' => 1, 'is_primary' => true],
                'status' => ['session_id' => 9],
            ], 201),
        ]);

        $result = app(AiOnboardingClientInterface::class)->uploadPhoto(
            '999',
            'bytes',
            'selfie.jpg',
            'image/jpeg',
            true,
            'fa',
        );

        $this->assertSame(1, $result['photo']['id']);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://core.test/api/ai-onboarding/photos'
                && $request->hasHeader('Authorization', 'Bearer test-telegram-secret')
                && $request->hasHeader('X-Acting-External-User-Id', '999')
                && $request->hasHeader('Accept-Language', 'fa');
        });
    }

    #[Test]
    public function upload_photos_posts_multipart_batch_with_locale(): void
    {
        Http::fake([
            'https://core.test/api/ai-onboarding/photos' => Http::response([
                'photos' => [['id' => 1], ['id' => 2]],
                'rejected' => [],
                'status' => ['session_id' => 9],
            ], 201),
        ]);

        $result = app(AiOnboardingClientInterface::class)->uploadPhotos(
            '999',
            [
                ['contents' => 'a', 'fileName' => 'a.jpg', 'mimeType' => 'image/jpeg'],
                ['contents' => 'b', 'fileName' => 'b.jpg', 'mimeType' => 'image/jpeg'],
            ],
            true,
            'en',
        );

        $this->assertCount(2, $result['photos']);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://core.test/api/ai-onboarding/photos'
            && $request->hasHeader('Accept-Language', 'en'));
    }
}
