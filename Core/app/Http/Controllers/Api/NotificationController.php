<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateNotificationPreferencesRequest;
use App\Models\MemberNotification;
use App\Services\Notification\MemberNotificationService;
use App\Services\Settings\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private readonly MemberNotificationService $notifications,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->notifications->list($request->user())->response();
    }

    public function markRead(Request $request, MemberNotification $notification): JsonResponse
    {
        return response()->json($this->notifications->markRead($request->user(), $notification));
    }

    public function preferences(Request $request): JsonResponse
    {
        return response()->json([
            'preferences' => $this->notifications->getPreferences($request->user()),
        ]);
    }

    public function updatePreferences(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        return response()->json(
            $this->settings->update($request->user(), $request->toDto())
        );
    }
}
