<?php

namespace App\Http\Controllers\Api;

use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AccountLoginRequest;
use App\Http\Requests\Api\IntegrationPlatformSyncRequest;
use App\Http\Requests\Api\LinkPlatformRequest;
use App\Http\Requests\Api\SetActivePlatformRequest;
use App\Http\Resources\MemberResource;
use App\Services\Account\AccountQueryService;
use App\Services\Account\PlatformAccountService;
use App\Services\Auth\SanctumTokenCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function __construct(
        private readonly PlatformAccountService $accountService,
        private readonly AccountQueryService $accountQuery,
        private readonly SanctumTokenCache $tokenCache,
    ) {}

    public function login(AccountLoginRequest $request): JsonResponse
    {
        if (! app()->environment(['local', 'testing'])) {
            abort(404);
        }

        $resource = $this->accountService->loginWeb(
            $request->validated('external_user_id'),
            $request->validated('display_name'),
            $request->validated('metadata') ?? [],
        );

        return response()->json($resource);
    }

    public function platformSync(IntegrationPlatformSyncRequest $request): JsonResponse
    {
        /** @var Platform $platform */
        $platform = $request->attributes->get('integration_platform');

        $user = $this->accountService->platformSync(
            $platform,
            $request->externalUserId(),
            $request->syncData(),
        );

        return response()->json(new MemberResource($user));
    }

    public function logout(Request $request): JsonResponse
    {
        $plainToken = $request->bearerToken();
        $request->user()->currentAccessToken()?->delete();

        if ($plainToken !== null) {
            $this->tokenCache->forget($plainToken);
        }

        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->accountQuery->getMe($request->user()));
    }

    public function setActivePlatform(SetActivePlatformRequest $request): JsonResponse
    {
        $user = $this->accountService->setActivePlatform(
            $request->user(),
            Platform::from($request->validated('platform')),
        );

        return response()->json(new \App\Http\Resources\MemberResource($user));
    }

    public function linkPlatform(LinkPlatformRequest $request): JsonResponse
    {
        $user = $this->accountService->linkPlatform(
            $request->user(),
            Platform::from($request->validated('platform')),
            $request->validated('external_user_id'),
            $request->validated('metadata') ?? [],
        );

        return response()->json(new \App\Http\Resources\MemberResource($user));
    }
}
