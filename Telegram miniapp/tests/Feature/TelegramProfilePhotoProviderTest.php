<?php

namespace Tests\Feature;

use App\Contracts\Telegram\TelegramProfilePhotoProviderInterface;
use App\Services\Telegram\TelegramProfilePhotoProvider;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TelegramProfilePhotoProviderTest extends TestCase
{
    private const TOKEN = '123456:TEST';

    #[Test]
    public function it_downloads_the_largest_available_photo_size(): void
    {
        Http::fake([
            'https://api.telegram.test/bot'.self::TOKEN.'/getUserProfilePhotos' => Http::response([
                'ok' => true,
                'result' => [
                    'total_count' => 1,
                    'photos' => [
                        [
                            ['file_id' => 'small', 'width' => 50, 'height' => 50],
                            ['file_id' => 'large', 'width' => 320, 'height' => 320],
                        ],
                    ],
                ],
            ], 200),
            'https://api.telegram.test/bot'.self::TOKEN.'/getFile' => Http::response([
                'ok' => true,
                'result' => ['file_id' => 'large', 'file_path' => 'photos/large.jpg'],
            ], 200),
            'https://api.telegram.test/file/bot'.self::TOKEN.'/photos/large.jpg' => Http::response(
                'binary-image-bytes',
                200,
                ['Content-Type' => 'image/jpeg'],
            ),
        ]);

        $photo = app(TelegramProfilePhotoProviderInterface::class)->fetch('555');

        $this->assertInstanceOf(TelegramProfilePhotoProvider::class, app(TelegramProfilePhotoProviderInterface::class));
        $this->assertNotNull($photo);
        $this->assertSame('binary-image-bytes', $photo->contents);
        $this->assertSame('image/jpeg', $photo->mimeType);
        $this->assertSame('large.jpg', $photo->fileName);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'getUserProfilePhotos')
            && $request['user_id'] === 555);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'getFile')
            && $request['file_id'] === 'large');
    }

    #[Test]
    public function it_returns_null_when_user_has_no_profile_photos(): void
    {
        Http::fake([
            'https://api.telegram.test/bot'.self::TOKEN.'/getUserProfilePhotos' => Http::response([
                'ok' => true,
                'result' => ['total_count' => 0, 'photos' => []],
            ], 200),
        ]);

        $photo = app(TelegramProfilePhotoProviderInterface::class)->fetch('555');

        $this->assertNull($photo);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'getFile'));
    }

    #[Test]
    public function it_returns_null_when_telegram_rejects_the_get_profile_photos_call(): void
    {
        Http::fake([
            'https://api.telegram.test/bot'.self::TOKEN.'/getUserProfilePhotos' => Http::response([
                'ok' => false,
                'error_code' => 400,
                'description' => 'Bad Request: user not found',
            ], 400),
        ]);

        $photo = app(TelegramProfilePhotoProviderInterface::class)->fetch('555');

        $this->assertNull($photo);
    }

    #[Test]
    public function it_returns_null_when_get_file_fails(): void
    {
        Http::fake([
            'https://api.telegram.test/bot'.self::TOKEN.'/getUserProfilePhotos' => Http::response([
                'ok' => true,
                'result' => ['photos' => [[['file_id' => 'x', 'width' => 1, 'height' => 1]]]],
            ], 200),
            'https://api.telegram.test/bot'.self::TOKEN.'/getFile' => Http::response([
                'ok' => false,
                'error_code' => 400,
                'description' => 'Bad Request: file not found',
            ], 400),
        ]);

        $photo = app(TelegramProfilePhotoProviderInterface::class)->fetch('555');

        $this->assertNull($photo);
    }

    #[Test]
    public function it_returns_null_when_the_file_download_fails(): void
    {
        Http::fake([
            'https://api.telegram.test/bot'.self::TOKEN.'/getUserProfilePhotos' => Http::response([
                'ok' => true,
                'result' => ['photos' => [[['file_id' => 'x', 'width' => 1, 'height' => 1]]]],
            ], 200),
            'https://api.telegram.test/bot'.self::TOKEN.'/getFile' => Http::response([
                'ok' => true,
                'result' => ['file_path' => 'photos/x.jpg'],
            ], 200),
            'https://api.telegram.test/file/bot'.self::TOKEN.'/photos/x.jpg' => Http::response('', 404),
        ]);

        $photo = app(TelegramProfilePhotoProviderInterface::class)->fetch('555');

        $this->assertNull($photo);
    }

    #[Test]
    public function it_defaults_mime_type_to_jpeg_when_content_type_header_is_missing(): void
    {
        Http::fake([
            'https://api.telegram.test/bot'.self::TOKEN.'/getUserProfilePhotos' => Http::response([
                'ok' => true,
                'result' => ['photos' => [[['file_id' => 'x', 'width' => 1, 'height' => 1]]]],
            ], 200),
            'https://api.telegram.test/bot'.self::TOKEN.'/getFile' => Http::response([
                'ok' => true,
                'result' => ['file_path' => 'photos/x.jpg'],
            ], 200),
            'https://api.telegram.test/file/bot'.self::TOKEN.'/photos/x.jpg' => Http::response('bytes', 200),
        ]);

        $photo = app(TelegramProfilePhotoProviderInterface::class)->fetch('555');

        $this->assertNotNull($photo);
        $this->assertSame('image/jpeg', $photo->mimeType);
    }
}
