<?php

namespace App\Services\Support;

/**
 * Central home for every user- and admin-facing string in the support flow.
 * Keeping the copy out of the service keeps the logic readable and the wording
 * easy to tweak.
 */
class SupportMessages
{
    public static function userPrompt(): string
    {
        return implode("\n", [
            '💬 پیام خود را برای تیم پشتیبانی بنویسید و ارسال کنید.',
            'می‌توانید متن یا عکس (با یا بدون کپشن) بفرستید.',
            'ما در اسرع وقت پاسخ شما را همین‌جا می‌دهیم.',
            '',
            'اگر منصرف شدید، دکمه «انصراف» را بزنید.',
        ]);
    }

    public static function userCancelled(): string
    {
        return '✅ درخواست پشتیبانی لغو شد. هر زمان خواستید می‌توانید دوباره اقدام کنید.';
    }

    public static function userSubmitted(): string
    {
        return implode("\n", [
            '✅ پیام شما با موفقیت برای تیم پشتیبانی ارسال شد.',
            'لطفاً منتظر پاسخ بمانید؛ به‌زودی از همین‌جا با شما در تماس خواهیم بود. 🙏',
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function adminTicket(array $context): string
    {
        $lines = [
            '🆘 پیام جدید پشتیبانی',
            '',
            '👤 نام تلگرام: '.$context['name'],
        ];

        $displayName = trim((string) ($context['display_name'] ?? ''));
        if ($displayName !== '') {
            $lines[] = '🪪 نام نمایشی: '.$displayName;
        }

        $username = trim((string) ($context['username'] ?? ''));
        $lines[] = $username !== ''
            ? '🔗 یوزرنیم: @'.$username
            : '🔗 یوزرنیم: —';

        $lines[] = '🆔 شناسه تلگرام: '.$context['external_id'];

        if (! empty($context['core_user_id'])) {
            $lines[] = '🧩 شناسه کاربر Core: '.$context['core_user_id'];
        }

        $language = trim((string) ($context['language'] ?? ''));
        if ($language !== '') {
            $lines[] = '🌐 زبان: '.$language;
        }

        if (array_key_exists('is_premium', $context) && $context['is_premium'] !== null) {
            $lines[] = '⭐️ پرمیوم تلگرام: '.($context['is_premium'] ? 'بله' : 'خیر');
        }

        $lines[] = '';

        if (! empty($context['forwarded'])) {
            $lines[] = '⬆️ پیام کاربر در بالا فوروارد شده است.';
        } elseif (! empty($context['has_photo'])) {
            $lines[] = '📷 پیوست: تصویر';
            $message = (string) ($context['message'] ?? '');
            if ($message !== '' && $message !== '📷 [تصویر]') {
                $lines[] = '💬 کپشن:';
                $lines[] = $message;
            }
        } else {
            $lines[] = '💬 متن پیام:';
            $lines[] = (string) ($context['message'] ?? '');
        }

        return implode("\n", $lines);
    }

    public static function adminReplyPrompt(): string
    {
        return '✍️ پاسخ خود را (متن یا عکس) برای این کاربر بنویسید و ارسال کنید.';
    }

    public static function adminReplyDelivered(): string
    {
        return '✅ پاسخ شما برای کاربر ارسال شد.';
    }

    /**
     * @param  array{
     *     admin_name: string,
     *     admin_id: string,
     *     user_name: string,
     *     user_id: string,
     *     reply: string,
     *     has_photo: bool
     * }  $context
     */
    public static function adminPeerReply(array $context): string
    {
        $lines = [
            '📤 پاسخ پشتیبانی ارسال شد',
            '',
            '👤 پشتیبان: '.$context['admin_name'],
            '🆔 شناسه پشتیبان: '.$context['admin_id'],
            '👤 کاربر: '.$context['user_name'],
            '🆔 شناسه کاربر: '.$context['user_id'],
            '',
        ];

        if (! empty($context['has_photo'])) {
            $lines[] = '📷 پیوست: تصویر';
            $reply = trim((string) ($context['reply'] ?? ''));
            if ($reply !== '') {
                $lines[] = '💬 کپشن پاسخ:';
                $lines[] = $reply;
            }
        } else {
            $lines[] = '💬 متن پاسخ:';
            $lines[] = (string) ($context['reply'] ?? '');
        }

        return implode("\n", $lines);
    }

    public static function adminTicketExpired(): string
    {
        return '⌛️ این تیکت دیگر در دسترس نیست (منقضی شده است).';
    }

    public static function userReply(string $text): string
    {
        $text = trim($text);

        if ($text === '') {
            return '📬 پاسخ تیم پشتیبانی';
        }

        return implode("\n", [
            '📬 پاسخ تیم پشتیبانی:',
            '',
            $text,
        ]);
    }

    public static function emptyUserMessage(): string
    {
        return 'لطفاً یک پیام متنی یا عکس ارسال کنید.';
    }
}
