<?php

namespace Tests\Feature\Games;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\TruthOrDareCategoryCode;
use App\Enums\TruthOrDareMode;
use App\Models\ChatSession;
use App\Models\TruthOrDareQuestion;
use App\Services\Games\TruthOrDare\TruthOrDareQuestionPicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\TruthOrDareTestHelpers;
use Tests\TestCase;

class TruthOrDareQuestionPickerTest extends TestCase
{
    use RefreshDatabase;
    use TruthOrDareTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTruthOrDareBasics();
    }

    public function test_picker_excludes_inactive_questions(): void
    {
        $this->seedQuestion(TruthOrDareCategoryCode::Truth, 'Active?', 'فعال؟', true);
        $this->seedQuestion(TruthOrDareCategoryCode::Truth, 'Inactive?', 'غیرفعال؟', false);

        $picker = app(TruthOrDareQuestionPicker::class);
        $question = $picker->pick(1, TruthOrDareCategoryCode::Truth);

        $this->assertNotNull($question);
        $this->assertSame('Active?', $question->content_en);
    }

    public function test_picker_resets_category_pool_when_all_answered(): void
    {
        $q1 = $this->seedQuestion(TruthOrDareCategoryCode::Truth, 'Q1?', 'س۱؟');
        $q2 = $this->seedQuestion(TruthOrDareCategoryCode::Truth, 'Q2?', 'س۲؟');

        $picker = app(TruthOrDareQuestionPicker::class);
        $sessionId = 42;

        $first = $picker->pick($sessionId, TruthOrDareCategoryCode::Truth);
        $this->assertNotNull($first);
        $picker->markAnswered($sessionId, $first->id);

        $second = $picker->pick($sessionId, TruthOrDareCategoryCode::Truth);
        $this->assertNotNull($second);
        $this->assertNotSame($first->id, $second->id);
        $picker->markAnswered($sessionId, $second->id);

        $third = $picker->pick($sessionId, TruthOrDareCategoryCode::Truth);
        $this->assertNotNull($third);
        $this->assertContains($third->id, [$q1->id, $q2->id]);
    }

    public function test_reshuffle_does_not_mark_skipped_question_as_answered(): void
    {
        $q1 = $this->seedQuestion(TruthOrDareCategoryCode::Dare, 'Dare 1', 'جرأت ۱');
        $q2 = $this->seedQuestion(TruthOrDareCategoryCode::Dare, 'Dare 2', 'جرأت ۲');

        [$userA, $userB, $session] = $this->directChatPair();
        $game = $this->startModeratorGame($userA, $session);
        $active = $game['active_user_id'] === $userA->id ? $userA : $userB;

        $afterCategory = $this->gameAction($active, $session, 'choose_category', [
            'category_code' => TruthOrDareCategoryCode::Dare->value,
        ]);
        $skippedId = $afterCategory['question_id'];

        $this->gameAction($active, $session, 'reshuffle');

        $picker = app(TruthOrDareQuestionPicker::class);
        $askedKey = 'tod:asked:'.$session->id;
        $asked = Cache::get($askedKey, []);
        $this->assertNotContains($skippedId, $asked);
    }

    public function test_answered_question_is_tracked_in_cache(): void
    {
        $q = $this->seedQuestion(TruthOrDareCategoryCode::Truth, 'Track me?', 'منو ثبت کن؟');

        [$userA, $userB, $session] = $this->directChatPair();
        $game = $this->startModeratorGame($userA, $session);
        $active = $game['active_user_id'] === $userA->id ? $userA : $userB;

        $this->gameAction($active, $session, 'choose_category', [
            'category_code' => TruthOrDareCategoryCode::Truth->value,
        ]);
        $this->gameAction($active, $session, 'answered');

        $asked = Cache::get('tod:asked:'.$session->id, []);
        $this->assertNotEmpty($asked);
    }

    public function test_picker_returns_null_when_no_active_questions(): void
    {
        $category = \App\Models\TruthOrDareQuestionCategory::query()
            ->where('code', TruthOrDareCategoryCode::TruthAdult)
            ->firstOrFail();

        TruthOrDareQuestion::query()->create([
            'category_id' => $category->id,
            'content_en' => 'Inactive only',
            'content_fa' => 'فقط غیرفعال',
            'is_active' => false,
        ]);

        $picker = app(TruthOrDareQuestionPicker::class);
        $this->assertNull($picker->pick(1, TruthOrDareCategoryCode::TruthAdult));
    }
}
