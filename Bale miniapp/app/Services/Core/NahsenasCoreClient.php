<?php

namespace App\Services\Core;

use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Core\AnonymousLinkClientInterface;
use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Core\DiscoveryClientInterface;
use App\Contracts\Core\ProfileClientInterface;
use App\Contracts\Core\RandomMatchClientInterface;
use App\Contracts\Core\ReferralClientInterface;
use App\Contracts\Core\SafetyClientInterface;
use App\Contracts\Core\SettingsClientInterface;
use App\Contracts\Core\VerificationClientInterface;
use App\Contracts\Core\PlansClientInterface;
use App\DTO\Integration\IntegrationMemberSyncData;

class NahsenasCoreClient
{
    public function __construct(
        private readonly AccountClientInterface $account,
        private readonly ProfileClientInterface $profile,
        private readonly PlansClientInterface $plans,
        private readonly DiscoveryClientInterface $discovery,
        private readonly RandomMatchClientInterface $randomMatch,
        private readonly ChatClientInterface $chat,
        private readonly AnonymousLinkClientInterface $anonymousLink,
        private readonly ReferralClientInterface $referral,
        private readonly VerificationClientInterface $verification,
        private readonly SafetyClientInterface $safety,
        private readonly SettingsClientInterface $settings,
    ) {}

    public function me(string $externalUserId, ?IntegrationMemberSyncData $sync = null): array
    {
        return $this->account->me($externalUserId, $sync);
    }

    public function setActivePlatform(string $externalUserId): array
    {
        return $this->account->setActivePlatform($externalUserId);
    }

    public function platformSync(string $externalUserId, IntegrationMemberSyncData $sync): array
    {
        return $this->account->platformSync($externalUserId, $sync);
    }

    public function getProfile(string $externalUserId): array
    {
        return $this->profile->getProfile($externalUserId);
    }

    public function updateProfile(string $externalUserId, array $payload): array
    {
        return $this->profile->updateProfile($externalUserId, $payload);
    }

    public function completeOnboarding(string $externalUserId): array
    {
        return $this->profile->completeOnboarding($externalUserId);
    }

    public function listProvinces(): array
    {
        return $this->profile->listProvinces();
    }

    public function listCities(int $provinceId): array
    {
        return $this->profile->listCities($provinceId);
    }

    public function listPlans(string $externalUserId): array
    {
        return $this->plans->listPlans($externalUserId);
    }

    public function plansMe(string $externalUserId): array
    {
        return $this->plans->getMe($externalUserId);
    }

    public function initiatePlanPurchase(string $externalUserId, int $planPriceId, ?string $returnUrl = null): array
    {
        return $this->plans->initiatePurchase($externalUserId, $planPriceId, $returnUrl);
    }

    public function planPurchaseStatus(string $externalUserId, int $paymentId): array
    {
        return $this->plans->purchaseStatus($externalUserId, $paymentId);
    }

    public function cancelPlanPurchase(string $externalUserId, int $paymentId): array
    {
        return $this->plans->cancelPurchase($externalUserId, $paymentId);
    }

    public function discoveryMeta(string $externalUserId): array
    {
        return $this->discovery->discoveryMeta($externalUserId);
    }

    public function discoveryList(string $externalUserId, int $page = 1): array
    {
        return $this->discovery->discoveryList($externalUserId, $page);
    }

    public function discoveryReport(string $externalUserId, int $targetUserId, ?string $reason = null): array
    {
        return $this->discovery->discoveryReport($externalUserId, $targetUserId, $reason);
    }

    public function sendChatRequest(string $externalUserId, int $targetUserId): array
    {
        return $this->discovery->sendChatRequest($externalUserId, $targetUserId);
    }

    public function chatRequestsIncoming(string $externalUserId): array
    {
        return $this->discovery->chatRequestsIncoming($externalUserId);
    }

    public function chatRequestsOutgoing(string $externalUserId): array
    {
        return $this->discovery->chatRequestsOutgoing($externalUserId);
    }

    public function acceptChatRequest(string $externalUserId, int $requestId): array
    {
        return $this->discovery->acceptChatRequest($externalUserId, $requestId);
    }

    public function rejectChatRequest(string $externalUserId, int $requestId): array
    {
        return $this->discovery->rejectChatRequest($externalUserId, $requestId);
    }

    public function cancelChatRequest(string $externalUserId, int $requestId): array
    {
        return $this->discovery->cancelChatRequest($externalUserId, $requestId);
    }

    public function joinRandomMatch(string $externalUserId, array $payload): array
    {
        return $this->randomMatch->joinRandomMatch($externalUserId, $payload);
    }

    public function leaveRandomMatch(string $externalUserId): array
    {
        return $this->randomMatch->leaveRandomMatch($externalUserId);
    }

    public function randomMatchStatus(string $externalUserId): array
    {
        return $this->randomMatch->randomMatchStatus($externalUserId);
    }

    public function revealRandomMatch(string $externalUserId, int $sessionId): array
    {
        return $this->randomMatch->revealRandomMatch($externalUserId, $sessionId);
    }

    public function chatActive(string $externalUserId): array
    {
        return $this->chat->chatActive($externalUserId);
    }

    public function chatSessions(string $externalUserId, int $page = 1, int $perPage = 30): array
    {
        return $this->chat->chatSessions($externalUserId, $page, $perPage);
    }

    public function chatSession(string $externalUserId, int $sessionId): array
    {
        return $this->chat->chatSession($externalUserId, $sessionId);
    }

