<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Http\Resources\TagResource;
use App\Jobs\TranslateTagJob;
use App\Models\AiOnboardingSession;
use App\Models\City;
use App\Models\Country;
use App\Models\OnboardingMatchPreviewImpression;
use App\Models\Province;
use App\Models\Tag;
use App\Models\User;
use App\Services\Tags\TagAssignmentService;
use App\Services\Tags\TagService;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingMatchPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
        Storage::fake('public');
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    private function seedCandidate(
        string $name,
        Gender $gender = Gender::Female,
        array $overrides = [],
    ): User {
        $candidate = User::factory()->create(array_merge([
            'display_name' => $name,
            'onboarding_completed' => true,
            'gender' => $gender,
            'has_face_in_profile' => true,
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'birth_date' => now()->subYears(25)->toDateString(),
        ], $overrides));
        $candidate->profilePhotos()->create([
            'storage_path' => "p/{$name}.jpg",
            'is_primary' => true,
            'face_detected' => true,
        ]);

        return $candidate;
    }

    /**
     * @return array{0: Country, 1: Province, 2: City, 3: City}
     */
    private function seedTwoCities(): array
    {
        $country = Country::query()->create(['name' => 'IR', 'slug' => 'ir-'.uniqid(), 'sort_order' => 1]);
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'Tehran',
            'slug' => 'teh-'.uniqid(),
            'sort_order' => 1,
        ]);
        $cityA = City::query()->create([
            'province_id' => $province->id,
            'name' => 'City A',
            'slug' => 'city-a-'.uniqid(),
            'sort_order' => 1,
        ]);
        $cityB = City::query()->create([
            'province_id' => $province->id,
            'name' => 'City B',
            'slug' => 'city-b-'.uniqid(),
            'sort_order' => 2,
        ]);

        return [$country, $province, $cityA, $cityB];
    }

    private function enterMatchPreview(User $user): array
    {
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update(['hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress()]);

        return $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])->assertOk()->json();
    }

    public function test_status_surfaces_random_candidates_without_match_score(): void
    {
        $this->seedCandidate('کاندید الف');
        $this->seedCandidate('کاندید ب');
        $this->seedCandidate('کاندید ج');

        $user = User::factory()->create(['display_name' => 'متین', 'gender' => Gender::Male]);
        AiOnboardingTestSupport::fulfillRequirements($user);

        $status = $this->enterMatchPreview($user);

        $this->assertNotNull($status['match_preview'] ?? null);
        $candidates = $status['match_preview']['candidates'];
        $this->assertCount(3, $candidates);
        $this->assertFalse(collect($candidates)->pluck('id')->contains($user->id));
        $this->assertArrayNotHasKey('match_score', $candidates[0]);
        $this->assertSame('match_preview', $status['conversation_phase']);
        $this->assertSame(3, OnboardingMatchPreviewImpression::query()->count());
    }

    public function test_feedback_requires_all_candidates_and_unblocks_completion(): void
    {
        $this->seedCandidate('کاندید الف');
        $this->seedCandidate('کاندید ب');
        $this->seedCandidate('کاندید ج');

        $user = User::factory()->create(['display_name' => 'متین', 'gender' => Gender::Male]);
        AiOnboardingTestSupport::fulfillRequirements($user);

        $status = $this->enterMatchPreview($user);
        $candidates = collect($status['match_preview']['candidates']);
        $this->assertCount(3, $candidates);

        $this->postJson('/api/ai-onboarding/match-feedback', [
            'candidate_id' => $candidates[0]['id'],
            'liked' => true,
            'reason' => 'آدم آرومیه و اهل سفره',
        ], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('match_preview.feedback.completed', false);

        $this->postJson('/api/ai-onboarding/match-feedback', [
            'candidate_id' => $candidates[1]['id'],
            'liked' => false,
        ], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('match_preview.feedback.completed', false);

        $this->postJson('/api/ai-onboarding/match-feedback', [
            'candidate_id' => $candidates[2]['id'],
            'liked' => true,
        ], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('match_preview.feedback.completed', true);

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertTrue(($session->match_feedback['completed'] ?? false));

        $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])->assertOk();
        $this->postJson('/api/ai-onboarding/complete', [], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('onboarding_completed', true);
    }

    public function test_includes_at_least_one_same_city_candidate_when_city_pool_exists(): void
    {
        [, $province, $cityA, $cityB] = $this->seedTwoCities();

        $sameCity = $this->seedCandidate('هم‌شهری', Gender::Female, [
            'province_id' => $province->id,
            'city_id' => $cityA->id,
        ]);
        $this->seedCandidate('شهر دیگر ۱', Gender::Female, [
            'province_id' => $province->id,
            'city_id' => $cityB->id,
        ]);
        $this->seedCandidate('شهر دیگر ۲', Gender::Female, [
            'province_id' => $province->id,
            'city_id' => $cityB->id,
        ]);

        $user = User::factory()->create([
            'display_name' => 'متین',
            'gender' => Gender::Male,
            'province_id' => $province->id,
            'city_id' => $cityA->id,
        ]);
        AiOnboardingTestSupport::fulfillRequirements($user);

        $status = $this->enterMatchPreview($user);
        $ids = collect($status['match_preview']['candidates'])->pluck('id');

        $this->assertTrue($ids->contains($sameCity->id));
    }

    public function test_excludes_admin_inactive_same_gender_and_out_of_age_range(): void
    {
        $eligible = $this->seedCandidate('واجد');
        $this->seedCandidate('واجد۲');
        $this->seedCandidate('واجد۳');

        $admin = $this->seedCandidate('ادمین', Gender::Female, ['is_admin' => true]);
        $suspended = $this->seedCandidate('معلق', Gender::Female, [
            'account_status' => AccountStatus::Suspended,
        ]);
        $sameGender = $this->seedCandidate('هم‌جنس', Gender::Male);
        $tooYoung = $this->seedCandidate('جوان', Gender::Female, [
            'birth_date' => now()->subYears(15)->toDateString(),
        ]);
        $tooOld = $this->seedCandidate('پیر', Gender::Female, [
            'birth_date' => now()->subYears(81)->toDateString(),
        ]);

        $user = User::factory()->create(['display_name' => 'متین', 'gender' => Gender::Male]);
        AiOnboardingTestSupport::fulfillRequirements($user);

        $status = $this->enterMatchPreview($user);
        $ids = collect($status['match_preview']['candidates'])->pluck('id');

        $this->assertTrue($ids->contains($eligible->id));
        $this->assertFalse($ids->contains($admin->id));
        $this->assertFalse($ids->contains($suspended->id));
        $this->assertFalse($ids->contains($sameGender->id));
        $this->assertFalse($ids->contains($tooYoung->id));
        $this->assertFalse($ids->contains($tooOld->id));
    }

    public function test_falls_back_to_global_random_when_no_city_candidates(): void
    {
        [, $province, $cityA, $cityB] = $this->seedTwoCities();

        $remoteA = $this->seedCandidate('دور ۱', Gender::Female, [
            'province_id' => $province->id,
            'city_id' => $cityB->id,
        ]);
        $remoteB = $this->seedCandidate('دور ۲', Gender::Female, [
            'province_id' => $province->id,
            'city_id' => $cityB->id,
        ]);
        $remoteC = $this->seedCandidate('دور ۳', Gender::Female, [
            'province_id' => $province->id,
            'city_id' => $cityB->id,
        ]);

        $user = User::factory()->create([
            'display_name' => 'متین',
            'gender' => Gender::Male,
            'province_id' => $province->id,
            'city_id' => $cityA->id,
        ]);
        AiOnboardingTestSupport::fulfillRequirements($user);

        $status = $this->enterMatchPreview($user);
        $ids = collect($status['match_preview']['candidates'])->pluck('id')->sort()->values()->all();

        $this->assertCount(3, $ids);
        $this->assertSame(
            collect([$remoteA->id, $remoteB->id, $remoteC->id])->sort()->values()->all(),
            $ids,
        );
    }

    public function test_like_does_not_immediately_add_candidate_self_tags_as_desired(): void
    {
        $candidate = $this->seedCandidate('کاندید الف');
        $extra = Tag::query()->firstOrCreate(
            ['name_normalized' => strtolower('اهل کوهنوردی'), 'type' => TagType::Lifestyle->value],
            ['name' => 'اهل کوهنوردی'],
        );
        $candidate->tags()->syncWithoutDetaching([
            $extra->id => ['assignment_type' => TagAssignmentType::Self->value, 'source' => TagSource::AiOnboarding->value],
        ]);

        $this->seedCandidate('کاندید ب');
        $this->seedCandidate('کاندید ج');

        $user = User::factory()->create(['display_name' => 'متین', 'gender' => Gender::Male]);
        AiOnboardingTestSupport::fulfillRequirements($user);

        $status = $this->enterMatchPreview($user);
        $candidateIds = collect($status['match_preview']['candidates'])->pluck('id');
        $this->assertTrue($candidateIds->contains($candidate->id));

        $this->postJson('/api/ai-onboarding/match-feedback', [
            'candidate_id' => $candidate->id,
            'liked' => true,
            'reason' => 'اهل کوه بود',
        ], ['Accept-Language' => 'fa'])->assertOk();

        $user->refresh();
        $this->assertFalse(
            $user->tags()
                ->wherePivot('assignment_type', TagAssignmentType::Desired->value)
                ->where('tags.id', $extra->id)
                ->exists(),
        );

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $entries = $session->match_feedback['entries'] ?? [];
        $this->assertTrue(collect($entries)->contains(
            fn (array $e): bool => (int) ($e['candidate_id'] ?? 0) === $candidate->id
                && ($e['liked'] ?? false) === true
                && ($e['reason'] ?? '') === 'اهل کوه بود',
        ));
    }

    public function test_dislike_does_not_immediately_remove_candidate_self_tags_from_desired(): void
    {
        $candidate = $this->seedCandidate('کاندید الف');
        $this->seedCandidate('کاندید ب');
        $this->seedCandidate('کاندید ج');

        $user = User::factory()->create(['display_name' => 'متین', 'gender' => Gender::Male]);
        AiOnboardingTestSupport::fulfillRequirements($user);

        $travel = Tag::query()->firstOrCreate(
            ['name_normalized' => strtolower('اهل سفر'), 'type' => TagType::Lifestyle->value],
            ['name' => 'اهل سفر'],
        );
        $user->tags()->syncWithoutDetaching([
            $travel->id => ['assignment_type' => TagAssignmentType::Desired->value, 'source' => TagSource::AiOnboarding->value],
        ]);

        $this->enterMatchPreview($user);

        $this->postJson('/api/ai-onboarding/match-feedback', [
            'candidate_id' => $candidate->id,
            'liked' => false,
            'reason' => 'سفر زیاد',
        ], ['Accept-Language' => 'fa'])->assertOk();

        $user->refresh();
        $this->assertTrue(
            $user->tags()
                ->wherePivot('assignment_type', TagAssignmentType::Desired->value)
                ->where('tags.id', $travel->id)
                ->exists(),
        );
    }

    public function test_cross_topic_tag_gets_cross_topic_source(): void
    {
        $user = User::factory()->create();
        Tag::query()->create([
            'name' => 'اهل ورزش',
            'name_normalized' => mb_strtolower('اهل ورزش'),
            'type' => TagType::Habits,
            'is_active' => true,
        ]);
        $assignments = app(TagAssignmentService::class);

        $assignments->assignFromPayloads(
            $user,
            [[
                'name' => 'اهل ورزش',
                'type' => TagType::Habits->value,
                'assignment_type' => TagAssignmentType::Self->value,
                'cross_topic' => true,
            ]],
            TagSource::AiOnboarding,
            TagAssignmentType::Self,
        );

        $pivot = $user->tags()->first()->pivot;
        $this->assertSame(TagSource::AiOnboardingCrossTopic->value, $pivot->source);
    }

    public function test_new_tag_dispatches_translation_job_and_resource_exposes_translations(): void
    {
        Queue::fake();

        $tag = app(TagService::class)->findOrCreate('اهل سفر', TagType::Lifestyle);
        Queue::assertPushed(TranslateTagJob::class, fn (TranslateTagJob $job): bool => $job->tagId === $tag->id);

        $tag->update(['translations' => ['en' => 'into travel']]);
        $request = Request::create('/x', 'GET', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);
        $payload = (new TagResource($tag->fresh()))->toArray($request);

        $this->assertSame('into travel', $payload['localized_name']);
        $this->assertSame(['en' => 'into travel'], $payload['translations']);
    }
}
