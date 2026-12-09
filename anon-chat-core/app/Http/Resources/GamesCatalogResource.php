<?php

namespace App\Http\Resources;

use App\Enums\TruthOrDareMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GamesCatalogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'games' => [
                [
                    'id' => 'truth_or_dare',
                    'name_key' => 'games.truthOrDare.title',
                    'description_key' => 'games.truthOrDare.description',
                    'image_url' => '/images/games/truth-or-dare.svg',
                    'modes' => [
                        [
                            'id' => TruthOrDareMode::WithModerator->value,
                            'name_key' => 'games.truthOrDare.modeWithModerator',
                        ],
                        [
                            'id' => TruthOrDareMode::UsersAskEachOther->value,
                            'name_key' => 'games.truthOrDare.modeUsersAsk',
                        ],
                    ],
                ],
                [
                    'id' => 'quiz_battle',
                    'name_key' => 'games.quizBattle.title',
                    'description_key' => 'games.quizBattle.description',
                    'image_url' => '/images/games/quiz-battle.svg',
                    'modes' => [],
                ],
            ],
        ];
    }
}
