<?php

namespace App\Services\BotProduct;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Conversation\ConversationContext;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use App\Services\MiniApp\Referral\ReferralResponseMapper;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use Illuminate\Support\Facades\Log;

class BotReferralFlow
{
    public function __construct(
        private readonly BotMemberApi $api,
        private readonly ReferralResponseMapper $referralMapper,
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly BotMenuBuilder $menuBuilder,
    ) {}

    public function show(TelegramConversation $conversation, string $externalUserId): void
    {
        $this->conversations->updateState(
            $conversation,
            ConversationState::ReferralMenu,
            new ConversationContext(['bot_product' => true]),
        );

        try {
            $code = $this->referralMapper->mapCode($this->api->referralCode($externalUserId));
            $summary = $this->referralMapper->mapRewardsSummary(
                $this->api->referralRewardsSummary($externalUserId),
            );
            $hub = [
                'referral_code' => $code['referral_code'] ?? '',
                'share_url' => $code['share_url'] ?? null,
                'qualified_count' => $summary['qualified_count'] ?? 0,
                'next_milestone' => $summary['next_milestone'] ?? null,
            ];
        } catch (\Throwable $e) {
            Log::warning('bot_product_referral_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::referralFailed(),
                $this->menuBuilder->buildPreviewMainMenu(),
            );

            return;
        }

        $codeText = (string) ($hub['referral_code'] ?? '');
        $shareUrl = (string) ($hub['share_url'] ?? '');
        $qualifiedCount = (int) ($hub['qualified_count'] ?? 0);
        $nextMilestone = is_array($hub['next_milestone'] ?? null) ? $hub['next_milestone'] : null;
        $progressLine = $this->formatProgressLine($qualifiedCount, $nextMilestone);

        $lines = [
            '🎁 <b>دعوت دوستان — پلن رایگان</b>',
            'کد دعوتت: <code>'.$this->escape($codeText).'</code>',
            $progressLine,
            '',
            '۵ دعوت → پرو · ۱۰ دعوت → پلاس · ۲۰ دعوت → اولترا (هر کدام یک ماه)',
            'فقط دعوت‌هایی حساب می‌شوند که دوستت آنبوردینگ را کامل کرده باشد.',
        ];

        if ($shareUrl !== '') {
            $lines[] = '';
            $lines[] = $this->escape($shareUrl);
        }

        $params = ['parse_mode' => 'HTML'];
        $rows = [];

        if ($shareUrl !== '') {
            $rows[] = [['text' => '📤 اشتراک‌گذاری لینک', 'url' => $shareUrl]];
        }
        $rows[] = [['text' => '🏠 منوی اصلی', 'callback_data' => 'bp:home']];
        $params['reply_markup'] = $this->keyboard->inlineKeyboard($rows);

        $this->telegram->sendMessage(
            $externalUserId,
            '🎁 دعوت دوستان',
            $this->menuBuilder->buildRemoveReplyKeyboard(),
        );

        $this->telegram->sendMessage(
            $externalUserId,
            implode("\n", $lines),
            $params,
        );
    }

    /**
     * @param  array{milestone_key?: string, plan_code?: string, remaining?: int}|null  $nextMilestone
     */
    private function formatProgressLine(int $qualifiedCount, ?array $nextMilestone): string
    {
        $countLabel = 'دعوت‌های موفق: <b>'.number_format(max(0, $qualifiedCount)).'</b>';

        if ($nextMilestone === null) {
            return $countLabel."\n".'وضعیت: <b>همه پاداش‌ها فعال شد</b>';
        }

        $remaining = max(0, (int) ($nextMilestone['remaining'] ?? 0));
        $planCode = (string) ($nextMilestone['plan_code'] ?? $nextMilestone['milestone_key'] ?? 'pro');
        $plan = match (strtolower($planCode)) {
            'plus' => 'پلاس',
            'ultra' => 'اولترا',
            default => 'پرو',
        };

        return $countLabel."\n".'مانده تا '.$this->escape($plan).': <b>'.number_format($remaining).'</b>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
