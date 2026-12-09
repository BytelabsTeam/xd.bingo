<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuizBattleMatchStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'status' => $this['status'],
            'opponent_gender' => $this['opponent_gender'],
            'joined_at' => $this['joined_at'],
            'session_id' => $this['session_id'],
            'game_session_id' => $this['game_session_id'],
            'partner_user_id' => $this['partner_user_id'],
        ];
    }
}
