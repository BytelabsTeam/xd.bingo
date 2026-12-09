<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Core\AccountClientInterface;
use App\DTO\Integration\IntegrationMemberSyncData;
use App\Exceptions\InvalidInitDataException;
use App\Services\MiniApp\MiniAppTokenService;
use App\Services\MiniApp\TelegramInitDataValidator;
use App\Support\ReferralStartParamParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramAuthController extends ApiController
{
    public function __construct(
        private readonly TelegramInitDataValidator $initDataValidator,
        private readonly MiniAppTokenService $tokens,
        private readonly AccountClientInterface $account,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $user = $this->initDataValidator->resolveFromRequest($request);
        } catch (InvalidInitDataException $e) {
            return $this->error($e->getMessage(), 401, debug: [
                'reason' => 'invalid_init_data',
            ]);
        }

        $externalUserId = (string) $user['id'];
        $referralCode = ReferralStartParamParser::parse($user['start_param'] ?? null);

        $sync = IntegrationMemberSyncData::fromTelegramUser([
            'id' => $externalUserId,
            'username' => $user['username'] ?? null,
            'first_name' => $user['first_name'] ?? null,
            'last_name' => $user['last_name'] ?? null,
            'language_code' => $user['language_code'] ?? null,
        ], $referralCode);

        // Returning-member grace apply is Mini App FE via WS RPC (tryGraceApplyFromStartParam).
        // Do not call retired POST /referral/apply from this BFF.
        return $this->respond(function () use ($externalUserId, $sync) {
            $minted = $this->account->mintMemberToken($externalUserId, $sync);
            $token = (string) ($minted['token'] ?? '');

            if ($token === '') {
                throw new \RuntimeException('Core member token was not returned.');
            }

            $this->account->setActivePlatform($externalUserId);

            $this->tokens->remember($token, $externalUserId);

            return [
                'token' => $token,
                'member' => $minted['member'] ?? null,
            ];
        });
    }
}
