<?php

namespace Tests\Unit\Profile;

use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Profile\ProfilePhotoService;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProfilePhotoService $service;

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

        $this->service = app(ProfilePhotoService::class);
    }

    private function addPhoto(User $user, int $sortOrder, bool $primary = false, ?bool $face = null): UserProfilePhoto
    {
        return UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => "profile-photos/p{$sortOrder}.jpg",
            'sort_order' => $sortOrder,
            'is_primary' => $primary,
            'face_detected' => $face,
        ]);
    }

    public function test_upload_many_stores_secondaries_without_primary(): void
    {
        $user = User::factory()->create();

        $gallery = $this->service->uploadMany($user, [
            UploadedFile::fake()->image('a.jpg'),
            UploadedFile::fake()->image('b.jpg'),
        ]);

        $this->assertCount(2, $gallery);
        $this->assertSame(0, $user->profilePhotos()->where('is_primary', true)->count());
        $this->assertSame([0, 1], $gallery->pluck('sort_order')->all());
    }

    public function test_upload_many_is_atomic_when_capacity_exceeded(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingMaxPhotos->value => 2,
        ]);

        $user = User::factory()->create();
        $this->addPhoto($user, 0, primary: true);

        try {
            $this->service->uploadMany($user, [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
            ]);
            $this->fail('Expected BusinessRuleException for exceeding max photos.');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::ProfileMaxPhotosReached->value, $e->errorCode);
        }

        $this->assertSame(1, $user->profilePhotos()->count());
    }

    public function test_upload_many_accepts_no_face_when_gate_on(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = User::factory()->create();

        $gallery = $this->service->uploadMany($user, [
            UploadedFile::fake()->image('face.jpg'),
            UploadedFile::fake()->image('no_face.jpg'),
        ]);

        $this->assertCount(2, $gallery);
        $this->assertSame(0, $user->profilePhotos()->where('is_primary', true)->count());
    }

    public function test_upload_primary_requires_face_when_gate_on(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = User::factory()->create();

        try {
            $this->service->uploadPrimary($user, UploadedFile::fake()->image('no_face.jpg'));
            $this->fail('Expected ProfileNoFaceDetected.');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::ProfileNoFaceDetected->value, $e->errorCode);
        }

        $photo = $this->service->uploadPrimary($user, UploadedFile::fake()->image('face.jpg'));
        $this->assertTrue($photo->is_primary);
        $this->assertTrue($photo->face_detected);
        $this->assertTrue($this->service->hasPrimaryWithFace($user->fresh()));
    }

    public function test_delete_primary_throws(): void
    {
        $user = User::factory()->create();
        $primary = $this->addPhoto($user, 0, primary: true, face: true);

        try {
            $this->service->delete($user, $primary);
            $this->fail('Expected primary not deletable.');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::ProfilePrimaryPhotoNotDeletable->value, $e->errorCode);
        }
    }

    public function test_apply_auto_primary_from_faces(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = User::factory()->create();
        $this->addPhoto($user, 0, primary: false, face: false);
        $withFace = $this->addPhoto($user, 1, primary: false, face: true);
        $this->addPhoto($user, 2, primary: false, face: true);

        $this->service->applyAutoPrimaryFromFaces($user->fresh());

        $this->assertTrue($withFace->fresh()->is_primary);
        $this->assertTrue((bool) $user->fresh()->has_face_in_profile);
    }

    public function test_apply_auto_primary_clears_when_no_face(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $user = User::factory()->create(['has_face_in_profile' => true]);
        $primary = $this->addPhoto($user, 0, primary: true, face: false);
        $user->update(['avatar_path' => $primary->storage_path]);

        $this->service->applyAutoPrimaryFromFaces($user->fresh());

        $this->assertFalse($primary->fresh()->is_primary);
        $this->assertNull($user->fresh()->avatar_path);
        $this->assertFalse((bool) $user->fresh()->has_face_in_profile);
    }

    public function test_reorder_persists_new_order(): void
    {
        $user = User::factory()->create();
        $a = $this->addPhoto($user, 0, primary: true);
        $b = $this->addPhoto($user, 1);
        $c = $this->addPhoto($user, 2);

        $gallery = $this->service->reorder($user, [$c->id, $a->id, $b->id]);

        $this->assertSame([$c->id, $a->id, $b->id], $gallery->pluck('id')->all());
        $this->assertSame(0, $c->fresh()->sort_order);
        $this->assertSame(1, $a->fresh()->sort_order);
        $this->assertSame(2, $b->fresh()->sort_order);
    }

    public function test_reorder_rejects_partial_set(): void
    {
        $user = User::factory()->create();
        $a = $this->addPhoto($user, 0, primary: true);
        $this->addPhoto($user, 1);

        $this->expectException(BusinessRuleException::class);
        $this->service->reorder($user, [$a->id]);
    }

    public function test_reorder_rejects_foreign_photo_id(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $a = $this->addPhoto($user, 0, primary: true);
        $foreign = $this->addPhoto($other, 0);

        try {
            $this->service->reorder($user, [$a->id, $foreign->id]);
            $this->fail('Expected BusinessRuleException for a foreign photo id.');
        } catch (BusinessRuleException $e) {
            $this->assertContains($e->errorCode, [
                ApiErrorCode::ProfilePhotoOrderInvalid->value,
                ApiErrorCode::ProfilePhotoNotFound->value,
            ]);
        }

        $this->assertSame(0, $foreign->fresh()->sort_order);
    }

    public function test_detect_faces_returns_all_true_when_gate_off(): void
    {
        $results = $this->service->detectFaces([
            UploadedFile::fake()->image('no_face.jpg'),
            UploadedFile::fake()->image('timeout.jpg'),
        ]);

        $this->assertSame([
            ['index' => 0, 'face_detected' => true],
            ['index' => 1, 'face_detected' => true],
        ], $results);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_detect_faces_maps_inspection_when_gate_on(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        $results = $this->service->detectFaces([
            UploadedFile::fake()->image('face.jpg'),
            UploadedFile::fake()->image('no_face.jpg'),
            UploadedFile::fake()->image('timeout.jpg'),
            UploadedFile::fake()->image('unavailable.jpg'),
        ]);

        $this->assertSame([
            ['index' => 0, 'face_detected' => true],
            ['index' => 1, 'face_detected' => false],
            ['index' => 2, 'face_detected' => false, 'error' => 'timeout'],
            ['index' => 3, 'face_detected' => false, 'error' => 'detector_unavailable'],
        ], $results);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, UserProfilePhoto::query()->count());
    }
}
