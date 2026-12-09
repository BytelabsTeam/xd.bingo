<?php

namespace Tests\Feature;

use App\Services\Core\Profile\ProfilePhotoClient;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProfilePhotoClientTest extends TestCase
{
    #[Test]
    public function it_lists_profile_photos_from_core(): void
    {
        Http::fake([
            'https://core.test/api/profile/photos' => Http::response([
                'photos' => [
                    ['id' => 1, 'url' => 'https://core.test/storage/a.jpg', 'sort_order' => 0, 'is_primary' => true],
                ],
            ], 200),
        ]);

        $result = app(ProfilePhotoClient::class)->listPhotos('member-1');

        $this->assertSame(1, $result['photos'][0]['id']);

        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_ends_with($request->url(), '/api/profile/photos'));
    }

    #[Test]
    public function it_uploads_profile_photos_via_multipart(): void
    {
        Http::fake([
            'https://core.test/api/profile/photos' => Http::response([
                'photos' => [
                    ['id' => 2, 'url' => 'https://core.test/storage/b.jpg', 'sort_order' => 1, 'is_primary' => false],
                ],
            ], 201),
        ]);

        $result = app(ProfilePhotoClient::class)->uploadPhotos('member-1', [[
            'contents' => 'bytes',
            'fileName' => 'photo.jpg',
            'mimeType' => 'image/jpeg',
        ]]);

        $this->assertSame(2, $result['photos'][0]['id']);
    }

    #[Test]
    public function it_deletes_a_profile_photo(): void
    {
        Http::fake([
            'https://core.test/api/profile/photos/7' => Http::response(['photos' => []], 200),
        ]);

        app(ProfilePhotoClient::class)->deletePhoto('member-1', 7);

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/api/profile/photos/7'));
    }

    #[Test]
    public function it_sets_primary_profile_photo(): void
    {
        Http::fake([
            'https://core.test/api/profile/photos/7/primary' => Http::response([
                'photos' => [
                    ['id' => 7, 'url' => 'https://core.test/storage/c.jpg', 'sort_order' => 0, 'is_primary' => true],
                ],
            ], 200),
        ]);

        $result = app(ProfilePhotoClient::class)->setPrimaryPhoto('member-1', 7);

        $this->assertTrue($result['photos'][0]['is_primary']);
    }

    #[Test]
    public function it_reorders_profile_photos(): void
    {
        Http::fake([
            'https://core.test/api/profile/photos/reorder' => Http::response([
                'photos' => [
                    ['id' => 2, 'sort_order' => 0],
                    ['id' => 1, 'sort_order' => 1],
                ],
            ], 200),
        ]);

        app(ProfilePhotoClient::class)->reorderPhotos('member-1', [2, 1]);

        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/api/profile/photos/reorder')
            && ($request->data()['order'] ?? null) === [2, 1]);
    }

    #[Test]
    public function it_detects_faces_without_persisting(): void
    {
        Http::fake([
            'https://core.test/api/profile/photos/detect-faces' => Http::response([
                'results' => [
                    ['index' => 0, 'face_detected' => true],
                    ['index' => 1, 'face_detected' => false, 'error' => 'timeout'],
                ],
            ], 200),
        ]);

        $result = app(ProfilePhotoClient::class)->detectFaces('member-1', [
            [
                'contents' => 'bytes-a',
                'fileName' => 'a.jpg',
                'mimeType' => 'image/jpeg',
            ],
            [
                'contents' => 'bytes-b',
                'fileName' => 'b.jpg',
                'mimeType' => 'image/jpeg',
            ],
        ]);

        $this->assertTrue($result['results'][0]['face_detected']);
        $this->assertSame('timeout', $result['results'][1]['error']);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/profile/photos/detect-faces'));
    }

    #[Test]
    public function it_uploads_primary_profile_photo_via_multipart(): void
    {
        Http::fake([
            'https://core.test/api/profile/photos/primary' => Http::response([
                'photo' => ['id' => 9, 'is_primary' => true, 'face_detected' => true],
                'photos' => [
                    ['id' => 9, 'url' => 'https://core.test/storage/p.jpg', 'sort_order' => 0, 'is_primary' => true],
                ],
                'primary_face_ready' => true,
            ], 201),
        ]);

        $result = app(ProfilePhotoClient::class)->uploadPrimaryPhoto('member-1', [
            'contents' => 'bytes',
            'fileName' => 'primary.jpg',
            'mimeType' => 'image/jpeg',
        ]);

        $this->assertTrue($result['primary_face_ready']);
        $this->assertSame(9, $result['photo']['id']);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/profile/photos/primary'));
    }
}
