<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Models\UserProfilePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackfillFaceDetectionCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_sets_false_when_user_has_no_photos(): void
    {
        $user = User::factory()->create(['has_face_in_profile' => true, 'is_admin' => false]);

        $this->artisan('profile:backfill-face-detection')
            ->assertSuccessful();

        $this->assertFalse((bool) $user->fresh()->has_face_in_profile);
    }

    public function test_sets_true_when_at_least_one_photo_has_face(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/face.jpg', 'x');

        $user = User::factory()->create(['has_face_in_profile' => false, 'is_admin' => false]);
        UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => 'profile-photos/face.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => null,
        ]);

        $this->artisan('profile:backfill-face-detection')->assertSuccessful();

        $user->refresh();
        $this->assertTrue((bool) $user->profilePhotos()->first()->face_detected);
        $this->assertTrue((bool) $user->has_face_in_profile);
    }

    public function test_sets_false_when_all_photos_lack_face(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/no_face.jpg', 'x');

        $user = User::factory()->create(['has_face_in_profile' => true, 'is_admin' => false]);
        UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => 'profile-photos/no_face.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        $this->artisan('profile:backfill-face-detection')->assertSuccessful();

        $user->refresh();
        $this->assertFalse((bool) $user->profilePhotos()->first()->face_detected);
        $this->assertFalse((bool) $user->has_face_in_profile);
    }
}
