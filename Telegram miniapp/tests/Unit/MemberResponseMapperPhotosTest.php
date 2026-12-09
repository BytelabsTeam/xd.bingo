<?php

namespace Tests\Unit;

use App\Services\MiniApp\Support\MemberResponseMapper;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MemberResponseMapperPhotosTest extends TestCase
{
    #[Test]
    public function it_maps_profile_photos_with_rewritten_urls(): void
    {
        config(['nahsenas.core_asset_url' => 'https://cdn.example.com']);

        $mapper = new MemberResponseMapper;

        $photos = $mapper->mapProfilePhotos([
            [
                'id' => 5,
                'url' => 'https://core.test/storage/photos/a.jpg',
                'sort_order' => 1,
                'is_primary' => false,
                'face_detected' => true,
                'analysis_pending' => false,
            ],
            [
                'id' => 4,
                'url' => 'https://core.test/storage/photos/b.jpg',
                'sort_order' => 0,
                'is_primary' => true,
                'face_detected' => null,
                'analysis_pending' => true,
            ],
        ]);

        $this->assertSame(4, $photos[0]['id']);
        $this->assertSame(5, $photos[1]['id']);
        $this->assertTrue($photos[0]['is_primary']);
        $this->assertStringStartsWith('https://cdn.example.com/', $photos[0]['url']);
        $this->assertNull($photos[0]['face_detected']);
        $this->assertTrue($photos[0]['analysis_pending']);
    }

    #[Test]
    public function it_includes_photos_on_own_profile_mapping(): void
    {
        $mapper = new MemberResponseMapper;

        $profile = $mapper->mapOwnProfile([
            'id' => 1,
            'display_name' => 'Ali',
            'photos' => [
                ['id' => 9, 'url' => 'https://core.test/storage/x.jpg', 'sort_order' => 0, 'is_primary' => true],
            ],
        ]);

        $this->assertCount(1, $profile['photos']);
        $this->assertSame(9, $profile['photos'][0]['id']);
    }

    #[Test]
    public function it_prefers_core_max_photos_in_gallery_response(): void
    {
        config(['nahsenas.max_profile_photos' => 7]);

        $mapper = new MemberResponseMapper;
        $response = $mapper->mapPhotoGalleryResponse([
            'photos' => [],
            'max_photos' => 4,
        ]);

        $this->assertSame(4, $response['max_profile_photos']);
    }

    #[Test]
    public function it_falls_back_to_config_max_profile_photos_when_core_omits_max(): void
    {
        config(['nahsenas.max_profile_photos' => 7]);

        $mapper = new MemberResponseMapper;
        $response = $mapper->mapPhotoGalleryResponse(['photos' => []]);

        $this->assertSame(7, $response['max_profile_photos']);
        $this->assertSame([], $response['photos']);
    }

    #[Test]
    public function it_maps_primary_face_ready_on_gallery_and_own_profile(): void
    {
        $mapper = new MemberResponseMapper;

        $gallery = $mapper->mapPhotoGalleryResponse([
            'photos' => [
                ['id' => 1, 'url' => 'https://core.test/a.jpg', 'sort_order' => 0, 'is_primary' => true, 'face_detected' => true],
            ],
            'primary_face_ready' => true,
        ]);
        $this->assertTrue($gallery['primary_face_ready']);

        $notReady = $mapper->mapPhotoGalleryResponse([
            'photos' => [
                ['id' => 2, 'url' => 'https://core.test/b.jpg', 'sort_order' => 0, 'is_primary' => false, 'face_detected' => true],
            ],
        ]);
        $this->assertFalse($notReady['primary_face_ready']);

        $profile = $mapper->mapOwnProfile([
            'id' => 1,
            'display_name' => 'Ali',
            'primary_face_ready' => false,
            'photos' => [
                ['id' => 9, 'url' => 'https://core.test/x.jpg', 'sort_order' => 0, 'is_primary' => false],
            ],
        ]);
        $this->assertFalse($profile['primary_face_ready']);
    }
}
