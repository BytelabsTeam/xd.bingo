<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminQuizBattleFeedbackResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'question_id' => $this->question_id,
            'vote' => $this->vote instanceof \BackedEnum ? $this->vote->value : $this->vote,
            'votes_count' => (int) ($this->votes_count ?? 0),
            'question' => $this->whenLoaded('question', fn () => [
                'id' => $this->question->id,
                'prompt_fa' => $this->question->prompt_fa,
                'category' => $this->question->category ? [
                    'id' => $this->question->category->id,
                    'title_fa' => $this->question->category->title_fa,
                ] : null,
            ]),
        ];
    }
}
