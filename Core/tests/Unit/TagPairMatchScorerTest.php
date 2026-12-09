<?php

namespace Tests\Unit;

use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\Tag;
use App\Models\User;
use App\Services\TagPairMatch\TagPairMatchScorer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagPairMatchScorerTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_equal_weight_mutual_score(): void
    {
        $scorer = app(TagPairMatchScorer::class);

        $a = $this->makeTag('travel');
        $b = $this->makeTag('books');
        $c = $this->makeTag('sport');
        $d = $this->makeTag('music');

        // fitMe = 2/2 = 1, fitThem = 1/2 = 0.5 → score = 75
        $score = $scorer->score(
            seekerDesired: [$a->id, $b->id],
            candidateSelf: [$a->id, $b->id],
            seekerSelf: [$c->id],
            candidateDesired: [$c->id, $d->id],
        );

        $this->assertSame(75, $score);
    }

    public function test_one_sided_overlap_returns_null(): void
    {
        $scorer = app(TagPairMatchScorer::class);

        $a = $this->makeTag('travel');
        $b = $this->makeTag('books');
        $c = $this->makeTag('sport');

        $score = $scorer->score(
            seekerDesired: [$a->id],
            candidateSelf: [$a->id],
            seekerSelf: [$b->id],
            candidateDesired: [$c->id],
        );

        $this->assertNull($score);
    }

    public function test_one_way_score_uses_fit_me_only(): void
    {
        $scorer = app(TagPairMatchScorer::class);

        $a = $this->makeTag('travel');
        $b = $this->makeTag('books');
        $c = $this->makeTag('sport');

        $score = $scorer->score(
            seekerDesired: [$a->id, $b->id],
            candidateSelf: [$a->id],
            seekerSelf: [$c->id],
            candidateDesired: [$b->id],
            requireMutual: false,
        );

        // fitMe = 1/2 → 50
        $this->assertSame(50, $score);
    }

    public function test_rank_candidates_one_way_includes_non_mutual(): void
    {
        $scorer = app(TagPairMatchScorer::class);

        $want = $this->makeTag('want');
        $meTrait = $this->makeTag('me-trait');
        $otherWant = $this->makeTag('other-want');

        $seeker = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $this->attach($seeker, $want, TagAssignmentType::Desired);
        $this->attach($seeker, $meTrait, TagAssignmentType::Self);

        $oneWay = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);
        $oneWay->profilePhotos()->create([
            'storage_path' => 'p/one-way.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($oneWay, $want, TagAssignmentType::Self);
        $this->attach($oneWay, $otherWant, TagAssignmentType::Desired);

        $this->assertTrue($scorer->rankCandidates($seeker, 5, mutualOnly: true)->isEmpty());

        $ranked = $scorer->rankCandidates($seeker, 5, mutualOnly: false);
        $this->assertCount(1, $ranked);
        $this->assertSame($oneWay->id, $ranked->first()['user']->id);
        $this->assertSame(100, $ranked->first()['score']);
    }

    public function test_empty_desired_returns_null(): void
    {
        $scorer = app(TagPairMatchScorer::class);

        $a = $this->makeTag('travel');

        $this->assertNull($scorer->score([], [$a->id], [$a->id], [$a->id]));
        $this->assertNull($scorer->score([$a->id], [$a->id], [$a->id], []));
    }

    public function test_rank_candidates_orders_by_mutual_score(): void
    {
        $scorer = app(TagPairMatchScorer::class);

        $wantA = $this->makeTag('want-a');
        $wantB = $this->makeTag('want-b');
        $meTrait = $this->makeTag('me-trait');

        $seeker = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $this->attach($seeker, $wantA, TagAssignmentType::Desired);
        $this->attach($seeker, $wantB, TagAssignmentType::Desired);
        $this->attach($seeker, $meTrait, TagAssignmentType::Self);

        $best = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);
        $best->profilePhotos()->create([
            'storage_path' => 'p/best.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($best, $wantA, TagAssignmentType::Self);
        $this->attach($best, $wantB, TagAssignmentType::Self);
        $this->attach($best, $meTrait, TagAssignmentType::Desired);

        $ok = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);
        $ok->profilePhotos()->create([
            'storage_path' => 'p/ok.jpg',
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $this->attach($ok, $wantA, TagAssignmentType::Self);
        $this->attach($ok, $meTrait, TagAssignmentType::Desired);

        $ranked = $scorer->rankCandidates($seeker, 5);

        $this->assertGreaterThanOrEqual(2, $ranked->count());
        $this->assertSame($best->id, $ranked->first()['user']->id);
        $this->assertGreaterThan(0, $ranked[1]['score']);
        $this->assertGreaterThanOrEqual($ranked[1]['score'], $ranked[0]['score']);
        $this->assertSame(100, $ranked[0]['score']);
        $this->assertSame(75, $ranked[1]['score']);
    }

    public function test_score_between_requires_mutual_fit(): void
    {
        $scorer = app(TagPairMatchScorer::class);

        $a = $this->makeTag('travel');
        $b = $this->makeTag('books');

        $seeker = User::factory()->create(['gender' => Gender::Male]);
        $this->attach($seeker, $a, TagAssignmentType::Desired);
        $this->attach($seeker, $b, TagAssignmentType::Self);

        $candidate = User::factory()->create(['gender' => Gender::Female]);
        $this->attach($candidate, $a, TagAssignmentType::Self);
        $this->attach($candidate, $b, TagAssignmentType::Desired);

        $this->assertSame(100, $scorer->scoreBetween($seeker, $candidate));
    }
}
