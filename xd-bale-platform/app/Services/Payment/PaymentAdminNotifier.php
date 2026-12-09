<?php

namespace App\Services\Payment;

use App\Services\Support\SupportAdminRegistry;
use App\Contracts\Telegram\TelegramMessengerInterface;
use Illuminate\Support\Facades\Log;

/**
 * Fans out payment notices to configured support admin chat ids.
 */
class PaymentAdminNotifier
{
    public function __construct(
        private readonly SupportAdminRegistry $admins,
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function notifyAll(array $context, string $title): void
    {
        if (! $this->admins->hasAdmins()) {
            return;
        }

        $text = PaymentMessages::adminPayment($context, $title);

        foreach ($this->admins->all() as $adminChatId) {
            try {
                $this->telegram->sendMessage($adminChatId, $text);
            } catch (\Throwable $e) {
                Log::warning('payment_admin_notify_failed', [
                    'admin_chat_id' => $adminChatId,
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }
}
