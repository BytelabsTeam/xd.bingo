<?php

namespace App\Services\BotProduct;

use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Services\Telegram\BotMenuBuilder;
use Illuminate\Support\Facades\Log;

class BotOnboardingGate
{
    public function __construct(
        private readonly AccountClientInterface $account,
        private readonly TelegramMessengerInterface $telegram,
        private readonly BotMenuBuilder $menuBuilder,
    ) {}

    public function isCompleted(string $externalUserId): bool
    {
        try {
            $me = $this->account->me($externalUserId);

            return ($me['onboarding_completed'] ?? false) === true;
        } catch (\Throwable $e) {
            Log::warning('bot_product_onboarding_check_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function guideToMiniApp(string $externalUserId): void
    {
        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::onboardingRequired(),
            array_merge(
                $this->menuBuilder->buildOnboardingGateButtons(),
                ['parse_mode' => 'HTML'],
            ),
        );
    }
}
