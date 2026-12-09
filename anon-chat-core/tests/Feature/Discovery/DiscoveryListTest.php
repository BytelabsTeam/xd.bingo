<?php

namespace Tests\Feature\Discovery;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\DiscoveryListSlot;
use App\Enums\Gender;
use App\Enums\OnlineStatusVisibility;
use App\Enums\LastSeenBucket;
use App\Enums\ProductSettingKey;
use App\Enums\TagType;
use App\Models\ChatSession;
use App\Models\OwnTag;
use App\Models\Tag;
use App\Models\User;
use App\Services\Chat\NeverChattedMembersStore;
use App\Services\Presence\UserPresenceRegistry;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DiscoveryListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        User::created(function (User $user): void {
            if ($user->profilePhotos()->exists()) {
                return;
            }
            if (! $user->onboarding_completed || $user->is_admin) {
                return;
            }
            $user->profilePhotos()->create([
                'storage_path' => 'profile-photos/discovery-'.$user->id.'.jpg',
                'sort_order' => 0,
                'is_primary' => true,
                'face_detected' => true,
            ]);
        });
    }

    public function test_page_one_is_free_and_stable_on_reload(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        User::factory()->count(5)->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $first = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $second = $this->getJson('/api/discovery/list?page=1')->assertOk();

        $first->assertJsonPath('charged', false);
        $second->assertJsonPath('charged', false);

        $firstIds = collect($first->json('items'))->pluck('id')->all();

        if ($firstIds !== []) {
            $this->assertSame($firstIds, collect($second->json('items'))->pluck('id')->all());
        }
    }

    public function test_page_two_is_free_and_excludes_page_one_members(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryPageSize->value => 10,
        ]);

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        

        User::factory()->count(25)->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $page1 = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $page1Ids = collect($page1->json('items'))->pluck('id')->all();

        $page2 = $this->getJson('/api/discovery/list?page=2')->assertOk();

        $page2->assertJsonPath('charged', false);
        $page2Ids = collect($page2->json('items'))->pluck('id')->all();

        $this->assertNotEmpty($page1Ids);
        $this->assertNotEmpty($page2Ids);
        $this->assertEmpty(array_intersect($page1Ids, $page2Ids));


        $reload = $this->getJson('/api/discovery/list?page=2')->assertOk();
        $reload->assertJsonPath('charged', false);
        $this->assertSame($page2Ids, collect($reload->json('items'))->pluck('id')->all());
    }

    public function test_page_two_does_not_require_balance(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryPageSize->value => 10,
        ]);

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        

        User::factory()->count(25)->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->getJson('/api/discovery/list?page=2')
            ->assertOk()
            ->assertJsonPath('charged', false);
    }

    public function test_meta_returns_period_fields(): void
    {
        $viewer = User::factory()->create(['onboarding_completed' => true]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/meta')
            ->assertOk()
            ->assertJsonPath('next_page_coins', 0)
            ->assertJsonStructure([
                'period_id',
                'expires_at',
                'refresh_in_seconds',
                'page_size',
                'next_page_coins',
                'max_unlocked_page',
            ]);
    }

    public function test_later_pages_return_empty_instead_of_load_in_order_error(): void
    {
        $viewer = User::factory()->create(['onboarding_completed' => true]);

        User::factory()->count(3)->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/list?page=3')
            ->assertOk()
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('items', []);
    }

    public function test_blocked_user_removed_from_cached_discovery_page(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $blocked = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        User::factory()->count(3)->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $page1 = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $page1Ids = collect($page1->json('items'))->pluck('id')->all();

        $this->assertContains($blocked->id, $page1Ids);

        $this->postJson('/api/safety/blocks', [
            'blocked_user_id' => $blocked->id,
        ])->assertCreated();

        $reload = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $reloadIds = collect($reload->json('items'))->pluck('id')->all();

        $this->assertNotContains($blocked->id, $reloadIds);
    }

    public function test_excludes_same_gender_and_includes_other(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
            'last_active_at' => now(),
        ]);

        $sameGender = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
            'last_active_at' => now(),
        ]);

        $female = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        $other = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Other,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $page = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $ids = collect($page->json('items'))->pluck('id')->all();

        $this->assertNotContains($sameGender->id, $ids);
        $this->assertContains($female->id, $ids);
        $this->assertContains($other->id, $ids);
    }

    public function test_list_never_includes_viewer_even_with_null_gender(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => null,
            'profile_hidden' => false,
            'is_admin' => false,
            'last_active_at' => now(),
        ]);

        User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $page = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $ids = collect($page->json('items'))->pluck('id')->all();

        $this->assertNotContains($viewer->id, $ids);
    }

    public function test_newcomers_rank_above_saturated_members(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $saturated = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => null,
        ]);
        $this->giveReceivedRequests($saturated, 3);

        $newcomer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => null,
        ]);

        Sanctum::actingAs($viewer);

        $items = $this->getJson('/api/discovery/list?page=1')->assertOk()->json('items');
        $ids = collect($items)->pluck('id')->all();
        $slotById = collect($items)->keyBy('id');

        $this->assertLessThan(
            array_search($saturated->id, $ids, true),
            array_search($newcomer->id, $ids, true),
        );
        $this->assertSame(DiscoveryListSlot::Newcomer->value, $slotById[$newcomer->id]['slot_type']);
        $this->assertContains($slotById[$saturated->id]['slot_type'], [
            DiscoveryListSlot::Organic->value,
            DiscoveryListSlot::ActiveNow->value,
        ]);
    }

    public function test_active_now_badge_survives_newcomer_slot(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $activeNewcomer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $items = $this->getJson('/api/discovery/list?page=1')->assertOk()->json('items');
        $card = collect($items)->firstWhere('id', $activeNewcomer->id);

        $this->assertNotNull($card);
        $this->assertSame(DiscoveryListSlot::Newcomer->value, $card['slot_type']);
        $this->assertTrue($card['is_active_now']);
    }

    public function test_discovery_cards_include_ordered_photos_array(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'last_active_at' => now(),
            'gender' => Gender::Male,
        ]);
        $target->profilePhotos()->forceDelete();

        \App\Models\UserProfilePhoto::query()->create([
            'user_id' => $target->id,
            'storage_path' => 'profile-photos/second.jpg',
            'sort_order' => 1,
            'is_primary' => false,
            'face_detected' => true,
        ]);
        \App\Models\UserProfilePhoto::query()->create([
            'user_id' => $target->id,
            'storage_path' => 'profile-photos/primary.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        Sanctum::actingAs($viewer);

        $items = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'));
        $card = $items->firstWhere('id', $target->id);

        $this->assertNotNull($card, 'Target member should appear on the free first page.');
        $this->assertCount(2, $card['photos']);
        // Ordered by sort_order, with the primary flagged.
        $this->assertSame([0, 1], array_column($card['photos'], 'sort_order'));
        $this->assertTrue($card['photos'][0]['is_primary']);
    }

    public function test_has_chat_true_when_never_chatted_set_missing(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertTrue($card['has_chat']);
    }

    public function test_has_chat_is_false_for_member_in_never_chatted_set(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        app(NeverChattedMembersStore::class)->rebuild();

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertFalse($card['has_chat']);
    }

    public function test_has_chat_is_true_for_active_direct_chat_after_rebuild(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $partner = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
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

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertTrue($card['has_chat']);
    }

    public function test_has_chat_is_true_for_ended_direct_chat_after_rebuild(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $partner = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $target->id,
            'member_two_id' => $partner->id,
            'initiator_id' => $partner->id,
            'recipient_id' => $target->id,
            'started_at' => now()->subDay(),
            'ended_at' => now()->subHour(),
        ]);

        app(NeverChattedMembersStore::class)->rebuild();

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertTrue($card['has_chat']);
    }

    public function test_has_chat_is_true_for_ended_random_match_after_rebuild(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $partner = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $target->id,
            'member_two_id' => $partner->id,
            'started_at' => now()->subDay(),
            'ended_at' => now()->subHour(),
        ]);

        app(NeverChattedMembersStore::class)->rebuild();

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertTrue($card['has_chat']);
    }

    public function test_has_chat_is_true_when_only_direct_request_exists_after_rebuild(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        $this->giveReceivedRequests($target, 1);
        app(NeverChattedMembersStore::class)->rebuild();

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertTrue($card['has_chat']);
    }

    public function test_has_chat_stays_stale_on_cached_discovery_page_until_rebuild(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $partner = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        app(NeverChattedMembersStore::class)->rebuild();

        Sanctum::actingAs($viewer);

        $first = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $card = collect($first->json('items'))->firstWhere('id', $target->id);
        $this->assertNotNull($card);
        $this->assertFalse($card['has_chat']);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $target->id,
            'member_two_id' => $partner->id,
            'initiator_id' => $partner->id,
            'recipient_id' => $target->id,
            'started_at' => now(),
        ]);

        $reload = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $reloadedCard = collect($reload->json('items'))->firstWhere('id', $target->id);

        $this->assertNotNull($reloadedCard);
        $this->assertFalse($reloadedCard['has_chat']);

        app(NeverChattedMembersStore::class)->rebuild();

        $afterRebuild = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $rebuiltCard = collect($afterRebuild->json('items'))->firstWhere('id', $target->id);

        $this->assertNotNull($rebuiltCard);
        $this->assertTrue($rebuiltCard['has_chat']);
    }

    public function test_chat_session_id_null_without_viewer_direct_chat(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertNull($card['chat_session_id']);
    }

    public function test_chat_session_id_set_for_active_viewer_direct_chat(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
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

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertSame($session->id, $card['chat_session_id']);
    }

    public function test_chat_session_id_set_for_ended_viewer_direct_chat(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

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

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertSame($session->id, $card['chat_session_id']);
    }

    public function test_chat_session_id_null_when_only_random_match_with_viewer(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $viewer->id,
            'member_two_id' => $target->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertNull($card['chat_session_id']);
    }

    public function test_chat_session_id_refreshes_on_cached_discovery_page(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $first = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $card = collect($first->json('items'))->firstWhere('id', $target->id);
        $this->assertNotNull($card);
        $this->assertNull($card['chat_session_id']);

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

        $reload = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $reloadedCard = collect($reload->json('items'))->firstWhere('id', $target->id);

        $this->assertNotNull($reloadedCard);
        $this->assertSame($session->id, $reloadedCard['chat_session_id']);
    }

    public function test_presence_everybody_online_on_discovery_card(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Everybody->value],
        ]);

        app(UserPresenceRegistry::class)->markOnline($target->id);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertSame(OnlineStatusVisibility::Everybody->value, $card['presence']['visibility']);
        $this->assertTrue($card['presence']['is_online']);
        $this->assertNull($card['presence']['last_seen_at']);
        $this->assertNull($card['presence']['last_seen_bucket']);
        $this->assertNotNull($card['presence']['online_expires_at']);
    }

    public function test_presence_everybody_offline_exposes_last_seen_on_discovery_card(): void
    {
        Cache::flush();

        $lastActive = now()->subHours(4);

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => $lastActive,
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Everybody->value],
        ]);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertFalse($card['presence']['is_online']);
        $this->assertSame($lastActive->toIso8601String(), $card['presence']['last_seen_at']);
        $this->assertNull($card['presence']['last_seen_bucket']);
    }

    public function test_presence_nobody_redacts_online_on_discovery_card(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now()->subHours(1),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Nobody->value],
        ]);

        app(UserPresenceRegistry::class)->markOnline($target->id);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertSame(OnlineStatusVisibility::Nobody->value, $card['presence']['visibility']);
        $this->assertFalse($card['presence']['is_online']);
        $this->assertNull($card['presence']['last_seen_at']);
        $this->assertSame(LastSeenBucket::Recently->value, $card['presence']['last_seen_bucket']);
    }

    public function test_presence_refreshes_on_cached_discovery_page(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Everybody->value],
        ]);

        Sanctum::actingAs($viewer);

        $first = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $card = collect($first->json('items'))->firstWhere('id', $target->id);
        $this->assertNotNull($card);
        $this->assertFalse($card['presence']['is_online']);

        app(UserPresenceRegistry::class)->markOnline($target->id);

        $reload = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $reloadedCard = collect($reload->json('items'))->firstWhere('id', $target->id);

        $this->assertNotNull($reloadedCard);
        $this->assertTrue($reloadedCard['presence']['is_online']);
    }

    public function test_discovery_cards_include_own_tags_and_profile_texts(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
            'self_text' => 'I love hiking and quiet evenings.',
            'desired_text' => 'Looking for someone curious and kind.',
        ]);

        $catalogTag = \Tests\Support\CatalogTag::make('hiking', TagType::Lifestyle);
        \Tests\Support\CatalogTag::attachOwn($target, $catalogTag);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertSame('I love hiking and quiet evenings.', $card['self_text']);
        $this->assertSame('Looking for someone curious and kind.', $card['desired_text']);
        $this->assertArrayNotHasKey('tags', $card);
        $this->assertSame(['hiking'], collect($card['own_tags'])->pluck('name')->all());
        $this->assertSame($catalogTag->id, $card['own_tags'][0]['id']);
        $this->assertSame($catalogTag->id, $card['own_tags'][0]['tag_id']);
        $this->assertArrayNotHasKey('is_active', $card['own_tags'][0]);
    }

    public function test_liked_false_by_default_on_discovery_card(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertFalse($card['liked']);
    }

    public function test_liked_refreshes_on_cached_discovery_page_after_like(): void
    {
        Cache::flush();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);
        

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $card = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($card);
        $this->assertFalse($card['liked']);

        $this->postJson('/api/likes', ['user_id' => $target->id])->assertCreated();

        $reloadedCard = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->firstWhere('id', $target->id);

        $this->assertNotNull($reloadedCard);
        $this->assertTrue($reloadedCard['liked']);
    }

    private function giveReceivedRequests(User $target, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $sender = User::factory()->create([
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
                'gender' => Gender::Male,
            ]);

            ChatSession::query()->create([
                'product_line' => ChatProductLine::DirectRequest,
                'status' => ChatSessionStatus::Ended,
                'initiator_id' => $sender->id,
                'recipient_id' => $target->id,
                'member_one_id' => $target->id,
                'member_two_id' => $sender->id,
                'request_status' => ChatRequestStatus::Pending,
                'request_expires_at' => now()->addHours(48),
            ]);
        }
    }
}
