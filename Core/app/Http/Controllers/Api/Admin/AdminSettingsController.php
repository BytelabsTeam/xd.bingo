<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminOnboardingIncompleteReminderTestRequest;
use App\Http\Requests\Api\Admin\AdminUpdateSettingsRequest;
use App\Models\UserPlatform;
use App\Services\Admin\AdminSettingsService;
use App\Services\Onboarding\OnboardingIncompleteReminderService;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class AdminSettingsController extends Controller
{
    public function __construct(
        private readonly AdminSettingsService $settings,
        private readonly OnboardingIncompleteReminderService $onboardingIncompleteReminders,
    ) {}

    public function get(): JsonResponse
    {
        return response()->json($this->settings->get());
    }

    public function update(AdminUpdateSettingsRequest $request): JsonResponse
    {
        return response()->json($this->settings->update($request->validated()));
    }

    public function testOnboardingIncompleteReminder(AdminOnboardingIncompleteReminderTestRequest $request): JsonResponse
    {
        $chatId = trim((string) $request->validated('telegram_chat_id'));

        $link = UserPlatform::query()
            ->where('platform', Platform::Telegram)
            ->where('external_user_id', $chatId)
            ->first();

        if ($link === null) {
            return response()->json([
                'message' => 'No Telegram-linked member found for this chat id.',
                'code' => 'onboarding_incomplete_reminder.telegram_chat_not_found',
            ], 404);
        }

        $user = $link->user;
        if ($user === null) {
            return response()->json([
                'message' => 'Telegram link has no member.',
                'code' => 'onboarding_incomplete_reminder.member_not_found',
            ], 404);
        }

        try {
            $result = $this->onboardingIncompleteReminders->sendTest($user);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'onboarding_incomplete_reminder.message_empty',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'telegram_chat_id' => $chatId,
            ...$result,
        ]);
    }
}
