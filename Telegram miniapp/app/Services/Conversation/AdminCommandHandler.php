<?php

namespace App\Services\Conversation;

use App\DTO\Telegram\TelegramUpdateData;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Services\Admin\AdminPayStatsService;
use App\Services\Support\SupportAdminRegistry;

/**
 * Admin-only bot commands (support desk chat ids).
 */
class AdminCommandHandler
{
    public function __construct(
        private readonly SupportAdminRegistry $admins,
        private readonly AdminPayStatsService $payStats,
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    public function handles(TelegramUpdateData $update): bool
    {
        if ($update->type !== 'message' || $update->text === null) {
            return false;
        }

        if (! $this->admins->isAdmin($update->externalUserId)) {
            return false;
        }

        $command = $this->normalizeCommand($update->text);

        return $command === '/pay';
    }

    public function handle(TelegramUpdateData $update): void
    {
        $this->telegram->sendMessage(
            $update->externalUserId,
            $this->payStats->buildReportText(),
        );
    }

    private function normalizeCommand(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        // "/pay@BotName" or "/pay"
        $first = explode(' ', $text, 2)[0];
        $first = explode('@', $first, 2)[0];

        return mb_strtolower($first);
    }
}
