<?php

namespace App\Http\Controllers\Api;

use App\Enums\MediaKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ChatMediaUploadRequest;
use App\Http\Requests\Api\ChatMediaUrlsRequest;
use App\Models\ChatSession;
use App\Services\Chat\ChatMediaService;
use App\Services\Chat\ChatSessionAccessGuard;
use App\Models\User;
use App\Services\Integration\IntegrationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ChatMediaController extends Controller
{
    public function __construct(
        private readonly ChatMediaService $chatMedia,
        private readonly IntegrationConfig $integrationConfig,
        private readonly ChatSessionAccessGuard $sessionAccess,
    ) {}

    public function upload(ChatMediaUploadRequest $request): JsonResponse
    {
        $kind = $request->has('media_kind')
            ? MediaKind::from($request->validated('media_kind'))
            : null;

        $stored = $this->chatMedia->store(
            $request->file('file'),
            $request->user(),
            $kind,
        );

        $response = [
            'media_ref' => $stored['media_ref'],
            'media_kind' => $stored['media_kind'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
            'media_url' => $this->chatMedia->signedUrlForKnownRef($stored['media_ref']),
        ];

        if (isset($stored['thumbnail_ref'])) {
            $response['thumbnail_ref'] = $stored['thumbnail_ref'];
            $response['thumbnail_url'] = $this->chatMedia->signedUrlForKnownRef($stored['thumbnail_ref']);
        }

        return response()->json($response, 201);
    }

    public function urls(ChatMediaUrlsRequest $request): JsonResponse
    {
        $user = $request->user();
        $sessionId = (int) $request->validated('session_id');
        $session = ChatSession::query()->findOrFail($sessionId);

        $this->sessionAccess->assertCanAccessSession($user, $session);

        $payload = $this->chatMedia->signedUrlsForRefs(
            $user,
            $sessionId,
            $request->validated('media_refs'),
        );

        return response()->json($payload);
    }

    public function serve(Request $request, string $encodedRef): BinaryFileResponse
    {
        $mediaRef = $this->resolveAccessibleRef($request, $encodedRef);

        return $this->chatMedia->stream($mediaRef);
    }

    private function resolveAccessibleRef(Request $request, string $encodedRef): string
    {
        $expires = (int) $request->query('expires', 0);
        $signature = (string) $request->query('signature', '');

        if ($signature !== '') {
            $verified = $this->chatMedia->verifySignedRequest($encodedRef, $expires, $signature);

            if ($verified !== null) {
                return $verified;
            }
        }

        $mediaRef = $this->chatMedia->decodeRef($encodedRef);
        $bearer = (string) $request->bearerToken();

        if ($bearer !== '' && $this->integrationConfig->resolvePlatformFromSecret($bearer) !== null) {
            return $mediaRef;
        }

        $user = $this->resolveAuthenticatedUser($request);

        if ($user === null || ! $this->chatMedia->canMemberAccess($user, $mediaRef)) {
            abort(403);
        }

        return $mediaRef;
    }

    private function resolveAuthenticatedUser(Request $request): ?User
    {
        $guardUser = Auth::guard('sanctum')->user();

        if ($guardUser instanceof User) {
            return $guardUser;
        }

        return $this->resolveSanctumUser((string) $request->bearerToken());
    }

    private function resolveSanctumUser(string $bearer): ?User
    {
        if ($bearer === '') {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($bearer);

        if ($accessToken === null) {
            return null;
        }

        $user = $accessToken->tokenable;

        return $user instanceof User ? $user : null;
    }
}
