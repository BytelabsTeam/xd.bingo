<?php

namespace Tests\Unit\Discovery;

use App\Models\User;
use App\Services\Discovery\DiscoveryService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\InteractsWithDiscoveryRanking;
use Tests\TestCase;

class DiscoveryPhotoRankingTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithDiscoveryRanking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'array'))->flush();
    }

    /** @return list<int> */
    private function listIds(User $viewer): array
    {
        $page = app(DiscoveryService::class)->getListPage($viewer, 1);

        return array_column(json_decode(response()->json($page)->getContent(), true)['items'], 'id');
    }

    public function test_members_without_primary_face_are_excluded(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $withoutPhoto = $this->makeDiscoveryCandidate([
            'display_name' => 'No Photo',
            'last_active_at' => now(),
        ], withGalleryPhoto: false);
        $withPhoto = $this->makeDiscoveryCandidate([
            'display_name' => 'Has Photo',
            'last_active_at' => now()->subHours(2),
        ]);

        $ids = $this->listIds($viewer);

        $this->assertSame([$withPhoto->id], $ids);
        $this->assertNotContains($withoutPhoto->id, $ids);
    }

    public function test_photo_without_face_detected_is_excluded(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $noFace = $this->makeDiscoveryCandidate([
            'display_name' => 'No Face',
            'last_active_at' => now(),
        ], withGalleryPhoto: false);
        $noFace->profilePhotos()->create([
            'storage_path' => 'profile-photos/no-face.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => false,
        ]);
        $withFace = $this->makeDiscoveryCandidate([
            'display_name' => 'Face',
            'last_active_at' => now()->subHour(),
        ]);

        $ids = $this->listIds($viewer);

        $this->assertSame([$withFace->id], $ids);
        $this->assertNotContains($noFace->id, $ids);
    }

    public function test_soft_deleted_gallery_photo_does_not_count(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $softDeletedOnly = $this->makeDiscoveryCandidate([
            'display_name' => 'Soft Deleted Photo',
            'last_active_at' => now(),
        ], withGalleryPhoto: false);
        $photo = $softDeletedOnly->profilePhotos()->create([
            'storage_path' => 'profile-photos/soft-deleted.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $photo->delete();

        $withPhoto = $this->makeDiscoveryCandidate([
            'display_name' => 'Live Photo',
            'last_active_at' => now()->subDay(),
        ]);

        $ids = $this->listIds($viewer);

        $this->assertSame([$withPhoto->id], $ids);
        $this->assertNotContains($softDeletedOnly->id, $ids);
    }
}
