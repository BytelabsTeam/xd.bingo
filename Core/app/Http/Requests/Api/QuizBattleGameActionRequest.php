<?php

namespace App\Http\Requests\Api;

use App\Enums\QuizBattleFeedbackVote;
use App\Enums\QuizBattleGameAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuizBattleGameActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::enum(QuizBattleGameAction::class)],
            'category_id' => ['required_if:action,pick_category', 'integer', 'min:1'],
            'option_key' => ['required_if:action,answer', 'string', 'max:8'],
            'vote' => ['required_if:action,feedback', 'string', Rule::enum(QuizBattleFeedbackVote::class)],
        ];
    }
}
