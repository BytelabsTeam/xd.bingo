<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Admin\AdminFaceDetectionService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class AdminFaceDetectionTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Cache::flush();
    }

    private function memberWithPhoto(string $filename, bool $isPrimary = true, ?bool $faceDetected = null): array
    {
        $member = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'display_name' => 'Member '.$filename,
            'has_face_in_profile' => false,
        ]);

        $path = "profile-photos/{$filename}";
        Storage::disk('public')->put($path, 'fake-image-bytes');

        $photo = UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => $path,
            'sort_order' => 0,
            'is_primary' => $isPrimary,
            'face_detected' => $faceDetected,
        ]);

        $member->update(['avatar_path' => $path]);

        return [$member->fresh(), $photo->fresh()];
    }

    public function test_members_lists_only_users_with_gallery_photos(): void
    {
        $this->actingAsAdmin();

        [$withPhoto] = $this->memberWithPhoto('face_a.jpg');
        $withoutPhoto = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);
        $adminWithPhoto = User::factory()->create([
            'is_admin' => true,
            'account_status' => AccountStatus::Active,
        ]);
        Storage::disk('public')->put('profile-photos/admin.jpg', 'x');
        UserProfilePhoto::query()->create([
            'user_id' => $adminWithPhoto->id,
            'storage_path' => 'profile-photos/admin.jpg',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $response = $this->getJson('/api/admin/face-detection/members')->assertOk();
        $ids = collect($response->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($withPhoto->id));
        $this->assertFalse($ids->contains($withoutPhoto->id));
        $this->assertFalse($ids->contains($adminWithPhoto->id));
        $this->assertCount(1, $response->json('data.0.photos'));
    }

    public function test_scan_marks_no_face_photos_and_returns_invalid_list(): void
    {
        $this->actingAsAdmin();

        [, $good] = $this->memberWithPhoto('face_ok.jpg');
        [, $bad] = $this->memberWithPhoto('no_face_meme.jpg');
        [, $timeout] = $this->memberWithPhoto('timeout_blur.jpg');

        $start = $this->postJson('/api/admin/face-detection/scan')->assertOk();
        $operationId = $start->json('operation_id');
        $this->assertNotEmpty($operationId);
        $this->assertFalse((bool) $start->json('resumed'));

        $status = $this->getJson("/api/admin/face-detection/scan/{$operationId}")
            ->assertOk()
            ->json();

        $this->assertSame('completed', $status['status']);
        $this->assertSame(3, $status['total']);
        $this->assertSame(3, $status['processed']);
        $this->assertSame(1, $status['with_face']);
        $this->assertSame(1, $status['without_face']);
        $this->assertSame(1, $status['errors']);

        $invalidIds = collect($status['invalid_photos'])->pluck('id');
        $this->assertTrue($invalidIds->contains($bad->id));
        $this->assertFalse($invalidIds->contains($good->id));
        $this->assertFalse($invalidIds->contains($timeout->id));

        $this->assertTrue((bool) $good->fresh()->face_detected);
        $this->assertFalse((bool) $bad->fresh()->face_detected);
    }

    public function test_scan_skips_already_labeled_photos(): void
    {
        $this->actingAsAdmin();

        [, $already] = $this->memberWithPhoto('face_labeled.jpg', true, true);
        [, $pending] = $this->memberWithPhoto('no_face_pending.jpg');

        $start = $this->postJson('/api/admin/face-detection/scan')->assertOk();
        $operationId = $start->json('operation_id');

        $status = $this->getJson("/api/admin/face-detection/scan/{$operationId}")
            ->assertOk()
            ->json();

        $this->assertSame('completed', $status['status']);
        $this->assertSame(1, $status['total']);
        $this->assertSame(1, $status['processed']);
        $this->assertSame(1, $status['without_face']);

        $this->assertTrue((bool) $already->fresh()->face_detected);
        $this->assertFalse((bool) $pending->fresh()->face_detected);
    }

    public function test_second_scan_after_completed_starts_fresh_and_skips_confirmed(): void
    {
        $this->actingAsAdmin();

        [, $pending] = $this->memberWithPhoto('no_face_again.jpg');
        [, $confirmed] = $this->memberWithPhoto('face_human_ok.jpg', true, false);

        $first = $this->postJson('/api/admin/face-detection/scan')->assertOk();
        $firstId = $first->json('operation_id');
        $this->getJson("/api/admin/face-detection/scan/{$firstId}")
            ->assertOk()
            ->assertJsonPath('status', 'completed');

        $this->postJson('/api/admin/face-detection/confirm-faces', [
            'photo_ids' => [$confirmed->id],
        ])->assertOk()->assertJsonPath('confirmed', 1);

        $this->assertTrue((bool) $confirmed->fresh()->face_detected);

        // Active endpoint must not report the finished scan.
        $this->getJson('/api/admin/face-detection/scan/active')
            ->assertOk()
            ->assertJsonPath('active', false);

        $second = $this->postJson('/api/admin/face-detection/scan')->assertOk();
        $secondId = $second->json('operation_id');
        $this->assertNotSame($firstId, $secondId);
        $this->assertFalse((bool) $second->json('resumed'));

        $status = $this->getJson("/api/admin/face-detection/scan/{$secondId}")
            ->assertOk()
            ->json();

        $this->assertSame('completed', $status['status']);
        $this->assertSame(1, $status['total']);
        $invalidIds = collect($status['invalid_photos'])->pluck('id');
        $this->assertTrue($invalidIds->contains($pending->id));
        $this->assertFalse($invalidIds->contains($confirmed->id));
    }

    public function test_start_scan_resumes_running_operation(): void
    {
        $this->actingAsAdmin();

        $operationId = 'running-op-id';
        Cache::put(AdminFaceDetectionService::LOCK_KEY, $operationId, 60);
        Cache::put(AdminFaceDetectionService::ACTIVE_KEY, $operationId, 60);
        Cache::put(AdminFaceDetectionService::operationCacheKey($operationId), [
            'status' => 'running',
            'admin_user_id' => 1,
            'total' => 100,
            'processed' => 40,
            'with_face' => 30,
            'without_face' => 5,
            'errors' => 5,
            'invalid_photos' => [],
            'touched_user_ids' => [],
            'error_message' => null,
        ], 60);

        $this->postJson('/api/admin/face-detection/scan')
            ->assertOk()
            ->assertJsonPath('operation_id', $operationId)
            ->assertJsonPath('resumed', true);

        $this->getJson('/api/admin/face-detection/scan/active')
            ->assertOk()
            ->assertJsonPath('active', true)
            ->assertJsonPath('scan.operation_id', $operationId)
            ->assertJsonPath('scan.processed', 40);
    }

    public function test_scan_rejects_legacy_boolean_lock(): void
    {
        $this->actingAsAdmin();
        Cache::put(AdminFaceDetectionService::LOCK_KEY, true, 60);

        $this->postJson('/api/admin/face-detection/scan')
            ->assertStatus(409)
            ->assertJsonPath('code', ApiErrorCode::AdminFaceDetectionScanInProgress->value);
    }

    public function test_confirm_faces_marks_face_detected_true(): void
    {
        $this->actingAsAdmin();

        [$member, $photo] = $this->memberWithPhoto('no_face_false_negative.jpg', true, false);
        $this->assertFalse((bool) $member->has_face_in_profile);

        $this->postJson('/api/admin/face-detection/confirm-faces', [
            'photo_ids' => [$photo->id],
        ])
            ->assertOk()
            ->assertJsonPath('confirmed', 1);

        $this->assertTrue((bool) $photo->fresh()->face_detected);
        $this->assertTrue((bool) $member->fresh()->has_face_in_profile);
    }

    public function test_purge_hard_deletes_photos_and_syncs_user_fields(): void
    {
        $this->actingAsAdmin();

        [$member, $photo] = $this->memberWithPhoto('no_face_purge.jpg', true, false);
        $this->assertTrue(Storage::disk('public')->exists($photo->storage_path));

        $this->postJson('/api/admin/face-detection/purge', [
            'photo_ids' => [$photo->id],
        ])
            ->assertOk()
            ->assertJsonPath('deleted', 1);

        $this->assertNull(UserProfilePhoto::query()->find($photo->id));
        $this->assertNull(UserProfilePhoto::withTrashed()->find($photo->id));
        $this->assertFalse(Storage::disk('public')->exists($photo->storage_path));

        $member->refresh();
        $this->assertNull($member->avatar_path);
        $this->assertFalse((bool) $member->has_face_in_profile);
    }

    public function test_purge_reassigns_primary_when_remaining_photos_exist(): void
    {
        $this->actingAsAdmin();

        $member = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'has_face_in_profile' => true,
        ]);

        Storage::disk('public')->put('profile-photos/no_face_old.jpg', 'a');
        Storage::disk('public')->put('profile-photos/face_keep.jpg', 'b');

        $old = UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => 'profile-photos/no_face_old.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => false,
        ]);
        $keep = UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => 'profile-photos/face_keep.jpg',
            'sort_order' => 1,
            'is_primary' => false,
            'face_detected' => true,
        ]);
        $member->update(['avatar_path' => $old->storage_path]);

        $this->postJson('/api/admin/face-detection/purge', [
            'photo_ids' => [$old->id],
        ])->assertOk()->assertJsonPath('deleted', 1);

        $keep->refresh();
        $member->refresh();
        $this->assertTrue($keep->is_primary);
        $this->assertSame($keep->storage_path, $member->avatar_path);
        $this->assertTrue((bool) $member->has_face_in_profile);
    }

    public function test_avatar_scan_lists_orphan_local_and_skips_gallery_backed_avatar(): void
    {
        $this->actingAsAdmin();

        [$galleryMember] = $this->memberWithPhoto('face_gallery.jpg');

        $orphan = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'display_name' => 'Orphan avatar',
            'has_face_in_profile' => false,
        ]);
        Storage::disk('public')->put('avatars/no_face_flag.jpg', 'fake');
        $orphan->update(['avatar_path' => 'avatars/no_face_flag.jpg']);

        $goodOrphan = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'display_name' => 'Good orphan',
            'has_face_in_profile' => false,
        ]);
        Storage::disk('public')->put('avatars/face_ok_legacy.jpg', 'fake');
        $goodOrphan->update(['avatar_path' => 'avatars/face_ok_legacy.jpg']);

        $start = $this->postJson('/api/admin/face-detection/scan-avatars')->assertOk();
        $operationId = $start->json('operation_id');

        $status = $this->getJson("/api/admin/face-detection/scan/{$operationId}")
            ->assertOk()
            ->json();

        $this->assertSame('completed', $status['status']);
        $this->assertSame('avatar', $status['scan_kind']);
        $this->assertSame(2, $status['total']);
        $this->assertSame(1, $status['with_face']);
        $this->assertSame(1, $status['without_face']);

        $invalidUserIds = collect($status['invalid_photos'])->pluck('user_id');
        $this->assertTrue($invalidUserIds->contains($orphan->id));
        $this->assertFalse($invalidUserIds->contains($goodOrphan->id));
        $this->assertFalse($invalidUserIds->contains($galleryMember->id));

        $goodOrphan->refresh();
        $this->assertNotNull($goodOrphan->profilePhotos()->where('face_detected', true)->first());
        $this->assertTrue((bool) $goodOrphan->has_face_in_profile);
    }

    public function test_purge_avatars_clears_orphan_path_and_restores_gallery_primary(): void
    {
        $this->actingAsAdmin();

        $member = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'has_face_in_profile' => true,
        ]);

        Storage::disk('public')->put('profile-photos/face_keep.jpg', 'b');
        Storage::disk('public')->put('avatars/no_face_remote_style.jpg', 'a');

        $keep = UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => 'profile-photos/face_keep.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $member->update(['avatar_path' => 'avatars/no_face_remote_style.jpg']);

        $this->postJson('/api/admin/face-detection/purge-avatars', [
            'user_ids' => [$member->id],
        ])
            ->assertOk()
            ->assertJsonPath('deleted', 1);

        $member->refresh();
        $this->assertSame($keep->storage_path, $member->avatar_path);
        $this->assertFalse(Storage::disk('public')->exists('avatars/no_face_remote_style.jpg'));
        $this->assertTrue((bool) $member->has_face_in_profile);
    }

    public function test_confirm_avatar_faces_promotes_into_gallery(): void
    {
        $this->actingAsAdmin();

        $member = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'display_name' => 'Confirm avatar',
            'has_face_in_profile' => false,
        ]);
        Storage::disk('public')->put('avatars/no_face_but_human_ok.jpg', 'x');
        $member->update(['avatar_path' => 'avatars/no_face_but_human_ok.jpg']);

        $this->postJson('/api/admin/face-detection/confirm-avatar-faces', [
            'user_ids' => [$member->id],
        ])
            ->assertOk()
            ->assertJsonPath('confirmed', 1);

        $member->refresh();
        $photo = $member->profilePhotos()->first();
        $this->assertNotNull($photo);
        $this->assertTrue((bool) $photo->face_detected);
        $this->assertTrue((bool) $photo->is_primary);
        $this->assertSame($photo->storage_path, $member->avatar_path);
        $this->assertTrue((bool) $member->has_face_in_profile);
    }
}
