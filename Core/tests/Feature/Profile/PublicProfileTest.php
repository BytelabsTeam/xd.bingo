<?php

namespace Tests\Feature\Profile;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender as GenderEnum;
use App\Enums\LastSeenBucket;
use App\Enums\OnlineStatusVisibility;
use App\Enums\TagType;
use App\Models\ChatSession;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Models\Tag;
use App\Models\User;
use App\Services\OwnTags\OwnTagAssignmentService;
use App\Services\Chat\NeverChattedMembersStore;
use App\Services\Presence\UserPresenceRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicProfileTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwnTag(string $name, TagType $category): OwnTag
    {
        return \Tests\Support\CatalogTag::make($name, $category);
    }

    public function test_single_public_profile_exposes_slim_own_tags_not_self_desired_tags(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        $ownTag = $this->makeOwnTag('travel', TagType::Lifestyle);
        OwnTagGroup::query()->update(['is_required' => false]);
        app(OwnTagAssignmentService::class)->syncForUser($target, [$ownTag->id]);

        Sanctum::actingAs($viewer);

        $response = $this->getJson("/api/profile/{$target->id}")->assertOk();

        $response->assertJsonMissingPath('tags');
        $response->assertJsonPath('own_tags.0.id', $ownTag->id);
        $response->assertJsonPath('own_tags.0.name', 'travel');
        $response->assertJsonPath('own_tags.0.category', TagType::Lifestyle->value);
        $response->assertJsonPath('own_tags.0.tag_id', $ownTag->id);
        $response->assertJsonPath('own_tags.0.source', \App\Enums\TagSource::UserOwn->value);
        $this->assertArrayNotHasKey('is_active', $response->json('own_tags.0'));
        $this->assertArrayNotHasKey('sort_order', $response->json('own_tags.0'));
        $this->assertCount(1, $response->json('own_tags'));
    }

    public function test_public_profile_includes_ai_self_own_tags_with_source(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        $aiTag = $this->makeOwnTag('کتاب‌خوان', TagType::Interests);
        $target->tags()->attach($aiTag->id, [
            'assignment_type' => \App\Enums\TagAssignmentType::Self->value,
            'source' => \App\Enums\TagSource::AiOnboarding->value,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonMissingPath('tags')
            ->assertJsonPath('own_tags.0.id', $aiTag->id)
            ->assertJsonPath('own_tags.0.source', \App\Enums\TagSource::AiOnboarding->value);
    }

    public function test_public_profile_cache_refreshes_after_own_tag_sync(): void
    {
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonMissingPath('tags')
            ->assertJsonPath('own_tags', []);

        $ownTag = $this->makeOwnTag('travel', TagType::Lifestyle);
        OwnTagGroup::query()->update(['is_required' => false]);

        // Own-tag sync via PUT busts public profile cache (forgetPublicForTarget).
        Sanctum::actingAs($target);
        $this->putJson('/api/profile', [
            'own_tag_ids' => [$ownTag->id],
        ])->assertOk();

        Sanctum::actingAs($viewer);
        $response = $this->getJson("/api/profile/{$target->id}")->assertOk();
        $response->assertJsonMissingPath('tags');
        $response->assertJsonPath('own_tags.0.name', 'travel');
    }

    public function test_single_public_profile_returns_empty_own_tags_when_none_assigned(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonMissingPath('tags')
            ->assertJsonPath('own_tags', []);
    }

    public function test_single_public_profile_has_chat_true_when_set_missing(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('has_chat', true);
    }

    public function test_single_public_profile_has_chat_false_when_in_never_chatted_set(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        app(NeverChattedMembersStore::class)->rebuild();

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('has_chat', false);
    }

    public function test_single_public_profile_has_chat_true_with_direct_chat_after_rebuild(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $partner = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $target->id,
            'member_two_id' => $partner->id,
            'initiator_id' => $partner->id,
            'recipient_id' => $target->id,
            'started_at' => now(),
        ]);

        app(NeverChattedMembersStore::class)->rebuild();

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('has_chat', true);
    }

    public function test_single_public_profile_has_chat_stays_stale_until_rebuild(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $partner = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        app(NeverChattedMembersStore::class)->rebuild();

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('has_chat', false);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $target->id,
            'member_two_id' => $partner->id,
            'started_at' => now()->subDay(),
            'ended_at' => now()->subHour(),
        ]);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('has_chat', false);

        app(NeverChattedMembersStore::class)->rebuild();

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('has_chat', true);
    }

    public function test_single_public_profile_chat_session_id_null_without_viewer_direct_chat(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('chat_session_id', null);
    }

    public function test_single_public_profile_chat_session_id_for_viewer_direct_chat(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        [$one, $two] = $viewer->id < $target->id
            ? [$viewer->id, $target->id]
            : [$target->id, $viewer->id];

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $one,
            'member_two_id' => $two,
            'initiator_id' => $viewer->id,
            'recipient_id' => $target->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('chat_session_id', $session->id);
    }

    public function test_single_public_profile_chat_session_id_null_for_random_match_only(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $viewer->id,
            'member_two_id' => $target->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('chat_session_id', null);
    }

    public function test_single_public_profile_chat_session_id_refreshes_on_cached_hit(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('chat_session_id', null);

        [$one, $two] = $viewer->id < $target->id
            ? [$viewer->id, $target->id]
            : [$target->id, $viewer->id];

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $one,
            'member_two_id' => $two,
            'initiator_id' => $viewer->id,
            'recipient_id' => $target->id,
            'started_at' => now()->subDay(),
            'ended_at' => now()->subHour(),
        ]);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('chat_session_id', $session->id);
    }
    public function test_single_public_profile_presence_everybody_online(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
            'last_active_at' => now(),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Everybody->value],
        ]);

        app(UserPresenceRegistry::class)->markOnline($target->id);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('presence.visibility', OnlineStatusVisibility::Everybody->value)
            ->assertJsonPath('presence.is_online', true)
            ->assertJsonPath('presence.last_seen_at', null)
            ->assertJsonPath('presence.last_seen_bucket', null);
    }

    public function test_single_public_profile_presence_everybody_offline_exposes_last_seen(): void
    {
        Cache::flush();

        $lastActive = now()->subHours(5);

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
            'last_active_at' => $lastActive,
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Everybody->value],
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('presence.is_online', false)
            ->assertJsonPath('presence.last_seen_at', $lastActive->toIso8601String())
            ->assertJsonPath('presence.last_seen_bucket', null);
    }

    public function test_single_public_profile_presence_nobody_redacts_online(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
            'last_active_at' => now()->subHours(2),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Nobody->value],
        ]);

        app(UserPresenceRegistry::class)->markOnline($target->id);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('presence.visibility', OnlineStatusVisibility::Nobody->value)
            ->assertJsonPath('presence.is_online', false)
            ->assertJsonPath('presence.last_seen_at', null)
            ->assertJsonPath('presence.last_seen_bucket', LastSeenBucket::Recently->value);
    }

    public function test_single_public_profile_presence_refreshes_on_cached_hit(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
            'last_active_at' => now(),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Everybody->value],
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('presence.is_online', false);

        app(UserPresenceRegistry::class)->markOnline($target->id);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('presence.is_online', true);
    }

    public function test_single_public_profile_liked_refreshes_on_cached_hit(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Male,
        ]);
        

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('liked', false);

        $this->postJson('/api/likes', ['user_id' => $target->id])->assertCreated();

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('liked', true);
    }
}
