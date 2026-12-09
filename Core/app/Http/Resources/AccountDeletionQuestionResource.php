<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountDeletionQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prompt_fa' => $this->prompt_fa,
            'type' => $this->type->value,
            'sort_order' => $this->sort_order,
            'scale_min' => $this->scale_min,
            'scale_max' => $this->scale_max,
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($option) => [
                'id' => $option->id,
                'label_fa' => $option->label_fa,
                'sort_order' => $option->sort_order,
            ])->values()->all()),
        ];
    }
}
