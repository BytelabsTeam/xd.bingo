<?php

namespace App\Http\Controllers\Api;

use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Http\Resources\MemberResource;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Account\PlatformAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class DevAttachTelegramController extends Controller
{
    public function __construct(
        private readonly PlatformAccountService $accountService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! app()->environment(['local', 'testing'])) {
            abort(404);
        }

        $validator = Validator::make($request->all(), [
            'user_id' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var int $userId */
        $userId = (int) $validator->validated()['user_id'];

        $user = User::query()->find($userId);
        if ($user === null) {
            abort(404, 'User not found.');
        }

        $existing = UserPlatform::query()
            ->where('user_id', $user->id)
            ->where('platform', Platform::Telegram)
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            $externalUserId = (string) $existing->external_user_id;
            $user = $this->accountService->setActivePlatform($user, Platform::Telegram);
        } else {
            $externalUserId = $this->generateUniqueTelegramExternalId();
            $user = $this->accountService->linkPlatform(
                $user,
                Platform::Telegram,
                $externalUserId,
            );
            $user = $this->accountService->setActivePlatform($user, Platform::Telegram);
        }

        $user->load(['platforms']);

        return response()->json([
            'external_user_id' => $externalUserId,
            'member' => (new MemberResource($user))->resolve(),
        ]);
    }

    private function generateUniqueTelegramExternalId(): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $candidate = (string) random_int(1_000_000_000, 9_999_999_999);

            $taken = UserPlatform::query()
                ->where('platform', Platform::Telegram)
                ->where('external_user_id', $candidate)
                ->exists();

            if (! $taken) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Could not allocate a unique Telegram external user id.');
    }
}
