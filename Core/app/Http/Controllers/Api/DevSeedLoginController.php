<?php

namespace App\Http\Controllers\Api;

use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Models\UserPlatform;
use Illuminate\Http\JsonResponse;

class DevSeedLoginController extends Controller
{
    public function index(): JsonResponse
    {
        if (! app()->environment('local')) {
            abort(404);
        }

        $logins = UserPlatform::query()
            ->where('platform', Platform::Web)
            ->where('external_user_id', 'like', 'seed-web-%')
            ->with('user:id,display_name')
            ->orderBy('external_user_id')
            ->get()
            ->map(fn (UserPlatform $link): array => [
                'display_name' => $link->user?->display_name,
                'external_user_id' => $link->external_user_id,
            ])
            ->values();

        return response()->json($logins);
    }
}
