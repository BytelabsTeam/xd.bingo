<?php

namespace App\Http\Resources;

use App\Enums\ProfileVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RandomMatchStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $queue = $this->resource['queue'] ?? null;
        $session = $this->resource['session'] ?? null;
        $user = $this->resource['user'];

        $state = 'none';
        if ($queue) {
            $state = 'searching';
        } elseif ($session) {
            $state = 'matched';
        }

        $partner = $session?->partnerOf($user);

        return [
            'state' => $state,
            'queue' => $queue ? [
                'id' => $queue->id,
                'match_preference' => $queue->match_preference?->value,
                'joined_at' => $queue->joined_at?->toIso8601String(),
            ] : null,
            'session' => $session ? [
                'id' => $session->id,
                'status' => $session->status->value,
                'partner' => $partner ? [
                    'id' => $partner->id,
                    'display_name' => $partner->display_name,
                    'visibility' => $session->isRevealedFor($user)
                        ? ProfileVisibility::Revealed->value
                        : ProfileVisibility::Anonymous->value,
                ] : null,
            ] : null,
        ];
    }
}
