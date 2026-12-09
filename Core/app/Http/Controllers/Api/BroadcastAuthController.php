<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Presence\UserPresenceService;
use App\Services\Realtime\RealtimeConnectionRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

class BroadcastAuthController extends Controller
{
    public function __construct(
        private readonly RealtimeConnectionRegistry $connections,
        private readonly UserPresenceService $presence,
    ) {}

    public function authenticate(Request $request)
    {
        if ($request->hasSession()) {
            $request->session()->reflash();
        }

        $response = Broadcast::auth($request);

        $user = $request->user();
        $socketId = $request->input('socket_id');
        $channelName = $request->input('channel_name');

        if ($user !== null && is_string($socketId) && $socketId !== '') {
            $this->connections->bind($socketId, (int) $user->id);

            if (is_string($channelName) && str_starts_with($channelName, 'private-user.')) {
                $this->presence->markConnected($user, $socketId);
            }
        }

        return $response;
    }
}
