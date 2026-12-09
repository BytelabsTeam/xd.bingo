<?php

namespace App\Services\MiniApp\Queue;

use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Core\ProfileClientInterface;
use App\Contracts\Core\RandomMatchClientInterface;
use App\Enums\MatchPreference;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\MiniApp\Support\SafelyResolves;

class MatchQueueService
{
    use SafelyResolves;

    public function __construct(
        private readonly RandomMatchClientInterface $randomMatch,
        private readonly ProfileClientInterface $profile,
        private readonly AccountClientInterface $account,
        private readonly MemberResponseMapper $mapper,
    ) {}

    public function leaveQueue(string $externalUserId): array
    {
        $this->randomMatch->leaveRandomMatch($externalUserId);

        return ['left_queue' => true];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function joinQueue(string $externalUserId, array $payload): array
    {
        $verifiedOnly = (bool) ($payload['verified_only'] ?? false);
        $joinPayload = [
            'match_preference' => MatchPreference::Anyone->value,
        ];

        if ($verifiedOnly) {
            $profile = $this->safe(fn () => $this->profile->getProfile($externalUserId), []);
            $provinceId = (int) ($profile['province_id'] ?? $profile['province']['id'] ?? 0);
            $cityId = (int) ($profile['city_id'] ?? $profile['city']['id'] ?? 0);

            if ($provinceId > 0) {
                $joinPayload['filter_province_id'] = $provinceId;
            }
            if ($cityId > 0) {
                $joinPayload['filter_city_id'] = $cityId;
            }
        }

        $this->safe(fn () => $this->account->setActivePlatform($externalUserId));

        $joinResponse = $this->randomMatch->joinRandomMatch($externalUserId, $joinPayload);
        $status = $this->safe(fn () => $this->randomMatch->randomMatchStatus($externalUserId), $joinResponse);

        return $this->mapper->mapJoinQueue($status, [
            'total_charged' => (int) ($joinResponse['total_charged'] ?? 0),
        ]);
    }
}
