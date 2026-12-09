<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\User;
use App\Models\UserProfilePhoto;
use Illuminate\Support\Facades\Storage;

class AdminMemberReviewTest extends AdminTestCase
{
    public function test_review_lists_members_with_photos_and_profile_fields(): void
    {
        Storage::fake('public');

        $country = Country::query()->create(['name' => 'IR', 'slug' => 'ir-'.uniqid(), 'sort_order' => 1]);
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'Tehran',
            'slug' => 'teh-'.uniqid(),
            'sort_order' => 1,
        ]);
        $city = City::query()->create([
            'province_id' => $province->id,
            'name' => 'Tehran City',
            'slug' => 'teh-city-'.uniqid(),
            'sort_order' => 1,
        ]);

        $member = User::factory()->create([
            'is_admin' => false,
            'display_name' => 'ReviewMember',
            'gender' => Gender::Female,
            'city_id' => $city->id,
            'bio' => 'Hello bio',
            'profile_hidden' => false,
        ]);
        User::factory()->create(['is_admin' => true, 'display_name' => 'HiddenAdmin']);

        $photo = UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => 'profile-photos/review.jpg',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $this->actingAsAdmin();

        $this->getJson('/api/admin/members/review')
            ->assertOk()
            ->assertJsonPath('data.0.id', $member->id)
            ->assertJsonPath('data.0.display_name', 'ReviewMember')
            ->assertJsonPath('data.0.gender', Gender::Female->value)
            ->assertJsonPath('data.0.city.name', 'Tehran City')
            ->assertJsonPath('data.0.bio', 'Hello bio')
            ->assertJsonPath('data.0.profile_hidden', false)
            ->assertJsonPath('data.0.photos.0.id', $photo->id)
            ->assertJsonMissing(['display_name' => 'HiddenAdmin']);
    }

    public function test_hide_from_discovery_sets_profile_hidden(): void
    {
        $member = User::factory()->create([
            'is_admin' => false,
            'profile_hidden' => false,
        ]);
        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/hide-from-discovery")
            ->assertOk()
            ->assertJsonPath('profile_hidden', true);

        $this->assertTrue((bool) $member->fresh()->profile_hidden);
    }

    public function test_admin_soft_deletes_member_photo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/keep.jpg', 'fake-image');

        $member = User::factory()->create(['is_admin' => false]);
        $photo = UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => 'profile-photos/keep.jpg',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $this->actingAsAdmin();

        $this->deleteJson("/api/admin/members/{$member->id}/photos/{$photo->id}")
            ->assertOk()
            ->assertJsonPath('photos', []);

        $this->assertSoftDeleted('user_profile_photos', ['id' => $photo->id]);
        Storage::disk('public')->assertExists('profile-photos/keep.jpg');
        $this->assertNull($member->fresh()->avatar_path);
    }

    public function test_ban_sets_account_banned(): void
    {
        $member = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);
        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/ban")
            ->assertOk()
            ->assertJsonPath('account_status', AccountStatus::Banned->value);

        $this->assertSame(AccountStatus::Banned, $member->fresh()->account_status);
    }
}
