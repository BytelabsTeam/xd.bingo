<?php

namespace Tests\Feature\Profile;

use App\Enums\AccountStatus;
use App\Enums\ProductSettingKey;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Profile\ProfileResponseCache;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfilePhotoManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Storage::fake('public');

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => false,
        ]);
    }

    private function completedMember(): User
    {
        return User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
    }

    private function addPhoto(User $user, int $sortOrder = 0, bool $primary = false, ?bool $faceDetected = null): UserProfilePhoto
    {
        return UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => "profile-photos/p{$sortOrder}-{$user->id}.jpg",
            'sort_order' => $sortOrder,
            'is_primary' => $primary,
            'face_detected' => $faceDetected,
        ]);
    }

    public function test_secondary_upload_does_not_become_primary_when_gate_off(): void
    {
        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos', [
            'photo' => UploadedFile::fake()->image('face.jpg'),
        ])
            ->assertCreated()
            ->assertJsonCount(1, 'photos')
            ->assertJsonPath('photos.0.is_primary', false)
            ->assertJsonPath('primary_face_ready', false);

        $this->assertSame(1, $user->profilePhotos()->count());
        $this->assertSame(0, $user->profilePhotos()->where('is_primary', true)->count());
    }

    public function test_uploads_multiple_secondaries_in_one_request(): void
    {
        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos', [
            'photos' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
                UploadedFile::fake()->image('c.jpg'),
            ],
        ])
            ->assertCreated()
            ->assertJsonCount(3, 'photos');

        $this->assertSame(3, $user->profilePhotos()->count());
        $this->assertSame(0, $user->profilePhotos()->where('is_primary', true)->count());
    }

    public function test_primary_endpoint_creates_primary_when_gate_off(): void
    {
        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos/primary', [
            'photo' => UploadedFile::fake()->image('face.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('photo.is_primary', true)
            ->assertJsonPath('primary_face_ready', true);

        $this->assertTrue((bool) $user->fresh()->has_face_in_profile);
    }

    public function test_lists_gallery_ordered_by_sort_order(): void
    {
        $user = $this->completedMember();
        $this->addPhoto($user, sortOrder: 1);
        $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $this->addPhoto($user, sortOrder: 2);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/profile/photos')->assertOk();
        $photos = $response->json('photos');

        $this->assertSame([0, 1, 2], array_column($photos, 'sort_order'));
        $response->assertJsonPath('max_photos', 6);
        $response->assertJsonPath('primary_face_ready', true);
    }

    public function test_upload_exceeding_max_is_atomic(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingMaxPhotos->value => 2,
        ]);

        $user = $this->completedMember();
        $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos', [
            'photos' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfileMaxPhotosReached->value);

        $this->assertSame(1, $user->profilePhotos()->count());
    }

    public function test_delete_primary_is_forbidden(): void
    {
        $user = $this->completedMember();
        $primary = $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $this->addPhoto($user, sortOrder: 1);
        Sanctum::actingAs($user);

        $this->deleteJson("/api/profile/photos/{$primary->id}")
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePrimaryPhotoNotDeletable->value);

        $this->assertDatabaseHas('user_profile_photos', ['id' => $primary->id, 'deleted_at' => null]);
    }

    public function test_delete_secondary_succeeds(): void
    {
        $user = $this->completedMember();
        $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $second = $this->addPhoto($user, sortOrder: 1);
        Sanctum::actingAs($user);

        $this->deleteJson("/api/profile/photos/{$second->id}")
            ->assertOk()
            ->assertJsonCount(1, 'photos');

        $this->assertSoftDeleted('user_profile_photos', ['id' => $second->id]);
    }

    public function test_set_primary_requires_face_when_gate_on(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = $this->completedMember();
        $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $second = $this->addPhoto($user, sortOrder: 1, faceDetected: false);
        Sanctum::actingAs($user);

        $this->postJson("/api/profile/photos/{$second->id}/primary")
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePrimaryRequiresFace->value);
    }

    public function test_set_primary_updates_avatar_when_face_present(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = $this->completedMember();
        $first = $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $second = $this->addPhoto($user, sortOrder: 1, faceDetected: true);
        Sanctum::actingAs($user);

        $this->postJson("/api/profile/photos/{$second->id}/primary")
            ->assertOk();

        $this->assertTrue($second->fresh()->is_primary);
        $this->assertFalse($first->fresh()->is_primary);
        $this->assertSame($second->storage_path, $user->fresh()->avatar_path);
    }

    public function test_reorders_gallery(): void
    {
        $user = $this->completedMember();
        $a = $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $b = $this->addPhoto($user, sortOrder: 1);
        $c = $this->addPhoto($user, sortOrder: 2);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile/photos/reorder', [
            'order' => [$c->id, $a->id, $b->id],
        ])
            ->assertOk()
            ->assertJsonPath('photos.0.id', $c->id)
            ->assertJsonPath('photos.1.id', $a->id)
            ->assertJsonPath('photos.2.id', $b->id);
    }

    public function test_reorder_rejects_incomplete_set(): void
    {
        $user = $this->completedMember();
        $a = $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $this->addPhoto($user, sortOrder: 1);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile/photos/reorder', [
            'order' => [$a->id],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePhotoOrderInvalid->value);
    }

    public function test_cannot_delete_another_members_photo(): void
    {
        $user = $this->completedMember();
        $other = $this->completedMember();
        $foreign = $this->addPhoto($other, sortOrder: 0, primary: true, faceDetected: true);
        Sanctum::actingAs($user);

        $this->deleteJson("/api/profile/photos/{$foreign->id}")
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePhotoNotFound->value);

        $this->assertDatabaseHas('user_profile_photos', ['id' => $foreign->id]);
    }

    public function test_cannot_set_primary_on_another_members_photo(): void
    {
        $user = $this->completedMember();
        $other = $this->completedMember();
        $foreign = $this->addPhoto($other, sortOrder: 0, primary: true, faceDetected: true);
        Sanctum::actingAs($user);

        $this->postJson("/api/profile/photos/{$foreign->id}/primary")
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePhotoNotFound->value);
    }

    public function test_upload_requires_a_file(): void
    {
        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photos');
    }

    public function test_photo_endpoints_require_authentication(): void
    {
        $this->getJson('/api/profile/photos')
            ->assertUnauthorized()
            ->assertJsonPath('code', ApiErrorCode::AuthUnauthenticated->value);
    }

    public function test_secondary_upload_skips_face_gate_when_enabled(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos', [
            'photo' => UploadedFile::fake()->image('no_face.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('photos.0.is_primary', false)
            ->assertJsonPath('photos.0.face_detected', null)
            ->assertJsonPath('primary_face_ready', false);

        $this->assertSame(1, $user->profilePhotos()->count());
        $this->assertFalse((bool) $user->fresh()->has_face_in_profile);
    }

    public function test_primary_upload_requires_face_when_gate_enabled(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos/primary', [
            'photo' => UploadedFile::fake()->image('no_face.jpg'),
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileNoFaceDetected->value);

        $this->assertSame(0, $user->profilePhotos()->count());

        $this->postJson('/api/profile/photos/primary', [
            'photo' => UploadedFile::fake()->image('face.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('photo.is_primary', true)
            ->assertJsonPath('photo.face_detected', true)
            ->assertJsonPath('primary_face_ready', true);

        $this->assertTrue((bool) $user->fresh()->has_face_in_profile);
    }

    public function test_replace_primary_soft_deletes_old_primary(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = $this->completedMember();
        $old = $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos/primary', [
            'photo' => UploadedFile::fake()->image('face_new.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('photo.is_primary', true);

        $this->assertSoftDeleted('user_profile_photos', ['id' => $old->id]);
        $this->assertSame(1, $user->profilePhotos()->where('is_primary', true)->count());
    }

    public function test_multi_secondary_upload_accepts_without_faces(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos', [
            'photos' => [
                UploadedFile::fake()->image('no_face_a.jpg'),
                UploadedFile::fake()->image('no_face_b.jpg'),
            ],
        ])
            ->assertCreated()
            ->assertJsonCount(2, 'photos')
            ->assertJsonPath('primary_face_ready', false);

        $this->assertSame(2, $user->profilePhotos()->count());
        $this->assertSame(0, $user->profilePhotos()->where('is_primary', true)->count());
    }

    public function test_gallery_upload_invalidates_own_profile_cache(): void
    {
        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->getJson('/api/profile')->assertOk();
        $this->assertNotNull(app(ProfileResponseCache::class)->getOwn($user->id));

        $this->postJson('/api/profile/photos/primary', [
            'photo' => UploadedFile::fake()->image('face.jpg'),
        ])->assertCreated();

        $cached = app(ProfileResponseCache::class)->getOwn($user->id);
        $this->assertNotNull($cached);
        $this->assertCount(1, $cached['photos'] ?? []);
        $this->assertTrue((bool) ($cached['primary_face_ready'] ?? false));

        $avatarPath = $user->fresh()->avatar_path;
        $this->assertNotNull($avatarPath);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('avatar_path', $avatarPath)
            ->assertJsonPath('primary_face_ready', true)
            ->assertJsonCount(1, 'photos');
    }

    public function test_set_primary_invalidates_own_profile_cache(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = $this->completedMember();
        $first = $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $user->update(['avatar_path' => $first->storage_path, 'has_face_in_profile' => true]);
        $second = $this->addPhoto($user, sortOrder: 1, faceDetected: true);
        Sanctum::actingAs($user);

        $this->getJson('/api/profile')->assertOk();
        $this->assertNotNull(app(ProfileResponseCache::class)->getOwn($user->id));

        $this->postJson("/api/profile/photos/{$second->id}/primary")->assertOk();

        $cached = app(ProfileResponseCache::class)->getOwn($user->id);
        $this->assertNotNull($cached);
        $this->assertSame($second->storage_path, $cached['avatar_path'] ?? null);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('avatar_path', $second->storage_path);
    }

    public function test_delete_secondary_invalidates_own_profile_cache(): void
    {
        $user = $this->completedMember();
        $primary = $this->addPhoto($user, sortOrder: 0, primary: true, faceDetected: true);
        $user->update(['avatar_path' => $primary->storage_path, 'has_face_in_profile' => true]);
        $second = $this->addPhoto($user, sortOrder: 1);
        Sanctum::actingAs($user);

        $this->getJson('/api/profile')->assertOk();
        $this->assertNotNull(app(ProfileResponseCache::class)->getOwn($user->id));

        $this->deleteJson("/api/profile/photos/{$second->id}")->assertOk();

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('avatar_path', $primary->storage_path)
            ->assertJsonCount(1, 'photos');
    }
}
