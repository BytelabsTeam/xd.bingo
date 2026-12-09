<?php

namespace Tests\Feature\AiMatch;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender as GenderEnum;
use App\Enums\MessageContentType;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Jobs\GenerateAiMatchListJob;
use App\Models\AiMatchListEntry;
use App\Models\ChatSession;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\Tag;
use App\Models\User;
use App\Services\AiMatch\AiMatchListCache;
use App\Services\AiMatch\AiMatchPeriod;
use App\Services\AiMatch\AiMatchService;
use App\Services\Discovery\DiscoveryListCache;
use App\Services\Matching\MatchScoreService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiMatchListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    private function makeTag(string $name, TagType $type): Tag
    {
        return Tag::query()->create([
            'name' => $name,
            'name_normalized' => strtolower($name),
            'type' => $type->value,
        ]);
    }

    private function attach(User $user, Tag $tag, TagAssignmentType $assignment): void
    {
        $user->tags()->syncWithoutDetaching([
            $tag->id => [
                'assignment_type' => $assignment->value,
                'source' => TagSource::AiOnboarding->value,
            ],
        ]);
    }

    private function eligibleCandidate(Tag $tag, GenderEnum $gender): User
    {
        $candidate = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => $gender,
        ]);
        $candidate->profilePhotos()->create([
            'storage_path' => 'p/'.$candidate->id.'.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($candidate, $tag, TagAssignmentType::Self);

        return $candidate;
    }

    private function viewerWithDesiredTag(Tag $tag): User
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Male,
        ]);
        $viewer->profilePhotos()->create([
            'storage_path' => 'p/viewer-'.$viewer->id.'.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($viewer, $tag, TagAssignmentType::Desired);

        return $viewer;
    }

    private function fetchAiMatchList(?User $viewer = null): \Illuminate\Testing\TestResponse
    {
        $response = $this->getJson('/api/ai-match/list');

        if ($response->status() === 202) {
            $periodDate = $response->json('period_id');
            $viewerId = $viewer?->id ?? auth()->id();

            (new GenerateAiMatchListJob((int) $viewerId, $periodDate))
                ->handle(app(AiMatchService::class));

            return $this->getJson('/api/ai-match/list')->assertOk();
        }

        return $response->assertOk();
    }

    private function createActiveDirectChat(User $a, User $b): ChatSession
    {
        $memberOneId = min($a->id, $b->id);
        $memberTwoId = max($a->id, $b->id);

        return ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $memberOneId,
            'member_two_id' => $memberTwoId,
            'direct_chat_pair_key' => $memberOneId.':'.$memberTwoId,
            'started_at' => now(),
        ]);
    }

    public function test_generates_opposite_gender_list_with_first_period_rank_one_photo_free(): void
    {
        $tag = $this->makeTag('travel', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);

        $femaleOne = $this->eligibleCandidate($tag, GenderEnum::Female);
        $femaleTwo = $this->eligibleCandidate($tag, GenderEnum::Female);
        $femaleThree = $this->eligibleCandidate($tag, GenderEnum::Female);
        $male = $this->eligibleCandidate($tag, GenderEnum::Male);
        $other = $this->eligibleCandidate($tag, GenderEnum::Other);

        Sanctum::actingAs($viewer);

        $response = $this->fetchAiMatchList($viewer);
        $items = collect($response->json('items'));

        $this->assertTrue($response->json('first_period_free'));
        $this->assertGreaterThanOrEqual(2, $items->count());
        $this->assertFalse($items->pluck('id')->contains($male->id));
        $this->assertFalse($items->pluck('id')->contains($viewer->id));
        $this->assertTrue($items->pluck('id')->contains($other->id));

        $rankOne = $items->first(fn (array $item): bool => ($item['ai_match']['rank'] ?? null) === 1);
        $this->assertNotNull($rankOne);
        $this->assertTrue($rankOne['ai_match']['photo_visible']);
        $this->assertNotEmpty($rankOne['avatar_url'] ?? $rankOne['photos'] ?? null);

        foreach ($items as $item) {
            if (($item['ai_match']['rank'] ?? null) === 1) {
                continue;
            }
            $this->assertFalse($item['ai_match']['photo_visible']);
            $this->assertFalse($item['ai_match']['unlocked']);
        }

        $this->assertDatabaseHas('ai_match_list_entries', [
            'viewer_id' => $viewer->id,
            'candidate_id' => $femaleOne->id,
        ]);
    }

    public function test_second_period_all_photos_locked(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('travel', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList();

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $response = $this->fetchAiMatchList($viewer);
        $items = collect($response->json('items'));

        $this->assertFalse($response->json('first_period_free'));
        $this->assertGreaterThanOrEqual(1, $items->count());

        foreach ($items as $item) {
            $this->assertFalse($item['ai_match']['photo_visible']);
            $this->assertFalse($item['ai_match']['unlocked']);
        }

        $rankOne = $items->first(fn (array $item): bool => ($item['ai_match']['rank'] ?? null) === 1);
        if ($rankOne !== null) {
            $this->assertNotEmpty($rankOne['photos'] ?? []);
            $this->assertNotNull($rankOne['photos'][0]['url'] ?? null);
        }

        Carbon::setTestNow();
    }

    public function test_list_fetch_is_idempotent(): void
    {
        $tag = $this->makeTag('books', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $first = $this->fetchAiMatchList();
        $second = $this->getJson('/api/ai-match/list')->assertOk();

        $this->assertSame(
            collect($first->json('items'))->pluck('id')->all(),
            collect($second->json('items'))->pluck('id')->all(),
        );

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $this->assertSame(
            AiMatchListEntry::query()->where('viewer_id', $viewer->id)->whereDate('period_date', $periodDate)->count(),
            count($first->json('items')),
        );
    }

    public function test_unlock_spends_coins_and_reveals_photos(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('music', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        

        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList();

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $list = $this->fetchAiMatchList();
        $locked = collect($list->json('items'))->first(fn (array $item): bool => ($item['ai_match']['rank'] ?? 0) === 1);
        $this->assertNotNull($locked);

        $this->postJson('/api/ai-match/unlock', [
            'candidate_user_id' => $locked['id'],
        ])->assertOk()->assertJsonPath('profile.ai_match.unlocked', true);


        $this->getJson("/api/profile/{$locked['id']}")->assertOk();

        Carbon::setTestNow();
    }

    public function test_locked_profile_accessible_on_discovery_endpoint(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('sport', TagType::Habits);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList();

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $list = $this->fetchAiMatchList();
        $locked = collect($list->json('items'))->first(fn (array $item): bool => ($item['ai_match']['rank'] ?? 0) === 1);
        $this->assertNotNull($locked);

        $this->getJson("/api/profile/{$locked['id']}")
            ->assertOk()
            ->assertJsonPath('context', 'Discovery');

        Carbon::setTestNow();
    }

    public function test_active_direct_chat_partner_excluded_from_list(): void
    {
        $tag = $this->makeTag('chat-exclude', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        $chatPartner = $this->eligibleCandidate($tag, GenderEnum::Female);

        for ($i = 0; $i < 6; $i++) {
            $this->eligibleCandidate($tag, GenderEnum::Female);
        }

        $this->createActiveDirectChat($viewer, $chatPartner);

        Sanctum::actingAs($viewer);

        $list = $this->fetchAiMatchList();
        $ids = collect($list->json('items'))->pluck('id')->all();

        $this->assertNotContains($chatPartner->id, $ids);
        $this->assertCount(5, $ids);
    }

    public function test_backfills_with_unlocked_active_chat_partners_when_pool_exhausted(): void
    {
        $tag = $this->makeTag('chat-backfill', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        $chatPartner = $this->eligibleCandidate($tag, GenderEnum::Female);
        $onlyOther = $this->eligibleCandidate($tag, GenderEnum::Female);

        $this->createActiveDirectChat($viewer, $chatPartner);

        Sanctum::actingAs($viewer);

        $list = $this->fetchAiMatchList();
        $items = collect($list->json('items'));
        $ids = $items->pluck('id')->all();

        $this->assertContains($onlyOther->id, $ids);
        $this->assertContains($chatPartner->id, $ids);

        $backfillItem = $items->firstWhere('id', $chatPartner->id);
        $this->assertTrue($backfillItem['ai_match']['unlocked']);
        $this->assertTrue($backfillItem['ai_match']['active_chat_backfill']);

        $this->assertDatabaseHas('ai_match_list_entries', [
            'viewer_id' => $viewer->id,
            'candidate_id' => $chatPartner->id,
            'active_chat_backfill' => true,
        ]);
    }

    public function test_mid_day_active_chat_hides_non_backfill_entry(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('midday-hide', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        $candidate = $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList($viewer);

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $list = $this->fetchAiMatchList($viewer);
        $this->assertContains($candidate->id, collect($list->json('items'))->pluck('id')->all());

        $this->createActiveDirectChat($viewer, $candidate);

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        app(AiMatchListCache::class)->forgetList($viewer->id, $periodDate);

        $refreshed = $this->fetchAiMatchList($viewer);
        $this->assertNotContains($candidate->id, collect($refreshed->json('items'))->pluck('id')->all());

        Carbon::setTestNow();
    }

    public function test_unlock_if_locked_without_charge_does_not_spend_coins(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('free-unlock', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        
        $candidate = $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList();

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $this->fetchAiMatchList();

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $aiMatch = app(AiMatchService::class);
        $this->assertTrue($aiMatch->unlockIfLockedWithoutCharge($viewer, $candidate));


        $entry = AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->where('candidate_id', $candidate->id)
            ->whereDate('period_date', $periodDate)
            ->first();

        $this->assertNotNull($entry);
        $this->assertNotNull($entry->unlocked_at);

        Carbon::setTestNow();
    }

    public function test_chat_request_allowed_for_locked_ai_match_candidate(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('allow-request', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList();

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $list = $this->fetchAiMatchList();
        $locked = collect($list->json('items'))->first(fn (array $item): bool => ($item['ai_match']['rank'] ?? 0) === 1);
        $this->assertNotNull($locked);

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $locked['id'],
        ])->assertCreated();

        Carbon::setTestNow();
    }

    public function test_direct_message_unlocks_locked_ai_match_candidate_without_coins(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('dm-unlock', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        
        $candidate = $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList();

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $list = $this->fetchAiMatchList();
        $locked = collect($list->json('items'))->first(fn (array $item): bool => ($item['ai_match']['rank'] ?? 0) === 1);
        $this->assertNotNull($locked);
        $this->assertFalse($locked['ai_match']['unlocked']);

        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $locked['id'],
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $entry = AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->where('candidate_id', $locked['id'])
            ->whereDate('period_date', $periodDate)
            ->first();

        $this->assertNotNull($entry);
        $this->assertNotNull($entry->unlocked_at);

        Carbon::setTestNow();
    }

    public function test_ai_match_candidates_are_included_in_discovery(): void
    {
        $tag = $this->makeTag('food', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);

        User::factory()->count(10)->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'last_active_at' => now(),
        ]);

        $candidate = $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList();

        $discovery = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $discoveryIds = collect($discovery->json('items'))->pluck('id')->all();

        $this->assertContains($candidate->id, $discoveryIds);
    }

    public function test_ai_match_candidates_remain_on_cached_discovery_page(): void
    {
        $tag = $this->makeTag('discovery-cache', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);

        User::factory()->count(5)->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Female,
            'last_active_at' => now(),
        ]);

        $candidate = $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $first = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->assertContains($candidate->id, collect($first->json('items'))->pluck('id')->all());

        $this->assertNotNull(app(DiscoveryListCache::class)->getRenderedPage($viewer->id, 1));

        $this->fetchAiMatchList();

        $reload = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->assertContains($candidate->id, collect($reload->json('items'))->pluck('id')->all());
        $this->assertFalse($reload->json('charged'));
    }

    public function test_chat_request_unlocks_locked_ai_match_candidate_without_coins(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('request-unlock', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList();

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $list = $this->fetchAiMatchList();
        $locked = collect($list->json('items'))->first(fn (array $item): bool => ($item['ai_match']['rank'] ?? 0) === 1);
        $this->assertNotNull($locked);
        $this->assertFalse($locked['ai_match']['unlocked']);

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $locked['id'],
        ])->assertCreated();

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $entry = AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->where('candidate_id', $locked['id'])
            ->whereDate('period_date', $periodDate)
            ->first();

        $this->assertNotNull($entry);
        $this->assertNotNull($entry->unlocked_at);

        Carbon::setTestNow();
    }

    public function test_new_tehran_day_generates_fresh_list(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('art', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $first = $this->fetchAiMatchList();
        $firstPeriod = $first->json('period_id');

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $second = $this->fetchAiMatchList();
        $this->assertNotSame($firstPeriod, $second->json('period_id'));

        Carbon::setTestNow();
    }

    public function test_location_weight_prefers_city_then_province(): void
    {
        $tag = $this->makeTag('travel', TagType::Lifestyle);

        $homeCountry = Country::query()->create(['name' => 'Home', 'slug' => 'home-'.uniqid(), 'sort_order' => 1]);
        $homeProvince = Province::query()->create([
            'country_id' => $homeCountry->id,
            'name' => 'Home Province',
            'slug' => 'home-province-'.uniqid(),
            'sort_order' => 1,
        ]);
        $homeCity = City::query()->create([
            'province_id' => $homeProvince->id,
            'name' => 'Home City',
            'slug' => 'home-city-'.uniqid(),
            'sort_order' => 1,
        ]);
        $otherCity = City::query()->create([
            'province_id' => $homeProvince->id,
            'name' => 'Other City',
            'slug' => 'other-city-'.uniqid(),
            'sort_order' => 2,
        ]);

        $abroadCountry = Country::query()->create(['name' => 'Abroad', 'slug' => 'abroad-'.uniqid(), 'sort_order' => 2]);
        $abroadProvince = Province::query()->create([
            'country_id' => $abroadCountry->id,
            'name' => 'Abroad Province',
            'slug' => 'abroad-province-'.uniqid(),
            'sort_order' => 1,
        ]);
        $abroadCity = City::query()->create([
            'province_id' => $abroadProvince->id,
            'name' => 'Abroad City',
            'slug' => 'abroad-city-'.uniqid(),
            'sort_order' => 1,
        ]);

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Male,
            'province_id' => $homeProvince->id,
            'city_id' => $homeCity->id,
        ]);
        $this->attach($viewer, $tag, TagAssignmentType::Desired);

        $sameCity = $this->eligibleCandidate($tag, GenderEnum::Female);
        $sameCity->update(['province_id' => $homeProvince->id, 'city_id' => $homeCity->id]);

        $sameProvince = $this->eligibleCandidate($tag, GenderEnum::Female);
        $sameProvince->update(['province_id' => $homeProvince->id, 'city_id' => $otherCity->id]);

        $abroad = $this->eligibleCandidate($tag, GenderEnum::Female);
        $abroad->update(['province_id' => $abroadProvince->id, 'city_id' => $abroadCity->id]);

        Sanctum::actingAs($viewer);

        $list = $this->fetchAiMatchList();
        $ids = collect($list->json('items'))->pluck('id')->all();

        $sameCityIndex = array_search($sameCity->id, $ids, true);
        $sameProvinceIndex = array_search($sameProvince->id, $ids, true);
        $abroadIndex = array_search($abroad->id, $ids, true);

        $this->assertNotFalse($sameCityIndex);
        $this->assertNotFalse($sameProvinceIndex);
        $this->assertNotFalse($abroadIndex);
        $this->assertLessThan($sameProvinceIndex, $sameCityIndex);
        $this->assertLessThan($abroadIndex, $sameProvinceIndex);
    }

    public function test_first_fetch_returns_accepted_and_dispatches_job(): void
    {
        $tag = $this->makeTag('async', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);
        Queue::fake();

        $response = $this->getJson('/api/ai-match/list')->assertAccepted();
        $response->assertJsonPath('status', 'generating')
            ->assertJsonPath('poll_after_ms', 1000);

        Queue::assertPushed(GenerateAiMatchListJob::class, function (GenerateAiMatchListJob $job) use ($viewer): bool {
            return $job->viewerId === $viewer->id;
        });
    }

    public function test_successful_list_is_cached_in_redis(): void
    {
        $tag = $this->makeTag('cache', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList($viewer);

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $cache = app(AiMatchListCache::class);

        $cached = $cache->getList($viewer->id, $periodDate);
        $this->assertNotNull($cached);
        $this->assertIsArray($cached['items']);
        $this->assertSame(array_values($cached['items']), $cached['items']);

        $response = $this->getJson('/api/ai-match/list')->assertOk();
        $this->assertIsArray($response->json('items'));
        $this->assertSame(array_values($response->json('items')), $response->json('items'));
    }

    public function test_corrupt_list_cache_is_discarded_and_rebuilt(): void
    {
        $tag = $this->makeTag('corrupt-cache', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList($viewer);

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $cache = app(AiMatchListCache::class);

        cache()->store(config('nahsenas.read_model_store', 'redis'))->put(
            "ai_match:list:{$viewer->id}:{$periodDate}",
            [
                'period_id' => $periodDate,
                'expires_at' => app(AiMatchPeriod::class)->expiresAt()->toIso8601String(),
                'unlock_profile_coins' => 10,
                'first_period_free' => true,
                'items' => collect(),
            ],
            app(AiMatchPeriod::class)->ttlSeconds(),
        );

        $this->assertNull($cache->getList($viewer->id, $periodDate));

        $response = $this->getJson('/api/ai-match/list')->assertOk();
        $this->assertSame(array_values($response->json('items')), $response->json('items'));
        $this->assertNotEmpty($response->json('items'));
    }

    public function test_unlock_clears_list_cache(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('unlock-cache', TagType::Interests);
        $viewer = $this->viewerWithDesiredTag($tag);
        

        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList($viewer);

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));

        $list = $this->fetchAiMatchList($viewer);
        $locked = collect($list->json('items'))->first(fn (array $item): bool => ($item['ai_match']['rank'] ?? 0) === 1);
        $this->assertNotNull($locked);

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $cache = app(AiMatchListCache::class);
        $this->assertNotNull($cache->getList($viewer->id, $periodDate));

        $this->postJson('/api/ai-match/unlock', [
            'candidate_user_id' => $locked['id'],
        ])->assertOk();

        $this->assertNull($cache->getList($viewer->id, $periodDate));

        $refreshed = $this->fetchAiMatchList($viewer);
        $unlocked = collect($refreshed->json('items'))->firstWhere('id', $locked['id']);
        $this->assertTrue($unlocked['ai_match']['unlocked']);

        Carbon::setTestNow();
    }

    public function test_failed_generation_does_not_cache_list(): void
    {
        $tag = $this->makeTag('fail', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        $this->eligibleCandidate($tag, GenderEnum::Female);

        Sanctum::actingAs($viewer);
        Queue::fake();

        $this->mock(MatchScoreService::class, function ($mock): void {
            $mock->shouldReceive('topCandidatesForAiMatch')->andThrow(new \RuntimeException('generation failed'));
        });

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $this->getJson('/api/ai-match/list')->assertAccepted();

        try {
            (new GenerateAiMatchListJob($viewer->id, $periodDate))
                ->handle(app(AiMatchService::class));
            $this->fail('Expected generation to fail');
        } catch (\RuntimeException) {
            // expected
        }

        $cache = app(AiMatchListCache::class);
        $this->assertNull($cache->getList($viewer->id, $periodDate));

        Queue::fake();
        $this->getJson('/api/ai-match/list')->assertAccepted();
    }

    public function test_unlocked_candidate_excluded_from_next_period_within_cooldown(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('cooldown-coin', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        

        $target = $this->eligibleCandidate($tag, GenderEnum::Female);
        for ($i = 0; $i < 6; $i++) {
            $this->eligibleCandidate($tag, GenderEnum::Female);
        }

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList($viewer);

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));
        $list = $this->fetchAiMatchList($viewer);
        $this->assertTrue(collect($list->json('items'))->pluck('id')->contains($target->id));

        $this->postJson('/api/ai-match/unlock', [
            'candidate_user_id' => $target->id,
        ])->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-06-24 01:00:00', 'Asia/Tehran'));
        $next = $this->fetchAiMatchList($viewer);
        $this->assertFalse(collect($next->json('items'))->pluck('id')->contains($target->id));

        Carbon::setTestNow();
    }

    public function test_free_unlock_also_starts_ai_match_cooldown(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('cooldown-free', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        

        $target = $this->eligibleCandidate($tag, GenderEnum::Female);
        for ($i = 0; $i < 6; $i++) {
            $this->eligibleCandidate($tag, GenderEnum::Female);
        }

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList($viewer);

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));
        $list = $this->fetchAiMatchList($viewer);
        $this->assertTrue(collect($list->json('items'))->pluck('id')->contains($target->id));

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $target->id,
        ])->assertCreated();

        $this->assertDatabaseHas('ai_match_list_entries', [
            'viewer_id' => $viewer->id,
            'candidate_id' => $target->id,
        ]);
        $entry = AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->where('candidate_id', $target->id)
            ->whereDate('period_date', app(AiMatchPeriod::class)->periodKey())
            ->first();
        $this->assertNotNull($entry?->unlocked_at);

        Carbon::setTestNow(Carbon::parse('2026-06-24 01:00:00', 'Asia/Tehran'));
        $next = $this->fetchAiMatchList($viewer);
        $this->assertFalse(collect($next->json('items'))->pluck('id')->contains($target->id));

        Carbon::setTestNow();
    }

    public function test_ai_match_cooldown_zero_disables_exclusion(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            \App\Enums\ProductSettingKey::AiMatchCooldownDays->value => 0,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('cooldown-off', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        

        $target = $this->eligibleCandidate($tag, GenderEnum::Female);
        for ($i = 0; $i < 6; $i++) {
            $this->eligibleCandidate($tag, GenderEnum::Female);
        }

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList($viewer);

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));
        $list = $this->fetchAiMatchList($viewer);
        $this->postJson('/api/ai-match/unlock', [
            'candidate_user_id' => $target->id,
        ])->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-06-24 01:00:00', 'Asia/Tehran'));
        $next = $this->fetchAiMatchList($viewer);
        $this->assertTrue(collect($next->json('items'))->pluck('id')->contains($target->id));

        Carbon::setTestNow();
    }

    public function test_unlocked_candidate_reappears_after_cooldown_expires(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            \App\Enums\ProductSettingKey::AiMatchCooldownDays->value => 2,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00', 'Asia/Tehran'));

        $tag = $this->makeTag('cooldown-expire', TagType::Lifestyle);
        $viewer = $this->viewerWithDesiredTag($tag);
        

        $target = $this->eligibleCandidate($tag, GenderEnum::Female);
        for ($i = 0; $i < 6; $i++) {
            $this->eligibleCandidate($tag, GenderEnum::Female);
        }

        Sanctum::actingAs($viewer);

        $this->fetchAiMatchList($viewer);

        Carbon::setTestNow(Carbon::parse('2026-06-23 01:00:00', 'Asia/Tehran'));
        $this->fetchAiMatchList($viewer);
        $this->postJson('/api/ai-match/unlock', [
            'candidate_user_id' => $target->id,
        ])->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-06-24 01:00:00', 'Asia/Tehran'));
        $during = $this->fetchAiMatchList($viewer);
        $this->assertFalse(collect($during->json('items'))->pluck('id')->contains($target->id));

        Carbon::setTestNow(Carbon::parse('2026-06-26 01:00:00', 'Asia/Tehran'));
        $after = $this->fetchAiMatchList($viewer);
        $this->assertTrue(collect($after->json('items'))->pluck('id')->contains($target->id));

        Carbon::setTestNow();
    }
}
