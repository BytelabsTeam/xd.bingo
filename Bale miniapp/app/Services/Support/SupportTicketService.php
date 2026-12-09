<?php

namespace App\Services\Support;

use App\Contracts\Core\AdminStatsClientInterface;
use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Core\SupportClientInterface;
use App\Contracts\Support\SupportTicketStoreInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Support\SupportTicket;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Services\Payment\PaymentMessages;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Orchestrates the human-support desk over Telegram.
 *
 * Core support session APIs are best-effort: Telegram relay must keep working
 * even when Core is slow or unavailable.
 */
class SupportTicketService
{
    public const BEGIN_CALLBACK = 'support:begin';

    public const CANCEL_CALLBACK = 'support:cancel';

    public const INFO_CALLBACK = 'support:info';

    public const REPLY_CALLBACK_PREFIX = 'support:reply:';

    public const FAILED_PAYMENTS_CALLBACK_PREFIX = 'support:failpay:';

    public const CONFIRM_PAYMENT_CALLBACK_PREFIX = 'support:okpay:';

    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly SupportTicketStoreInterface $store,
        private readonly SupportAdminRegistry $admins,
        private readonly SupportAgentRegistry $agents,
        private readonly SupportClientInterface $support,
        private readonly ChatClientInterface $chat,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly BotMenuBuilder $menu,
        private readonly SupportMemberSnapshotLoader $snapshots,
        private readonly AdminStatsClientInterface $adminApi,
    ) {}

    public function rememberUserSession(string $externalUserId, int $sessionId): void
    {
        if ($sessionId > 0) {
            $this->store->putUserSessionId($externalUserId, $sessionId);
        }
    }

    public function acknowledgeCallback(string $callbackQueryId): void
    {
        $this->telegram->answerCallbackQuery($callbackQueryId);
    }

    /**
     * Arm awaiting state and prompt the user in bot chat.
     *
     * @param  bool  $resolveCoreSession  When false (Mini App contact), skip retired
     *                                    GET /support/session — Telegram hand-off only.
     */
    public function beginTicket(string $externalUserId, bool $resolveCoreSession = true): void
    {
        if ($resolveCoreSession) {
            $this->rememberUserSession($externalUserId, $this->resolveUserSessionId($externalUserId));
        }
        $this->store->markUserAwaiting($externalUserId);

        $this->telegram->sendMessage(
            $externalUserId,
            SupportMessages::userPrompt(),
            ['reply_markup' => $this->keyboard->inlineKeyboard([
                [['text' => '❌ انصراف', 'callback_data' => self::CANCEL_CALLBACK]],
            ])],
        );
    }

    public function cancelByUser(TelegramUpdateData $update): void
    {
        $this->store->clearUserAwaiting($update->externalUserId);

        if ($update->messageId !== null) {
            $this->telegram->editMessageText(
                $update->externalUserId,
                $update->messageId,
                SupportMessages::userCancelled(),
            );
        } else {
            $this->telegram->sendMessage($update->externalUserId, SupportMessages::userCancelled());
        }

        if ($update->callbackQueryId !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId);
        }
    }

    public function submitUserMessage(TelegramUpdateData $update): void
    {
        $message = $this->resolveMessageBody($update);
        $photoFileId = $update->photoFileId;

        if ($message === '' && $photoFileId === null) {
            $this->telegram->sendMessage($update->externalUserId, SupportMessages::emptyUserMessage());

            return;
        }

        $this->store->clearUserAwaiting($update->externalUserId);

        $userName = $this->resolveName($update->from);
        $sessionId = $this->resolveUserSessionId($update->externalUserId);
        $bodyForCore = $message !== '' ? $message : '📷 [تصویر]';
        $snapshot = $this->snapshots->load($update->externalUserId);
        $canForward = $update->messageId !== null;

        $this->tryPersistToCore($update->externalUserId, $bodyForCore);

        $adminText = SupportMessages::adminTicket($this->adminTicketContext(
            $update,
            $userName,
            $bodyForCore,
            $photoFileId !== null,
            $snapshot,
            forwarded: $canForward,
        ));

        $ticket = new SupportTicket(
            id: (string) Str::random(12),
            userExternalId: $update->externalUserId,
            userName: $userName,
            message: $bodyForCore,
            adminText: $adminText,
            sessionId: $sessionId > 0 ? $sessionId : null,
        );

        $ticket = $ticket->withAdminMessages($this->fanOutToAdmins(
            $ticket,
            $snapshot,
            fromChatId: $update->externalUserId,
            sourceMessageId: $update->messageId,
            photoFileId: $canForward ? null : $photoFileId,
        ));
        $this->store->putTicket($ticket);

        $this->telegram->sendMessage(
            $update->externalUserId,
            SupportMessages::userSubmitted(),
            $this->menu->buildOpenAppButton(),
        );
    }

    public function beginAdminReply(TelegramUpdateData $update, string $ticketId): void
    {
        $ticket = $this->store->findTicket($ticketId);

        if ($ticket === null) {
            $this->alertAdmin($update, SupportMessages::adminTicketExpired());

            return;
        }

        $this->store->setAdminReplying($update->externalUserId, $ticketId);

        if ($update->callbackQueryId !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId);
        }

        $this->telegram->sendMessage(
            $update->externalUserId,
            SupportMessages::adminReplyPrompt(),
            ['reply_markup' => $this->keyboard->forceReply(SupportMessages::adminReplyPrompt())],
        );
    }

    public function showFailedPayments(TelegramUpdateData $update, string $ticketId): void
    {
        $ticket = $this->store->findTicket($ticketId);

        if ($ticket === null) {
            $this->alertAdmin($update, SupportMessages::adminTicketExpired());

            return;
        }

        if ($update->callbackQueryId !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId);
        }

        $snapshot = $this->snapshots->load($ticket->userExternalId);
        $coreUserId = (int) ($snapshot['core_user_id'] ?? 0);

        if ($coreUserId <= 0) {
            $this->telegram->sendMessage(
                $update->externalUserId,
                PaymentMessages::paymentConfirmFailed('شناسه کاربر Core پیدا نشد.'),
            );

            return;
        }

        try {
            $payments = $this->adminApi->memberPayments($coreUserId, [
                'Failed',
                'Pending',
                'Expired',
                'Canceled',
            ], 10);
        } catch (\Throwable $e) {
            Log::warning('support_failed_payments_list_failed', [
                'ticket_id' => $ticketId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $update->externalUserId,
                PaymentMessages::paymentConfirmFailed($e->getMessage()),
            );

            return;
        }

        $open = array_values(array_filter(
            $payments,
            static fn (array $row): bool => (($row['status'] ?? '') !== 'Paid'),
        ));

        if ($open === []) {
            $this->telegram->sendMessage($update->externalUserId, PaymentMessages::noFailedPayments());

            return;
        }

        $rows = [];
        foreach ($open as $payment) {
            $id = (int) ($payment['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $amount = number_format((int) ($payment['amount_irr'] ?? 0), 0, '.', ',');
            $status = (string) ($payment['status'] ?? '');
            $rows[] = [[
                'text' => $this->buttonLabel("✅ تأیید #{$id} · {$amount} ریال ({$status})"),
                'callback_data' => self::CONFIRM_PAYMENT_CALLBACK_PREFIX.$id,
            ]];
        }

        $this->telegram->sendMessage(
            $update->externalUserId,
            PaymentMessages::failedPaymentsList($ticket->userName, $ticket->userExternalId, $open),
            ['reply_markup' => $this->keyboard->inlineKeyboard($rows)],
        );
    }

    public function confirmFailedPayment(TelegramUpdateData $update, int $paymentId): void
    {
        if ($update->callbackQueryId !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId, [
                'text' => 'در حال تأیید…',
            ]);
        }

        $claimKey = $this->paymentConfirmClaimKey($paymentId);
        if (! Cache::add($claimKey, $update->externalUserId, now()->addDays(30))) {
            $this->telegram->sendMessage(
                $update->externalUserId,
                PaymentMessages::paymentAlreadyPaid(),
            );

            return;
        }

        try {
            $payment = $this->adminApi->markPaymentPaid($paymentId);
        } catch (BusinessRuleException $e) {
            if ($this->isAlreadyPaidError($e->getMessage())) {
                $this->telegram->sendMessage(
                    $update->externalUserId,
                    PaymentMessages::paymentAlreadyPaid(),
                );

                return;
            }

            Cache::forget($claimKey);
            Log::warning('support_confirm_payment_failed', [
                'payment_id' => $paymentId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $update->externalUserId,
                PaymentMessages::paymentConfirmFailed($e->getMessage()),
            );

            return;
        } catch (\Throwable $e) {
            Cache::forget($claimKey);
            Log::warning('support_confirm_payment_failed', [
                'payment_id' => $paymentId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $update->externalUserId,
                PaymentMessages::paymentConfirmFailed($e->getMessage()),
            );

            return;
        }

        if (PaymentStatus::fromRaw($payment['status'] ?? null)->isPaid()
            && ($payment['already_paid'] ?? false) === true
        ) {
            $this->telegram->sendMessage(
                $update->externalUserId,
                PaymentMessages::paymentAlreadyPaid(),
            );

            return;
        }

        $adminName = $this->resolveName($update->from);
        $this->telegram->sendMessage(
            $update->externalUserId,
            PaymentMessages::adminPayment([
                ...$payment,
                'payment_id' => $payment['id'] ?? $paymentId,
                'status' => $payment['status'] ?? PaymentStatus::Paid->value,
                'confirmed_by' => $adminName.' ('.$update->externalUserId.')',
            ], '✅ پرداخت به‌صورت دستی تأیید شد'),
        );
    }

    private function paymentConfirmClaimKey(int $paymentId): string
    {
        return 'support:payment:confirmed:'.$paymentId;
    }

    private function isAlreadyPaidError(string $message): bool
    {
        $normalized = mb_strtolower($message);

        return str_contains($normalized, 'already')
            || str_contains($normalized, 'already paid')
            || str_contains($message, 'قبلا')
            || str_contains($message, 'از قبل')
            || str_contains($message, 'تأیید شده');
    }

    public function deliverAdminReply(TelegramUpdateData $update): void
    {
        $ticketId = $this->store->getAdminReplyingTicketId($update->externalUserId);
        $this->store->clearAdminReplying($update->externalUserId);

        $ticket = $ticketId !== null ? $this->store->findTicket($ticketId) : null;

        if ($ticket === null) {
            $this->telegram->sendMessage($update->externalUserId, SupportMessages::adminTicketExpired());

            return;
        }

        $replyText = $this->resolveMessageBody($update);
        $photoFileId = $update->photoFileId;

        if ($replyText === '' && $photoFileId === null) {
            $this->store->setAdminReplying($update->externalUserId, (string) $ticketId);
            $this->telegram->sendMessage($update->externalUserId, SupportMessages::emptyUserMessage());

            return;
        }

        $this->deliverReplyToUser($ticket, $update, $replyText, $photoFileId);

        $adminName = $this->resolveName($update->from);
        $this->notifyPeerAdminsOfReply(
            $ticket,
            adminChatId: $update->externalUserId,
            adminName: $adminName,
            replyText: $replyText,
            photoFileId: $photoFileId,
        );

        $this->telegram->sendMessage($update->externalUserId, SupportMessages::adminReplyDelivered());
    }

    /**
     * Fan out a Core webhook to Telegram admins (bot reply UX).
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyAdminsOfUserMessage(string $userExternalId, array $data): void
    {
        $body = trim((string) ($data['body'] ?? $data['preview'] ?? ''));
        if ($body === '') {
            return;
        }

        $sessionId = (int) ($data['session_id'] ?? 0);
        if ($sessionId > 0) {
            $this->rememberUserSession($userExternalId, $sessionId);
        }

        $snapshot = $this->snapshots->load($userExternalId);

        $adminText = SupportMessages::adminTicket([
            'name' => $userExternalId,
            'username' => '',
            'external_id' => $userExternalId,
            'language' => '',
            'is_premium' => null,
            'message' => $body,
            'has_photo' => false,
            'forwarded' => false,
            ...$snapshot,
        ]);

        $ticket = new SupportTicket(
            id: (string) Str::random(12),
            userExternalId: $userExternalId,
            userName: $userExternalId,
            message: $body,
            adminText: $adminText,
            sessionId: $sessionId > 0 ? $sessionId : null,
        );

        $ticket = $ticket->withAdminMessages($this->fanOutToAdmins($ticket, $snapshot));
        $this->store->putTicket($ticket);
    }

    private function deliverReplyToUser(
        SupportTicket $ticket,
        TelegramUpdateData $update,
        string $replyText,
        ?string $photoFileId,
    ): void {
        $bodyForCore = $replyText !== '' ? $replyText : '📷 [تصویر]';

        if ($photoFileId !== null) {
            $this->telegram->sendPhoto(
                $ticket->userExternalId,
                $photoFileId,
                [
                    'caption' => SupportMessages::userReply($replyText),
                    ...$this->menu->buildOpenAppButton(),
                ],
            );

            return;
        }

        $sessionId = $ticket->sessionId ?? $this->resolveUserSessionId($ticket->userExternalId);
        $agentExternalId = $this->agents->externalUserIdForAdmin($update->externalUserId);

        if ($sessionId > 0 && $agentExternalId !== null) {
            try {
                $this->chat->sendChatMessage($agentExternalId, [
                    'session_id' => $sessionId,
                    'content_type' => 'Text',
                    'body' => $bodyForCore,
                ]);

                return;
            } catch (\Throwable $e) {
                Log::warning('support_admin_reply_core_failed', [
                    'ticket_id' => $ticket->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->telegram->sendMessage(
            $ticket->userExternalId,
            SupportMessages::userReply($replyText),
            $this->menu->buildOpenAppButton(),
        );
    }

    private function tryPersistToCore(string $externalUserId, string $body): void
    {
        try {
            $this->support->sendMessage($externalUserId, [
                'content_type' => 'Text',
                'body' => $body,
            ]);
        } catch (\Throwable $e) {
            Log::warning('support_user_message_core_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function resolveUserSessionId(string $externalUserId): int
    {
        $cached = $this->store->getUserSessionId($externalUserId);
        if ($cached !== null && $cached > 0) {
            return $cached;
        }

        try {
            $session = $this->support->resolveSession($externalUserId);
            $sessionId = (int) ($session['id'] ?? 0);
            $this->rememberUserSession($externalUserId, $sessionId);

            return $sessionId;
        } catch (\Throwable $e) {
            Log::warning('support_resolve_session_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<array{chat_id: int|string, message_id: int}>
     */
    private function fanOutToAdmins(
        SupportTicket $ticket,
        array $snapshot = [],
        int|string|null $fromChatId = null,
        ?int $sourceMessageId = null,
        ?string $photoFileId = null,
    ): array {
        $params = ['reply_markup' => $this->buildAdminTicketKeyboard($ticket->id, $snapshot)];

        $messages = [];

        foreach ($this->admins->all() as $adminChatId) {
            if ($fromChatId !== null && $sourceMessageId !== null) {
                try {
                    $this->telegram->forwardMessage($adminChatId, $fromChatId, $sourceMessageId);
                } catch (\Throwable $e) {
                    Log::warning('support_forward_failed', [
                        'admin_chat_id' => $adminChatId,
                        'from_chat_id' => $fromChatId,
                        'message_id' => $sourceMessageId,
                        'message' => $e->getMessage(),
                    ]);

                    if ($photoFileId !== null) {
                        $this->telegram->sendPhoto($adminChatId, $photoFileId);
                    }
                }
            } elseif ($photoFileId !== null) {
                $this->telegram->sendPhoto($adminChatId, $photoFileId);
            }

            $sent = $this->telegram->sendMessage($adminChatId, $ticket->adminText, $params);
            $messageId = $sent['message_id'] ?? null;

            if ($messageId !== null) {
                $messages[] = ['chat_id' => $adminChatId, 'message_id' => (int) $messageId];
            }
        }

        if ($messages === []) {
            Log::warning('support_fanout_no_admins', [
                'ticket_id' => $ticket->id,
                'hint' => 'Set TELEGRAM_SUPPORT_ADMIN_CHAT_IDS in .env',
            ]);
        }

        return $messages;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function buildAdminTicketKeyboard(string $ticketId, array $snapshot): array
    {
        $rows = [];

        if (array_key_exists('plan_name', $snapshot) && $snapshot['plan_name'] !== null && $snapshot['plan_name'] !== '') {
            $rows[] = [[
                'text' => $this->buttonLabel('💎 '.(string) $snapshot['plan_name']),
                'callback_data' => self::INFO_CALLBACK,
            ]];
        }

        if (array_key_exists('is_verified', $snapshot) && $snapshot['is_verified'] !== null) {
            $rows[] = [[
                'text' => $this->buttonLabel($snapshot['is_verified'] ? '✅ تأیید‌شده' : '⛔ تأیید نشده'),
                'callback_data' => self::INFO_CALLBACK,
            ]];
        }

        $gender = trim((string) ($snapshot['gender_label'] ?? ''));
        $age = $snapshot['age'] ?? null;
        if ($gender !== '' || $age !== null) {
            $label = trim($gender.($age !== null ? ($gender !== '' ? ' · ' : '').$age.'س' : ''));
            if ($label !== '') {
                $rows[] = [[
                    'text' => $this->buttonLabel($label),
                    'callback_data' => self::INFO_CALLBACK,
                ]];
            }
        }

        $location = trim(implode('، ', array_filter([
            (string) ($snapshot['province'] ?? ''),
            (string) ($snapshot['city'] ?? ''),
        ])));
        if ($location !== '') {
            $rows[] = [[
                'text' => $this->buttonLabel('📍 '.$location),
                'callback_data' => self::INFO_CALLBACK,
            ]];
        }

        if (array_key_exists('onboarding_completed', $snapshot) && $snapshot['onboarding_completed'] !== null) {
            $rows[] = [[
                'text' => $this->buttonLabel($snapshot['onboarding_completed'] ? '🏁 آنبوردینگ کامل' : '🏁 آنبوردینگ ناقص'),
                'callback_data' => self::INFO_CALLBACK,
            ]];
        }

        $rows[] = [[
            'text' => '💳 پرداخت‌های ناموفق',
            'callback_data' => self::FAILED_PAYMENTS_CALLBACK_PREFIX.$ticketId,
        ]];

        $rows[] = [[
            'text' => '✍️ پاسخ',
            'callback_data' => self::REPLY_CALLBACK_PREFIX.$ticketId,
        ]];

        return $this->keyboard->inlineKeyboard($rows);
    }

    private function buttonLabel(string $label): string
    {
        return mb_substr($label, 0, 64);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminTicketContext(
        TelegramUpdateData $update,
        string $userName,
        string $message,
        bool $hasPhoto,
        array $snapshot = [],
        bool $forwarded = false,
    ): array {
        $from = $update->from ?? [];

        return [
            'name' => $userName,
            'username' => (string) ($from['username'] ?? ''),
            'external_id' => $update->externalUserId,
            'language' => (string) ($from['language_code'] ?? ''),
            'is_premium' => array_key_exists('is_premium', $from) ? (bool) $from['is_premium'] : null,
            'message' => $message,
            'has_photo' => $hasPhoto,
            'forwarded' => $forwarded,
            ...$snapshot,
        ];
    }

    private function notifyPeerAdminsOfReply(
        SupportTicket $ticket,
        string $adminChatId,
        string $adminName,
        string $replyText,
        ?string $photoFileId,
    ): void {
        $text = SupportMessages::adminPeerReply([
            'admin_name' => $adminName,
            'admin_id' => $adminChatId,
            'user_name' => $ticket->userName,
            'user_id' => $ticket->userExternalId,
            'reply' => $replyText !== '' ? $replyText : ($photoFileId !== null ? '📷 [تصویر]' : ''),
            'has_photo' => $photoFileId !== null,
        ]);

        foreach ($this->admins->all() as $peerChatId) {
            if ((string) $peerChatId === (string) $adminChatId) {
                continue;
            }

            $this->telegram->sendMessage($peerChatId, $text);

            if ($photoFileId !== null) {
                $this->telegram->sendPhoto($peerChatId, $photoFileId);
            }
        }
    }

    private function alertAdmin(TelegramUpdateData $update, string $text): void
    {
        if ($update->callbackQueryId !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId, [
                'text' => $text,
                'show_alert' => true,
            ]);

            return;
        }

        $this->telegram->sendMessage($update->externalUserId, $text);
    }

    private function resolveMessageBody(TelegramUpdateData $update): string
    {
        if ($update->text !== null) {
            return trim($update->text);
        }

        if ($update->caption !== null) {
            return trim($update->caption);
        }

        return '';
    }

    /**
     * @param  array<string, mixed>|null  $from
     */
    private function resolveName(?array $from): string
    {
        if ($from === null) {
            return 'کاربر';
        }

        $name = trim(implode(' ', array_filter([
            $from['first_name'] ?? null,
            $from['last_name'] ?? null,
        ])));

        if ($name !== '') {
            return $name;
        }

        if (! empty($from['username'])) {
            return '@'.$from['username'];
        }

        return 'کاربر';
    }
}
