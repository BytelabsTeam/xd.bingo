<?php

namespace App\Services\Payment;

/**
 * Copy for payment notifications (user + support admins).
 */
class PaymentMessages
{
    /**
     * @param  array<string, mixed>  $context
     */
    public static function userCompleted(array $context): string
    {
        return implode("\n", [
            '✅ پرداخت شما با موفقیت تأیید شد',
            '',
            '💰 مبلغ: '.self::irr($context['amount_irr'] ?? 0).' ریال',
            '🪙 سکه واریز شده: '.self::num((int) ($context['coins'] ?? 0)),
            '🔢 شناسه پرداخت: #'.(int) ($context['payment_id'] ?? 0),
            '',
            'از خرید شما سپاسگزاریم 🙏',
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function adminPayment(array $context, string $title): string
    {
        $name = trim((string) ($context['display_name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($context['user_name'] ?? ''));
        }
        if ($name === '') {
            $name = '—';
        }

        $chatId = (string) ($context['telegram_chat_id']
            ?? $context['chat_id']
            ?? $context['external_user_id']
            ?? '—');

        $lines = [
            $title,
            '',
            '👤 نام: '.$name,
            '🆔 چت آیدی: '.$chatId,
            '💰 مبلغ: '.self::irr($context['amount_irr'] ?? 0).' ریال',
            '🪙 سکه: '.self::num((int) ($context['coins'] ?? 0)),
            '📌 وضعیت: '.self::statusLabel((string) ($context['status'] ?? '')),
            '🔢 شناسه پرداخت: #'.(int) ($context['payment_id'] ?? 0),
        ];

        $gateway = trim((string) ($context['gateway'] ?? ''));
        if ($gateway !== '') {
            $lines[] = '🏦 درگاه: '.$gateway;
        }

        if (! empty($context['confirmed_by'])) {
            $lines[] = '👮 تأییدکننده: '.$context['confirmed_by'];
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<array<string, mixed>>  $payments
     */
    public static function failedPaymentsList(string $userName, string $chatId, array $payments): string
    {
        $lines = [
            '💳 پرداخت‌های ناموفق / باز',
            '',
            '👤 کاربر: '.$userName,
            '🆔 چت آیدی: '.$chatId,
            '',
            'برای تأیید دستی، دکمه مربوط به پرداخت را بزنید:',
        ];

        foreach ($payments as $payment) {
            $lines[] = '• #'.(int) ($payment['id'] ?? 0)
                .' · '.self::statusLabel((string) ($payment['status'] ?? ''))
                .' · '.self::irr($payment['amount_irr'] ?? 0).' ریال'
                .' · '.self::num((int) ($payment['coins'] ?? 0)).' سکه';
        }

        return implode("\n", $lines);
    }

    public static function noFailedPayments(): string
    {
        return '✅ پرداخت ناموفق یا باز برای این کاربر پیدا نشد.';
    }

    public static function paymentConfirmFailed(string $reason): string
    {
        return '❌ تأیید پرداخت ناموفق بود.'."\n".$reason;
    }

    public static function paymentAlreadyPaid(): string
    {
        return 'ℹ️ این پرداخت از قبل تأیید شده است.';
    }

    private static function statusLabel(string $status): string
    {
        return match ($status) {
            'Pending' => 'در انتظار',
            'Paid' => 'پرداخت‌شده',
            'Failed' => 'ناموفق',
            'Expired' => 'منقضی',
            'Canceled' => 'لغو شده',
            default => $status !== '' ? $status : '—',
        };
    }

    private static function irr(mixed $value): string
    {
        return self::num((int) $value);
    }

    private static function num(int $value): string
    {
        return number_format($value, 0, '.', ',');
    }
}
