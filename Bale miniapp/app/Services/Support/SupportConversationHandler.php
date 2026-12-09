<?php

namespace App\Services\Support;

use App\Contracts\Support\SupportTicketStoreInterface;
use App\DTO\Telegram\TelegramUpdateData;

/**
 * Routes inbound bot updates that belong to the support flow. Returns true when
 * it consumes the update so the orchestrator can stop processing it.
 *
 * Precedence is deliberate: an admin actively composing a reply is handled
 * before a user awaiting-message state, and slash commands always break out of
 * either mode so the user is never trapped.
 */
class SupportConversationHandler
{
    public function __construct(
        private readonly SupportTicketService $service,
        private readonly SupportTicketStoreInterface $store,
        private readonly SupportAdminRegistry $admins,
    ) {}

    public function handle(TelegramUpdateData $update): bool
    {
        if ($update->callbackData !== null) {
            return $this->handleCallback($update);
        }

        if ($update->type === 'message' && ($update->text !== null || $update->photoFileId !== null)) {
            return $this->handleMessage($update);
        }

        return false;
    }

    private function handleCallback(TelegramUpdateData $update): bool
    {
        $data = (string) $update->callbackData;

        if ($data === SupportTicketService::BEGIN_CALLBACK) {
            $this->service->beginTicket($update->externalUserId);

            if ($update->callbackQueryId !== null) {
                $this->service->acknowledgeCallback($update->callbackQueryId);
            }

            return true;
        }

        if ($data === SupportTicketService::INFO_CALLBACK) {
            if ($update->callbackQueryId !== null) {
                $this->service->acknowledgeCallback($update->callbackQueryId);
            }

            return true;
        }

        if ($data === SupportTicketService::CANCEL_CALLBACK) {
            if (! $this->store->isUserAwaiting($update->externalUserId)) {
                return false;
            }

            $this->service->cancelByUser($update);

            return true;
        }

        if (str_starts_with($data, SupportTicketService::REPLY_CALLBACK_PREFIX)) {
            if (! $this->admins->isAdmin($update->externalUserId)) {
                return false;
            }

            $ticketId = substr($data, strlen(SupportTicketService::REPLY_CALLBACK_PREFIX));
            $this->service->beginAdminReply($update, $ticketId);

            return true;
        }

        if (str_starts_with($data, SupportTicketService::FAILED_PAYMENTS_CALLBACK_PREFIX)) {
            if (! $this->admins->isAdmin($update->externalUserId)) {
                return false;
            }

            $ticketId = substr($data, strlen(SupportTicketService::FAILED_PAYMENTS_CALLBACK_PREFIX));
            $this->service->showFailedPayments($update, $ticketId);

            return true;
        }

        if (str_starts_with($data, SupportTicketService::CONFIRM_PAYMENT_CALLBACK_PREFIX)) {
            if (! $this->admins->isAdmin($update->externalUserId)) {
                return false;
            }

            $paymentId = (int) substr($data, strlen(SupportTicketService::CONFIRM_PAYMENT_CALLBACK_PREFIX));
            if ($paymentId <= 0) {
                return false;
            }

            $this->service->confirmFailedPayment($update, $paymentId);

            return true;
        }

        return false;
    }

    private function handleMessage(TelegramUpdateData $update): bool
    {
        $text = trim((string) ($update->text ?? ''));
        $isCommand = $text !== '' && str_starts_with($text, '/');

        if ($this->admins->isAdmin($update->externalUserId)
            && $this->store->getAdminReplyingTicketId($update->externalUserId) !== null
        ) {
            if ($isCommand) {
                $this->store->clearAdminReplying($update->externalUserId);

                return false;
            }

            $this->service->deliverAdminReply($update);

            return true;
        }

        if ($this->store->isUserAwaiting($update->externalUserId)) {
            if ($isCommand) {
                $this->store->clearUserAwaiting($update->externalUserId);

                return false;
            }

            $this->service->submitUserMessage($update);

            return true;
        }

        return false;
    }
}
