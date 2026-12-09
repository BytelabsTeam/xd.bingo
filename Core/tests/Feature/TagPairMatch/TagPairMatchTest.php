<?php

namespace Tests\Feature\TagPairMatch;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\ProductSetting;
use App\Models\Tag;
use App\Models\TagPairMatchRun;
use App\Models\User;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\EnsuresPrimaryFace;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class TagPairMatchTest extends TestCase
{
    use EnsuresPrimaryFace;
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        // Feature-flow tests need enough subscription runs; matrix quotas are covered separately.
        $this->allowPlanFeature(
            PlanFeatureKey::TagPairMatch,
            PlanAccess::Quota,
            50,
            PlanQuotaPeriod::Subscription,
        );
    }

    private function makeTag(string $name): Tag
    {
        return Tag::query()->create([
            'name' => $name,
            'name_normalized' => strtolower($name),
            'type' => TagType::Personality->value,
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

    private function makeSeeker(int $balance = 100): User
    {
        $seeker = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        return $this->ensurePrimaryFace($seeker);
    }

    private function makeMutualMatch(User $seeker, Tag $desiredTag, Tag $selfTag): User
    {
        $candidate = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'display_name' => 'Match Partner',
            'self_text' => 'آدم اجتماعی و خونگرمه.',
            'desired_text' => 'دنبال کسی اهل گفتگو است.',
        ]);
        $candidate->profilePhotos()->create([
            'storage_path' => 'p/'.$candidate->id.'.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($candidate, $desiredTag, TagAssignmentType::Self);
        $this->attach($candidate, $selfTag, TagAssignmentType::Desired);

        return $candidate;
    }

    private function makeOneWayMatch(User $seeker, Tag $desiredTag): User
    {
        $otherDesired = $this->makeTag('other-desired-'.uniqid());
        $candidate = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'display_name' => 'One Way Partner',
            'self_text' => 'یک‌طرفه.',
            'desired_text' => 'چیز دیگری می‌خواهد.',
        ]);
        $candidate->profilePhotos()->create([
            'storage_path' => 'p/'.$candidate->id.'.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($candidate, $desiredTag, TagAssignmentType::Self);
        $this->attach($candidate, $otherDesired, TagAssignmentType::Desired);

        return $candidate;
    }

    private function wireMutualTags(User $seeker): array
    {
        $desired = $this->makeTag('desired-'.uniqid());
        $self = $this->makeTag('self-'.uniqid());
        $this->attach($seeker, $desired, TagAssignmentType::Desired);
        $this->attach($seeker, $self, TagAssignmentType::Self);

        return [$desired, $self];
    }

    public function test_meta_returns_plan_quota_remaining(): void
    {
        $this->allowPlanFeature(
            PlanFeatureKey::TagPairMatch,
            PlanAccess::Quota,
            2,
            PlanQuotaPeriod::Subscription,
        );

        $seeker = $this->makeSeeker();
        Sanctum::actingAs($seeker);

        $this->getJson('/api/tag-pair-match/meta')
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('quota_limit', 2)
            ->assertJsonPath('remaining', 2);
    }

    public function test_find_returns_match_and_reel_and_consumes_plan_quota(): void
    {
        $this->allowPlanFeature(
            PlanFeatureKey::TagPairMatch,
            PlanAccess::Quota,
            2,
            PlanQuotaPeriod::Subscription,
        );

        $seeker = $this->makeSeeker(balance: 5);
        [$desired, $self] = $this->wireMutualTags($seeker);
        $partner = $this->makeMutualMatch($seeker, $desired, $self);

        Sanctum::actingAs($seeker);

        $response = $this->postJson('/api/tag-pair-match/find');

        $response->assertOk()
            ->assertJsonPath('match.user_id', $partner->id)
            ->assertJsonPath('match.self_text', 'آدم اجتماعی و خونگرمه.')
            ->assertJsonPath('match.desired_text', 'دنبال کسی اهل گفتگو است.')
            ->assertJsonPath('remaining', 1)
            ->assertJsonPath('quota_limit', 2);

        $reel = $response->json('reel');
        $this->assertIsArray($reel);
        $this->assertNotEmpty($reel);
        $this->assertSame($partner->id, end($reel)['user_id']);
        $this->assertArrayNotHasKey('self_text', end($reel));
        $this->assertNotEmpty($response->json('match.photo_url'));
        $this->assertStringContainsString('/storage/', (string) $response->json('match.photo_url'));

        $this->assertSame(1, TagPairMatchRun::query()->where('seeker_id', $seeker->id)->count());
    }

    public function test_find_returns_429_when_plan_quota_exhausted(): void
    {
        $this->allowPlanFeature(
            PlanFeatureKey::TagPairMatch,
            PlanAccess::Quota,
            1,
            PlanQuotaPeriod::Subscription,
        );

        $seeker = $this->makeSeeker(balance: 50);
        [$desired, $self] = $this->wireMutualTags($seeker);
        $first = $this->makeMutualMatch($seeker, $desired, $self);
        $second = $this->makeMutualMatch($seeker, $desired, $self);

        Sanctum::actingAs($seeker);

        $firstResponse = $this->postJson('/api/tag-pair-match/find');
        $firstResponse->assertOk();
        $firstMatchedId = (int) $firstResponse->json('match.user_id');
        $this->assertContains($firstMatchedId, [$first->id, $second->id]);
        $firstResponse->assertJsonPath('remaining', 0);

        $this->postJson('/api/tag-pair-match/find')
            ->assertStatus(429)
            ->assertJsonPath('code', ApiErrorCode::PlanQuotaExceeded->value);

        $this->assertSame(1, TagPairMatchRun::query()->where('seeker_id', $seeker->id)->count());
    }

    public function test_find_picks_winner_from_top_mutual_pool_not_always_best(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::TagPairMatchFreeUses->value],
            ['value' => ['v' => 10], 'updated_at' => now()],
        );

        $seeker = $this->makeSeeker();
        [$desired, $self] = $this->wireMutualTags($seeker);

        $partners = [];
        for ($i = 0; $i < 6; $i++) {
            $partners[] = $this->makeMutualMatch($seeker, $desired, $self);
        }
        $partnerIds = array_map(static fn (User $u): int => $u->id, $partners);

        Sanctum::actingAs($seeker);

        $seen = [];
        for ($i = 0; $i < 6; $i++) {
            $response = $this->postJson('/api/tag-pair-match/find');
            $response->assertOk();
            $matchedId = (int) $response->json('match.user_id');
            $this->assertContains($matchedId, $partnerIds);
            $this->assertArrayNotHasKey($matchedId, $seen);
            $seen[$matchedId] = true;
        }

        $this->assertCount(6, $seen);
    }

    public function test_find_returns_402_when_paid_and_insufficient_balance(): void
    {
        $this->markTestSkipped('Tag pair is plan-gated, not coin-priced.');

        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::TagPairMatchFreeUses->value],
            ['value' => ['v' => 0], 'updated_at' => now()],
        );
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::TagPairMatchRunCoins->value],
            ['value' => ['v' => 20], 'updated_at' => now()],
        );

        $seeker = $this->makeSeeker(balance: 5);
        [$desired, $self] = $this->wireMutualTags($seeker);
        $this->makeMutualMatch($seeker, $desired, $self);

        Sanctum::actingAs($seeker);

        $this->postJson('/api/tag-pair-match/find')
            ->assertStatus(402)
            ->assertJsonPath('code', ApiErrorCode::WalletInsufficientBalance->value);

        $this->assertSame(0, TagPairMatchRun::query()->where('seeker_id', $seeker->id)->count());
    }

    public function test_find_falls_back_to_one_way_when_mutual_exhausted(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::TagPairMatchFreeUses->value],
            ['value' => ['v' => 5], 'updated_at' => now()],
        );

        $seeker = $this->makeSeeker();
        [$desired, $self] = $this->wireMutualTags($seeker);
        $mutual = $this->makeMutualMatch($seeker, $desired, $self);
        $oneWay = $this->makeOneWayMatch($seeker, $desired);

        Sanctum::actingAs($seeker);

        $first = $this->postJson('/api/tag-pair-match/find')->assertOk();
        $this->assertSame($mutual->id, (int) $first->json('match.user_id'));

        $second = $this->postJson('/api/tag-pair-match/find')->assertOk();
        $this->assertSame($oneWay->id, (int) $second->json('match.user_id'));
    }

    public function test_find_without_mutual_match_does_not_consume_quota(): void
    {
        $seeker = $this->makeSeeker();
        $desired = $this->makeTag('lonely-desired');
        $self = $this->makeTag('lonely-self');
        $this->attach($seeker, $desired, TagAssignmentType::Desired);
        $this->attach($seeker, $self, TagAssignmentType::Self);

        Sanctum::actingAs($seeker);

        $this->postJson('/api/tag-pair-match/find')
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::TagPairMatchNoneFound->value);

        $this->assertSame(0, TagPairMatchRun::query()->where('seeker_id', $seeker->id)->count());

        $this->getJson('/api/tag-pair-match/meta')
            ->assertOk()
            ->assertJsonPath('enabled', true);
    }

    public function test_feature_disabled_blocks_meta(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::FeaturesEnabled->value],
            [
                'value' => ['v' => array_merge(ProductFeature::defaults(), [
                    ProductFeature::TagPairMatch->value => false,
                ])],
                'updated_at' => now(),
            ],
        );

        $seeker = $this->makeSeeker();
        Sanctum::actingAs($seeker);

        $this->getJson('/api/tag-pair-match/meta')
            ->assertStatus(503)
            ->assertJsonPath('code', ApiErrorCode::FeatureDisabled->value)
            ->assertJsonPath('params.feature', ProductFeature::TagPairMatch->value);
    }

    public function test_spend_quote_for_tag_pair_match_run(): void
    {
        $seeker = $this->makeSeeker();
        Sanctum::actingAs($seeker);

        $this->getJson('/api/wallet/spend-quote?reason=TagPairMatchRun')
            ->assertNotFound();
    }

    public function test_compatibility_generates_and_caches_text(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::OpenAiApiToken->value],
            ['value' => ['v' => 'test-token'], 'updated_at' => now()],
        );

        \Illuminate\Support\Facades\Http::fake([
            '*/chat/completions' => \Illuminate\Support\Facades\Http::response([
                'choices' => [[
                    'message' => [
                        'content' => 'این فرد برای تو مناسبه چون علایق مشترکتون زیاده و او هم می‌تونه تو رو دوست داشته باشه.',
                    ],
                ]],
            ], 200),
        ]);

        $seeker = $this->makeSeeker();
        $seeker->forceFill([
            'display_name' => 'Seeker',
            'self_text' => 'آدم آروم و اهل کتاب.',
            'desired_text' => 'دنبال کسی خونگرم.',
        ])->save();
        [$desired, $self] = $this->wireMutualTags($seeker);
        $partner = $this->makeMutualMatch($seeker, $desired, $self);

        Sanctum::actingAs($seeker);

        $find = $this->postJson('/api/tag-pair-match/find')->assertOk();
        $runId = (int) $find->json('run_id');

        $this->withHeader('Accept-Language', 'fa')
            ->postJson("/api/tag-pair-match/runs/{$runId}/compatibility")
            ->assertOk()
            ->assertJsonPath('run_id', $runId)
            ->assertJsonPath(
                'text',
                'این فرد برای تو مناسبه چون علایق مشترکتون زیاده و او هم می‌تونه تو رو دوست داشته باشه.',
            );

        $this->assertSame(
            'این فرد برای تو مناسبه چون علایق مشترکتون زیاده و او هم می‌تونه تو رو دوست داشته باشه.',
            TagPairMatchRun::query()->whereKey($runId)->value('compatibility_text'),
        );

        \Illuminate\Support\Facades\Http::fake([
            '*/chat/completions' => \Illuminate\Support\Facades\Http::response([
                'choices' => [['message' => ['content' => 'should not be used']]],
            ], 200),
        ]);

        $this->postJson("/api/tag-pair-match/runs/{$runId}/compatibility")
            ->assertOk()
            ->assertJsonPath(
                'text',
                'این فرد برای تو مناسبه چون علایق مشترکتون زیاده و او هم می‌تونه تو رو دوست داشته باشه.',
            );

        $this->assertSame($partner->id, (int) TagPairMatchRun::query()->whereKey($runId)->value('matched_user_id'));
    }

    public function test_compatibility_forbidden_for_other_user(): void
    {
        $seeker = $this->makeSeeker();
        [$desired, $self] = $this->wireMutualTags($seeker);
        $this->makeMutualMatch($seeker, $desired, $self);

        Sanctum::actingAs($seeker);
        $runId = (int) $this->postJson('/api/tag-pair-match/find')->assertOk()->json('run_id');

        $other = $this->makeSeeker();
        Sanctum::actingAs($other);

        $this->postJson("/api/tag-pair-match/runs/{$runId}/compatibility")
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::TagPairMatchRunNotFound->value);
    }

    public function test_compatibility_falls_back_without_openai_token(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::OpenAiApiToken->value],
            ['value' => ['v' => ''], 'updated_at' => now()],
        );

        $seeker = $this->makeSeeker();
        $seeker->forceFill(['display_name' => 'Seeker'])->save();
        [$desired, $self] = $this->wireMutualTags($seeker);
        $this->makeMutualMatch($seeker, $desired, $self);

        Sanctum::actingAs($seeker);
        $runId = (int) $this->postJson('/api/tag-pair-match/find')->assertOk()->json('run_id');

        $response = $this->withHeader('Accept-Language', 'fa')
            ->postJson("/api/tag-pair-match/runs/{$runId}/compatibility")
            ->assertOk();
        $text = (string) $response->json('text');

        $this->assertNotSame('', trim($text));
        $this->assertStringContainsString('مناسب', $text);
    }
}
