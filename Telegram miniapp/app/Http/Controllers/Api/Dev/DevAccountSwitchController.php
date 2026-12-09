<?php

namespace App\Http\Controllers\Api\Dev;

use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;
use App\Http\Controllers\Api\ApiController;
use App\Services\MiniApp\MiniAppTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DevAccountSwitchController extends ApiController
{
    public function __construct(
        private readonly CoreHttpClientInterface $coreHttp,
        private readonly AccountClientInterface $account,
        private readonly MiniAppTokenService $tokens,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->isLocalDevSwitchEnabled()) {
            abort(404);
        }

        $validator = Validator::make($request->all(), [
            'type' => ['required', Rule::in(['telegram', 'core'])],
            'id' => ['required'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var array{type: string, id: mixed} $data */
        $data = $validator->validated();

        return $this->respond(function () use ($data) {
            if ($data['type'] === 'telegram') {
                $externalUserId = trim((string) $data['id']);
                if ($externalUserId === '' || ! ctype_digit($externalUserId)) {
                    throw ValidationException::withMessages([
                        'id' => ['Telegram id must be a numeric string.'],
                    ]);
                }

                return [
                    'external_user_id' => $externalUserId,
                ];
            }

            $coreUserId = (int) $data['id'];
            if ($coreUserId < 1 || (string) $coreUserId !== trim((string) $data['id'])) {
                throw ValidationException::withMessages([
                    'id' => ['Core user id must be a positive integer.'],
                ]);
            }

            $attached = $this->coreHttp->request(
                'POST',
                '/api/dev/attach-telegram',
                ['user_id' => $coreUserId],
            );

            $externalUserId = trim((string) ($attached['external_user_id'] ?? ''));
            if ($externalUserId === '') {
                throw new \RuntimeException('Core did not return an external_user_id.');
            }

            $minted = $this->account->mintMemberToken($externalUserId);
            $token = (string) ($minted['token'] ?? '');
            if ($token === '') {
                throw new \RuntimeException('Core member token was not returned.');
            }

            $this->account->setActivePlatform($externalUserId);
            $this->tokens->remember($token, $externalUserId);

            return [
                'external_user_id' => $externalUserId,
                'token' => $token,
                'member' => $minted['member'] ?? ($attached['member'] ?? null),
            ];
        });
    }

    private function isLocalDevSwitchEnabled(): bool
    {
        if (! config('app.debug')) {
            return false;
        }

        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        return (bool) config('miniapp.telegram_mock', false);
    }
}
