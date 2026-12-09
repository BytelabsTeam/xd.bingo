<?php

namespace Tests\Unit;

use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\Tag;
use App\Models\User;
use App\Services\Matching\MatchScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MatchScoreServiceTest extends TestCase
{
    use RefreshDatabase;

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

    private function seedLocation(User $user, Country $country, Province $province, City $city): void
    {
        $user->update([
            'province_id' => $province->id,
            'city_id' => $city->id,
        ]);
    }

    private function makeEligibleCandidate(
        Tag $tag,
        Gender $gender,
        ?Country $country = null,
        ?Province $province = null,
        ?City $city = null,
    ): User {
        $candidate = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => $gender,
            'has_face_in_profile' => true,
        ]);
        $candidate->profilePhotos()->create([
            'storage_path' => 'p/'.$candidate->id.'.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($candidate, $tag, TagAssignmentType::Self);

        if ($country !== null && $province !== null && $city !== null) {
            $this->seedLocation($candidate, $country, $province, $city);
        }

        return $candidate;
    }

    public function test_full_overlap_scores_higher_than_partial(): void
    {
        $service = app(MatchScoreService::class);

        $a = $this->makeTag('اهل سفر', TagType::Lifestyle);
        $b = $this->makeTag('اهل کتاب', TagType::Interests);

        $seeker = User::factory()->create(['gender' => Gender::Male]);
        $this->attach($seeker, $a, TagAssignmentType::Desired);
        $this->attach($seeker, $b, TagAssignmentType::Desired);

        $strong = User::factory()->create(['gender' => Gender::Female]);
        $this->attach($strong, $a, TagAssignmentType::Self);
        $this->attach($strong, $b, TagAssignmentType::Self);

        $weak = User::factory()->create(['gender' => Gender::Female]);
        $this->attach($weak, $a, TagAssignmentType::Self);

        $strongScore = $service->scoreBetween($seeker, $strong);
        $weakScore = $service->scoreBetween($seeker, $weak);

        $this->assertGreaterThan($weakScore, $strongScore);
        $this->assertGreaterThanOrEqual(1, $weakScore);
        $this->assertLessThanOrEqual(100, $strongScore);
    }

    public function test_top_candidates_for_ai_match_uses_single_bulk_tag_query(): void
    {
        $service = app(MatchScoreService::class);
        $tag = $this->makeTag('bulk-tags', TagType::Lifestyle);

        $seeker = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $this->attach($seeker, $tag, TagAssignmentType::Desired);

        for ($i = 0; $i < 5; $i++) {
            $candidate = User::factory()->create([
                'onboarding_completed' => true,
                'account_status' => \App\Enums\AccountStatus::Active,
                'gender' => Gender::Female,
            ]);
            $candidate->profilePhotos()->create([
                'storage_path' => 'p/'.$candidate->id.'.jpg',
                'is_primary' => true,
                'face_detected' => true,
            ]);
            $this->attach($candidate, $tag, TagAssignmentType::Self);
        }

        $tagUserQueries = 0;
        DB::listen(function ($query) use (&$tagUserQueries): void {
            if (stripos($query->sql, 'tag_user') !== false) {
                $tagUserQueries++;
            }
        });

        $service->topCandidatesForAiMatch($seeker, 3);

        $this->assertGreaterThanOrEqual(1, $tagUserQueries);
        $this->assertLessThanOrEqual(3, $tagUserQueries);
    }

    public function test_ai_match_hard_buckets_prefer_weaker_city_over_stronger_remote(): void
    {
        $service = app(MatchScoreService::class);

        $tagA = $this->makeTag('bucket-a', TagType::Lifestyle);
        $tagB = $this->makeTag('bucket-b', TagType::Interests);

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

        $seeker = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
            'province_id' => $homeProvince->id,
            'city_id' => $homeCity->id,
        ]);
        $this->attach($seeker, $tagA, TagAssignmentType::Desired);
        $this->attach($seeker, $tagB, TagAssignmentType::Desired);

        $weakCity = $this->makeEligibleCandidate($tagA, Gender::Female, $homeCountry, $homeProvince, $homeCity);

        $strongRemote = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
            'province_id' => $abroadProvince->id,
            'city_id' => $abroadCity->id,
        ]);
        $strongRemote->profilePhotos()->create([
            'storage_path' => 'p/'.$strongRemote->id.'.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($strongRemote, $tagA, TagAssignmentType::Self);
        $this->attach($strongRemote, $tagB, TagAssignmentType::Self);

        $top = $service->topCandidatesForAiMatch($seeker, 1);

        $this->assertCount(1, $top);
        $this->assertSame($weakCity->id, $top->first()['user']->id);

        $weakScore = $service->scoreBetween($seeker, $weakCity);
        $strongScore = $service->scoreBetween($seeker, $strongRemote);
        $this->assertGreaterThan(0, $weakScore);
        $this->assertGreaterThan($weakScore, $strongScore);
    }

    public function test_ai_match_hard_buckets_fill_province_before_remote_when_city_exhausted(): void
    {
        $service = app(MatchScoreService::class);
        $tag = $this->makeTag('bucket-province', TagType::Lifestyle);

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

        $seeker = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
            'province_id' => $homeProvince->id,
            'city_id' => $homeCity->id,
        ]);
        $this->attach($seeker, $tag, TagAssignmentType::Desired);

        $sameCity = $this->makeEligibleCandidate($tag, Gender::Male, $homeCountry, $homeProvince, $homeCity);
        $sameProvince = $this->makeEligibleCandidate($tag, Gender::Male, $homeCountry, $homeProvince, $otherCity);
        $remote = $this->makeEligibleCandidate($tag, Gender::Male, $abroadCountry, $abroadProvince, $abroadCity);

        $top = $service->topCandidatesForAiMatch($seeker, 2);

        $this->assertSame(
            [$sameCity->id, $sameProvince->id],
            $top->map(fn (array $e): int => $e['user']->id)->all(),
        );
        $this->assertFalse($top->contains(fn (array $e): bool => $e['user']->id === $remote->id));
    }
}
