<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\AiOnboardingSession;
use App\Models\ChatSession;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserPlatform;
use App\Models\UserProfilePhoto;
use App\Services\Settings\ProductSettingsService;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;

class AdminMemberTest extends AdminTestCase
{
    public function test_search_members_by_display_name(): void
    {
        User::factory()->create(['display_name' => 'UniqueMemberName']);
        $this->actingAsAdmin();

        $this->getJson('/api/admin/members?q=UniqueMember')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_search_members_includes_telegram_username_when_stored(): void
    {
        $withUsername = User::factory()->create(['display_name' => 'HasTelegramUsername']);
        UserPlatform::query()->create([
            'user_id' => $withUsername->id,
            'platform' => Platform::Telegram,
            'external_user_id' => '1001',
            'platform_metadata' => ['telegram_username' => '@ali'],
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $withoutUsername = User::factory()->create(['display_name' => 'NoTelegramUsername']);
        UserPlatform::query()->create([
            'user_id' => $withoutUsername->id,
            'platform' => Platform::Telegram,
            'external_user_id' => '1002',
            'platform_metadata' => [],
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson('/api/admin/members?q=HasTelegramUsername')
            ->assertOk()
            ->assertJsonPath('data.0.id', $withUsername->id)
            ->assertJsonPath('data.0.telegram_username', '@ali');

        $this->getJson('/api/admin/members?q=NoTelegramUsername')
            ->assertOk()
            ->assertJsonPath('data.0.id', $withoutUsername->id)
            ->assertJsonPath('data.0.telegram_username', null);
    }

    public function test_member_detail_includes_telegram_username_on_platforms(): void
    {
        $member = User::factory()->create(['display_name' => 'DetailUsernameMember']);
        UserPlatform::query()->create([
            'user_id' => $member->id,
            'platform' => Platform::Telegram,
            'external_user_id' => '2001',
            'platform_metadata' => ['telegram_username' => '@sara'],
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('platforms.0.telegram_username', '@sara');
    }

    public function test_search_members_includes_onboarding_tag_restart_fields(): void
    {
        $member = User::factory()->create([
            'display_name' => 'QuotaUsedMember',
            'onboarding_completed' => true,
            'onboarding_tag_restart_used_at' => now(),
        ]);
        $this->actingAsAdmin();

        $this->getJson('/api/admin/members?q=QuotaUsedMember')
            ->assertOk()
            ->assertJsonPath('data.0.id', $member->id)
            ->assertJsonPath('data.0.onboarding_completed', true)
            ->assertJsonPath('data.0.onboarding_tag_restart_available', false)
            ->assertJsonPath('data.0.onboarding_tag_restart_used_at', fn ($value) => $value !== null);
    }

    public function test_suspend_blocks_member_api(): void
    {
        $member = User::factory()->withPlatform(Platform::Web, 'member-1')->withWallet()->create();
        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/suspend")
            ->assertOk()
            ->assertJsonPath('account_status', AccountStatus::Suspended->value);

        Sanctum::actingAs($member->fresh());

        $this->getJson('/api/account/me')->assertForbidden();
    }

    public function test_suspend_leaves_sessions_active(): void
    {
        $member = User::factory()->create();
        $partner = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/suspend")
            ->assertOk()
            ->assertJsonPath('account_status', AccountStatus::Suspended->value);

        $this->assertDatabaseHas('chat_sessions', [
            'id' => $session->id,
            'status' => ChatSessionStatus::Active->value,
        ]);
    }

    public function test_restore_reactivates_member(): void
    {
        $member = User::factory()->create([
            'account_status' => AccountStatus::Suspended,
        ]);

        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/restore")
            ->assertOk()
            ->assertJsonPath('account_status', AccountStatus::Active->value);
    }

    public function test_member_detail_returns_partial_data_when_primary_photo_missing(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoSkippable->value => true,
        ]);

        $member = AiOnboardingTestSupport::fulfillRequirements(User::factory()->create([
            'onboarding_completed' => false,
        ]));
        $member->profilePhotos()->delete();
        $member->update(['avatar_path' => null]);

        AiOnboardingSession::query()->create([
            'user_id' => $member->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'messages' => [
                ['role' => 'assistant', 'content' => 'Upload a photo'],
            ],
            'missing_requirements' => [],
            'photo_skipped_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('member.onboarding_completed', false)
            ->assertJsonPath('member.display_name', $member->display_name)
            ->assertJsonMissingPath('onboarding');

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonCount(0, 'member.photos')
            ->assertJsonPath('onboarding.latest_session.status', AiOnboardingSessionStatus::InProgress->value);
    }

    public function test_member_detail_includes_photos_tags_and_onboarding_transcript(): void
    {
        $member = AiOnboardingTestSupport::fulfillRequirements(User::factory()->create());
        $member->update(['onboarding_completed' => false]);

        UserProfilePhoto::query()->where('user_id', $member->id)->update([
            'ai_analysis' => [
                'summary' => 'Friendly smile, casual outfit',
                'appearance_tags' => ['warm', 'casual'],
            ],
        ]);

        $tag = Tag::query()->firstOrCreate(
            [
                'name_normalized' => 'outgoing',
                'type' => TagType::Personality,
            ],
            ['name' => 'Outgoing'],
        );
        $member->tags()->syncWithoutDetaching([
            $tag->id => [
                'assignment_type' => TagAssignmentType::Desired->value,
                'source' => 'AiOnboarding',
            ],
        ]);

        AiOnboardingSession::query()->create([
            'user_id' => $member->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'messages' => [
                ['role' => 'assistant', 'content' => 'Hello!'],
                ['role' => 'user', 'content' => 'Hi there'],
            ],
            'missing_requirements' => ['primary_photo_face'],
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}")
            ->assertOk()
            ->assertJsonCount(0, 'member.photos')
            ->assertJsonMissingPath('onboarding');

        $response = $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.avatar_url', fn ($v) => $v !== null)
            ->assertJsonCount(1, 'member.photos')
            ->assertJsonPath('member.photos.0.ai_analysis.summary', 'Friendly smile, casual outfit')
            ->assertJsonPath('onboarding.latest_session.messages.1.content', 'Hi there')
            ->assertJsonPath('onboarding.sessions_summary.total', 1);

        $desiredNames = collect($response->json('member.tags.desired'))->pluck('name')->all();
        $this->assertContains('Outgoing', $desiredNames);
    }

    public function test_member_detail_photo_includes_ai_analysis_for_admin(): void
    {
        $member = User::factory()->create();
        UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => 'profile-photos/admin-test.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
            'ai_analysis' => [
                'summary' => 'Admin-visible summary',
                'appearance_tags' => ['stylish'],
            ],
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.photos.0.ai_analysis.appearance_tags.0', 'stylish');
    }

    public function test_member_detail_normalizes_object_appearance_tags(): void
    {
        $member = User::factory()->create();
        UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => 'profile-photos/object-tags.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
            'ai_analysis' => [
                'summary' => 'Sporty look',
                'appearance_tags' => [
                    ['name' => 'اسپرت', 'type' => 'Appearance'],
                    ['name' => 'تیره', 'type' => 'Appearance'],
                ],
            ],
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.photos.0.ai_analysis.appearance_tags', ['اسپرت', 'تیره']);
    }

    public function test_member_detail_includes_tag_coverage_and_behavior_tags(): void
    {
        $member = AiOnboardingTestSupport::fulfillRequirements(User::factory()->create());
        $member->update(['onboarding_completed' => true]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.tag_coverage.is_complete', true)
            ->assertJsonStructure([
                'member' => [
                    'tag_coverage' => ['self', 'desired', 'behavior', 'gaps'],
                    'tags' => ['self', 'desired', 'behavior'],
                ],
            ])
            ->assertJsonCount(3, 'member.tags.behavior');
    }

    public function test_member_overview_does_not_auto_backfill_missing_tags(): void
    {
        $member = User::factory()->create(['onboarding_completed' => true]);

        foreach (['آرایش ساده', 'بدن ورزشی', 'موهای تیره'] as $name) {
            $tag = Tag::query()->create([
                'name' => $name,
                'name_normalized' => $name,
                'type' => TagType::Appearance,
            ]);
            $member->tags()->attach($tag->id, [
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => 'PhotoAnalysis',
            ]);
        }

        AiOnboardingSession::query()->create([
            'user_id' => $member->id,
            'status' => AiOnboardingSessionStatus::Completed,
            'messages' => [
                ['role' => 'assistant', 'content' => 'شخصیتت چطوره؟'],
                ['role' => 'user', 'content' => 'حرف میزنم'],
            ],
            'missing_requirements' => [],
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.tag_coverage.is_complete', false);

        $this->assertSame(3, $member->fresh()->tags()->count());
    }

    public function test_member_repair_collectable_tags_backfills_from_transcript(): void
    {
        $member = User::factory()->create(['onboarding_completed' => true]);

        // Seed active catalog rows per collectable type (Log provider falls back to first active).
        foreach (TagType::collectableCases() as $type) {
            Tag::query()->firstOrCreate(
                [
                    'name_normalized' => \Illuminate\Support\Str::lower("Catalog {$type->value}"),
                    'type' => $type,
                ],
                [
                    'name' => "Catalog {$type->value}",
                    'is_active' => true,
                ],
            );
        }

        foreach (['آرایش ساده', 'بدن ورزشی', 'موهای تیره'] as $name) {
            $tag = Tag::query()->create([
                'name' => $name,
                'name_normalized' => $name,
                'type' => TagType::Appearance,
            ]);
            $member->tags()->attach($tag->id, [
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => 'PhotoAnalysis',
            ]);
        }

        foreach (['اجتماعی', 'پرکار', 'مستقیم', 'مهربان', 'هدف‌گرا'] as $name) {
            $tag = Tag::query()->create([
                'name' => $name,
                'name_normalized' => $name,
                'type' => TagType::Behavior,
            ]);
            $member->tags()->attach($tag->id, [
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => 'BehaviorSynthesis',
            ]);
        }

        UserProfilePhoto::query()->create([
            'user_id' => $member->id,
            'storage_path' => 'profile-photos/test.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        AiOnboardingSession::query()->create([
            'user_id' => $member->id,
            'status' => AiOnboardingSessionStatus::Completed,
            'messages' => [
                ['role' => 'assistant', 'content' => 'کدوم شهر زندگی می‌کنی؟'],
                ['role' => 'user', 'content' => 'تهران'],
                ['role' => 'assistant', 'content' => 'شخصیتت چطوره؟'],
                ['role' => 'user', 'content' => 'حرف میزنم'],
                ['role' => 'assistant', 'content' => 'عادت خاصی داری؟'],
                ['role' => 'user', 'content' => 'هرروز مثل سگ کار میکنم'],
                ['role' => 'assistant', 'content' => 'ارزش‌هات چیه؟'],
                ['role' => 'user', 'content' => 'هدف داشتن'],
                ['role' => 'assistant', 'content' => 'اوقات فراغت؟'],
                ['role' => 'user', 'content' => 'انیمه و بازی'],
                ['role' => 'assistant', 'content' => 'پارتنر ایده‌آل؟'],
                ['role' => 'user', 'content' => 'قد بلند مهربون'],
            ],
            'missing_requirements' => [],
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.tag_coverage.is_complete', false);

        $response = $this->postJson("/api/admin/members/{$member->id}/repair-collectable-tags")
            ->assertOk()
            ->assertJsonPath('member.tag_coverage.is_complete', true);

        $selfTypes = collect($response->json('member.tags.self'))->pluck('type')->unique()->values()->all();
        $desiredTypes = collect($response->json('member.tags.desired'))->pluck('type')->unique()->values()->all();

        $this->assertContains('Personality', $selfTypes);
        $this->assertContains('Habits', $selfTypes);
        $this->assertContains('Interests', $selfTypes);
        $this->assertContains('Values', $selfTypes);
        $this->assertNotEmpty($desiredTypes);
    }

    public function test_member_repair_collectable_tags_returns_422_when_already_complete(): void
    {
        $member = AiOnboardingTestSupport::fulfillRequirements(User::factory()->create());
        $member->update(['onboarding_completed' => true]);

        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/repair-collectable-tags")
            ->assertStatus(422)
            ->assertJsonPath('code', 'admin.member_repair_not_needed');
    }

    public function test_member_overview_includes_device_geo_flag(): void
    {
        $member = User::factory()->create(['display_name' => 'GeoFlagMember']);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.has_geo', false)
            ->assertJsonPath('member.geo', null);

        \App\Models\UserGeo::query()->create([
            'user_id' => $member->id,
            'lat' => 35.689,
            'lng' => 51.389,
            'geohash' => 'tnke12',
            'is_active' => true,
            'source' => 'telegram',
        ]);

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.has_geo', true)
            ->assertJsonPath('member.geo.is_active', true)
            ->assertJsonPath('member.geo.source', 'telegram')
            ->assertJsonMissingPath('member.geo.lat')
            ->assertJsonMissingPath('member.geo.lng');
    }
}
