<?php

namespace App\Services\BotProduct;

use App\Contracts\Core\MemberRpcClientInterface;
use Illuminate\Support\Str;

/**
 * Bot-only gateway to Core member product APIs via WebSocket RPC.
 * Does not alter Mini App or shared CoreHttpClient behavior.
 */
class BotMemberApi
{
    public function __construct(
        private readonly MemberRpcClientInterface $rpc,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function call(
        string $externalUserId,
        string $method,
        string $path,
        array $params = [],
    ): array {
        return $this->rpc->call($externalUserId, $method, $path, $params);
    }

    /**
     * @return array<string, mixed>
     */
    public function discoveryList(string $externalUserId, int $page = 1): array
    {
        return $this->call($externalUserId, 'GET', 'discovery/list', ['page' => $page]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getPublicProfile(string $externalUserId, int $userId): array
    {
        return $this->call($externalUserId, 'GET', 'profile/'.$userId, [
            'context' => 'Discovery',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function sendChatRequest(string $externalUserId, int $targetUserId): array
    {
        return $this->call($externalUserId, 'POST', 'chat-requests', [
            'target_user_id' => $targetUserId,
        ]);
    }

    /**
     * Paid DirectChat create / pending follow-up (contract 5.21.0).
     * New sessions start pending until the recipient accepts; each send may charge.
     *
     * @return array<string, mixed>
     */
    public function sendDirectMessage(string $externalUserId, int $targetUserId, string $body): array
    {
        return $this->call($externalUserId, 'POST', 'direct-chat/messages', [
            'target_user_id' => $targetUserId,
            'content_type' => 'Text',
            'body' => $body,
            'client_message_id' => (string) Str::uuid(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function sendLike(string $externalUserId, int $userId): array
    {
        return $this->call($externalUserId, 'POST', 'likes', ['user_id' => $userId]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function joinRandomMatch(string $externalUserId, array $payload): array
    {
        return $this->call($externalUserId, 'POST', 'random-match/join', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function leaveRandomMatch(string $externalUserId): array
    {
        return $this->call($externalUserId, 'POST', 'random-match/leave');
    }

    /**
     * @return array<string, mixed>
     */
    public function randomMatchStatus(string $externalUserId): array
    {
        return $this->call($externalUserId, 'GET', 'random-match/status');
    }

    /**
     * Current subscription snapshot (subscription / entitlements / remaining_quotas).
     *
     * @return array<string, mixed>
     */
    public function plansMe(string $externalUserId): array
    {
        return $this->call($externalUserId, 'GET', 'plans/me');
    }

    /**
     * Purchasable plan catalog.
     *
     * @return array<string, mixed>
     */
    public function listPlans(string $externalUserId): array
    {
        return $this->call($externalUserId, 'GET', 'plans');
    }

    /**
     * @return array<string, mixed>
     */
    public function getProfile(string $externalUserId): array
    {
        return $this->call($externalUserId, 'GET', 'profile');
    }

    /**
     * Slim Mini App bootstrap (subscription, entitlements, remaining_quotas, …).
     *
     * @return array<string, mixed>
     */
    public function bootstrap(string $externalUserId): array
    {
        return $this->call($externalUserId, 'GET', 'miniapp/bootstrap');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateProfile(string $externalUserId, array $payload): array
    {
        return $this->call($externalUserId, 'PUT', 'profile', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function referralCode(string $externalUserId): array
    {
        return $this->call($externalUserId, 'GET', 'referral/code');
    }

    /**
     * @return array<string, mixed>
     */
    public function referralRewardsSummary(string $externalUserId): array
    {
        return $this->call($externalUserId, 'GET', 'referral/rewards-summary');
    }

    /**
     * @return array<string, mixed>
     */
    public function aiOnboardingStatus(string $externalUserId): array
    {
        return $this->call($externalUserId, 'GET', 'ai-onboarding/status');
    }

    /**
     * @return array<string, mixed>
     */
    public function aiOnboardingStart(string $externalUserId): array
    {
        return $this->call($externalUserId, 'POST', 'ai-onboarding/start');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function aiOnboardingMessage(string $externalUserId, array $payload): array
    {
        return $this->call($externalUserId, 'POST', 'ai-onboarding/messages', $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function aiOnboardingMatchFeedback(string $externalUserId, array $payload): array
    {
        return $this->call($externalUserId, 'POST', 'ai-onboarding/match-feedback', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function aiOnboardingSkipPhoto(string $externalUserId): array
    {
        return $this->call($externalUserId, 'POST', 'ai-onboarding/photos/skip');
    }

    /**
     * @return array<string, mixed>
     */
    public function aiOnboardingComplete(string $externalUserId): array
    {
        return $this->call($externalUserId, 'POST', 'ai-onboarding/complete');
    }
}
