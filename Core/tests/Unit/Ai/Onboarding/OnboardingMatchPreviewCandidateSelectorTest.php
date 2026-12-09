<?php

namespace Tests\Unit\Ai\Onboarding;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Models\City;
use App\Models\Country;
use App\Models\OnboardingMatchPreviewImpression;
use App\Models\Province;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingMatchPreviewCandidateSelector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingMatchPreviewCandidateSelectorTest extends TestCase
{
    use RefreshDatabase;

    private function makeEligible(
        Gender $gender,
        array $overrides = [],
    ): User {
        $user = User::factory()->create(array_merge([
            'onboarding_completed' => true,
            'gender' => $gender,
            'has_face_in_profile' => true,
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
            'birth_date' => now()->subYears(28)->toDateString(),
        ], $overrides));
        $user->profilePhotos()->create([
            'storage_path' => 'p/'.$user->id.'.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);

        return $user;
    }

    public function test_select_prefers_city_slot_then_fills_global(): void
    {
        $country = Country::query()->create(['name' => 'IR', 'slug' => 'ir-'.uniqid(), 'sort_order' => 1]);
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'P',
            'slug' => 'p-'.uniqid(),
            'sort_order' => 1,
        ]);
        $cityA = City::query()->create([
            'province_id' => $province->id,
            'name' => 'A',
            'slug' => 'a-'.uniqid(),
            'sort_order' => 1,
        ]);
        $cityB = City::query()->create([
            'province_id' => $province->id,
            'name' => 'B',
            'slug' => 'b-'.uniqid(),
            'sort_order' => 2,
        ]);

        $seeker = User::factory()->create([
            'gender' => Gender::Male,
            'city_id' => $cityA->id,
            'province_id' => $province->id,
        ]);

        $sameCity = $this->makeEligible(Gender::Female, [
            'city_id' => $cityA->id,
            'province_id' => $province->id,
        ]);
        $remote1 = $this->makeEligible(Gender::Female, [
            'city_id' => $cityB->id,
            'province_id' => $province->id,
        ]);
        $remote2 = $this->makeEligible(Gender::Female, [
            'city_id' => $cityB->id,
            'province_id' => $province->id,
        ]);

        $selected = app(OnboardingMatchPreviewCandidateSelector::class)->select($seeker, 3);
        $ids = $selected->pluck('id');

        $this->assertCount(3, $ids);
        $this->assertTrue($ids->contains($sameCity->id));
        $this->assertTrue($ids->contains($remote1->id));
        $this->assertTrue($ids->contains($remote2->id));
    }

    public function test_select_falls_back_to_global_when_city_empty(): void
    {
        $country = Country::query()->create(['name' => 'IR', 'slug' => 'ir-'.uniqid(), 'sort_order' => 1]);
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'P',
            'slug' => 'p-'.uniqid(),
            'sort_order' => 1,
        ]);
        $cityA = City::query()->create([
            'province_id' => $province->id,
            'name' => 'A',
            'slug' => 'a-'.uniqid(),
            'sort_order' => 1,
        ]);
        $cityB = City::query()->create([
            'province_id' => $province->id,
            'name' => 'B',
            'slug' => 'b-'.uniqid(),
            'sort_order' => 2,
        ]);

        $seeker = User::factory()->create([
            'gender' => Gender::Male,
            'city_id' => $cityA->id,
            'province_id' => $province->id,
        ]);

        $remote = $this->makeEligible(Gender::Female, [
            'city_id' => $cityB->id,
            'province_id' => $province->id,
        ]);

        $selected = app(OnboardingMatchPreviewCandidateSelector::class)->select($seeker, 1);

        $this->assertCount(1, $selected);
        $this->assertSame($remote->id, $selected->first()->id);
    }

    public function test_weighted_sample_prefers_never_shown_over_heavily_impressed(): void
    {
        $seeker = User::factory()->create(['gender' => Gender::Male]);
        $fresh = $this->makeEligible(Gender::Female);
        $hot = $this->makeEligible(Gender::Female);

        $viewer = User::factory()->create();
        $rows = [];
        $now = now();
        for ($i = 0; $i < 80; $i++) {
            $rows[] = [
                'candidate_user_id' => $hot->id,
                'viewer_user_id' => $viewer->id,
                'created_at' => $now,
            ];
        }
        OnboardingMatchPreviewImpression::query()->insert($rows);

        $selector = app(OnboardingMatchPreviewCandidateSelector::class);
        $freshWins = 0;
        for ($i = 0; $i < 25; $i++) {
            $picked = $selector->select($seeker, 1)->first();
            if ($picked !== null && (int) $picked->id === (int) $fresh->id) {
                $freshWins++;
            }
        }

        $this->assertGreaterThanOrEqual(20, $freshWins);
    }

    public function test_record_impressions_writes_rows(): void
    {
        $viewer = User::factory()->create();
        $a = $this->makeEligible(Gender::Female);
        $b = $this->makeEligible(Gender::Female);

        app(OnboardingMatchPreviewCandidateSelector::class)
            ->recordImpressions($viewer, [$a->id, $b->id, $viewer->id, 0]);

        $this->assertSame(2, OnboardingMatchPreviewImpression::query()->count());
        $this->assertTrue(
            OnboardingMatchPreviewImpression::query()
                ->where('viewer_user_id', $viewer->id)
                ->where('candidate_user_id', $a->id)
                ->exists(),
        );
    }

    public function test_select_returns_empty_when_no_eligible_pool(): void
    {
        $seeker = User::factory()->create(['gender' => Gender::Male]);
        $this->makeEligible(Gender::Male); // same gender only

        $selected = app(OnboardingMatchPreviewCandidateSelector::class)->select($seeker, 3);

        $this->assertCount(0, $selected);
    }
}