    public function sendChatMessage(string $externalUserId, array $payload): array
    {
        return $this->chat->sendChatMessage($externalUserId, $payload);
    }

    public function listChatMessages(string $externalUserId, array $query): array
    {
        return $this->chat->listChatMessages($externalUserId, $query);
    }

    public function markSessionRead(string $externalUserId, int $sessionId, int $lastReadMessageId): array
    {
        return $this->chat->markSessionRead($externalUserId, $sessionId, $lastReadMessageId);
    }

    public function pinSession(string $externalUserId, int $sessionId): array
    {
        return $this->chat->pinSession($externalUserId, $sessionId);
    }

    public function unpinSession(string $externalUserId, int $sessionId): void
    {
        $this->chat->unpinSession($externalUserId, $sessionId);
    }

    public function setMessageReaction(string $externalUserId, int $messageId, string $emoji): array
    {
        return $this->chat->setMessageReaction($externalUserId, $messageId, $emoji);
    }

    public function removeMessageReaction(string $externalUserId, int $messageId): void
    {
        $this->chat->removeMessageReaction($externalUserId, $messageId);
    }

    public function shareProfile(string $externalUserId, int $sessionId): array
    {
        return $this->chat->shareProfile($externalUserId, $sessionId);
    }

    public function anonymousLinkResolve(string $slug): array
    {
        return $this->anonymousLink->anonymousLinkResolve($slug);
    }

    public function anonymousLinkSend(array $payload, ?string $externalUserId = null): array
    {
        return $this->anonymousLink->anonymousLinkSend($payload, $externalUserId);
    }

    public function anonymousLinkMyLink(string $externalUserId): array
    {
        return $this->anonymousLink->anonymousLinkMyLink($externalUserId);
    }

    public function anonymousLinkInbox(string $externalUserId): array
    {
        return $this->anonymousLink->anonymousLinkInbox($externalUserId);
    }

    public function anonymousLinkOutbox(string $externalUserId): array
    {
        return $this->anonymousLink->anonymousLinkOutbox($externalUserId);
    }

    public function anonymousLinkThread(string $externalUserId, int $threadId): array
    {
        return $this->anonymousLink->anonymousLinkThread($externalUserId, $threadId);
    }

    public function anonymousLinkViewMessage(string $externalUserId, int $messageId): array
    {
        return $this->anonymousLink->anonymousLinkViewMessage($externalUserId, $messageId);
    }

    public function anonymousLinkLike(string $externalUserId, int $messageId): array
    {
        return $this->anonymousLink->anonymousLinkLike($externalUserId, $messageId);
    }

    public function anonymousLinkReply(string $externalUserId, int $threadId, array $payload): array
    {
        return $this->anonymousLink->anonymousLinkReply($externalUserId, $threadId, $payload);
    }

    public function anonymousLinkBlocks(string $externalUserId): array
    {
        return $this->anonymousLink->anonymousLinkBlocks($externalUserId);
    }

    public function anonymousLinkBlock(string $externalUserId, string $senderKey): array
    {
        return $this->anonymousLink->anonymousLinkBlock($externalUserId, $senderKey);
    }

    public function anonymousLinkUnblock(string $externalUserId, string $senderKey): void
    {
        $this->anonymousLink->anonymousLinkUnblock($externalUserId, $senderKey);
    }

    public function uploadChatMedia(
        string $externalUserId,
        mixed $fileContents,
        string $fileName,
        ?string $mimeType = null,
        ?string $mediaKind = null,
    ): array {
        return $this->chat->uploadChatMedia($externalUserId, $fileContents, $fileName, $mimeType, $mediaKind);
    }

    public function referralCode(string $externalUserId): array
    {
        return $this->referral->referralCode($externalUserId);
    }

    public function referralApply(string $externalUserId, string $code): array
    {
        return $this->referral->referralApply($externalUserId, $code);
    }

    public function referralInvites(string $externalUserId): array
    {
        return $this->referral->referralInvites($externalUserId);
    }

    public function referralRewardsSummary(string $externalUserId): array
    {
        return $this->referral->referralRewardsSummary($externalUserId);
    }

    public function verificationStart(string $externalUserId): array
    {
        return $this->verification->verificationStart($externalUserId);
    }

    public function verificationSubmit(string $externalUserId, array $payload): array
    {
        return $this->verification->verificationSubmit($externalUserId, $payload);
    }

    public function verificationStatus(string $externalUserId): array
    {
        return $this->verification->verificationStatus($externalUserId);
    }

    public function safetyBlocks(string $externalUserId): array
    {
        return $this->safety->safetyBlocks($externalUserId);
    }

    public function safetyBlock(string $externalUserId, int $userId): array
    {
        return $this->safety->safetyBlock($externalUserId, $userId);
    }

    public function safetyUnblock(string $externalUserId, int $userId): void
    {
        $this->safety->safetyUnblock($externalUserId, $userId);
    }

    public function settingsGet(string $externalUserId): array
    {
        return $this->settings->settingsGet($externalUserId);
    }

    public function settingsUpdate(string $externalUserId, array $payload): array
    {
        return $this->settings->settingsUpdate($externalUserId, $payload);
    }

    public function notificationsList(string $externalUserId): array
    {
        return $this->settings->notificationsList($externalUserId);
    }

    public function notificationMarkRead(string $externalUserId, int $notificationId): array
    {
        return $this->settings->notificationMarkRead($externalUserId, $notificationId);
    }
}
