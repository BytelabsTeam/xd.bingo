<?php

namespace App\Services\Telegram;

use App\Enums\MessageContentType;

/**
 * Central home for general Telegram bot notification copy.
 * Support and payment keep their own message classes.
 */
class BotMessages
{
    public static function defaultUserName(): string
    {
        return 'یک کاربر';
    }

    public static function anonymousUserName(): string
    {
        return 'ناشناس';
    }

    public static function defaultLikeSenderName(): string
    {
        return 'یکی';
    }

    /** First of two ChatMessageReceived Telegram messages. */
    public static function chatMessageEmoji(string $contentType = 'Text'): string
    {
        return $contentType === MessageContentType::Media->value
            ? '📎'
            : '💬';
    }

    /** Second of two ChatMessageReceived Telegram messages (HTML parse_mode). */
    public static function chatMessage(string $senderName, string $contentType, ?string $body = null): string
    {
        $name = self::escapeHtml($senderName !== '' ? $senderName : self::defaultUserName());
        $quoted = self::escapeHtml(self::chatMessageQuotedBody($contentType, $body));

        return "{$name} بهت پیام جدید ارسال کرده:\n<blockquote>{$quoted}</blockquote>";
    }

    public static function chatMessagePreview(string $contentType): string
    {
        return $contentType === MessageContentType::Media->value
            ? '📎 یک رسانه'
            : 'پیام جدید';
    }

    private static function chatMessageQuotedBody(string $contentType, ?string $body): string
    {
        $text = trim((string) $body);

        if ($text !== '') {
            return self::truncateQuotedBody($text);
        }

        return self::chatMessagePreview($contentType);
    }

    private static function truncateQuotedBody(string $text, int $maxChars = 500): string
    {
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $maxChars - 1)).'…';
    }

    private static function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function openChatButton(): string
    {
        return 'باز کردن گفتگو';
    }

    /** Contract 5.21.0 — pending DirectChat request for the recipient. */
    public static function viewDirectChatRequestButton(): string
    {
        return 'مشاهده درخواست';
    }

    /** Contract 5.21.0 — pending gate body (no quick-reply, HTML parse_mode). */
    public static function directChatPendingRequest(
        string $senderName,
        string $contentType = 'Text',
        ?string $body = null,
    ): string {
        $name = self::escapeHtml($senderName !== '' ? $senderName : self::defaultUserName());
        $quoted = self::escapeHtml(self::chatMessageQuotedBody($contentType, $body));

        return implode("\n", [
            "{$name} بهت پیام مستقیم ارسال کرده:",
            "<blockquote>{$quoted}</blockquote>",
            'برای پذیرش یا رد، مینی‌اپ رو باز کن.',
        ]);
    }

    public static function replyToChatButton(): string
    {
        return 'پاسخ دادن';
    }

    public static function replyPrompt(): string
    {
        return 'متن پاسختو بنویس (می‌تونی عکس، ویس، ویدیو یا فایل هم بفرستی).';
    }

    public static function cancelReplyButton(): string
    {
        return 'لغو پاسخ';
    }

    public static function replyCancelled(): string
    {
        return 'پاسخ لغو شد.';
    }

    public static function replySent(): string
    {
        return 'پاسخت ارسال شد.';
    }

    public static function replySendFailed(): string
    {
        return 'ارسال پاسخ ممکن نشد. کمی بعد دوباره امتحان کن یا از مینی‌اپ بفرست.';
    }

    public static function replyUnsupportedMedia(): string
    {
        return 'این نوع رسانه پشتیبانی نمی‌شود. متن، عکس، ویس، ویدیو یا فایل بفرست — یا «لغو پاسخ» را بزن.';
    }

    public static function startChatButton(): string
    {
        return 'شروع گفتگو';
    }

    public static function openMiniAppButton(): string
    {
        return 'باز کردن مینی‌اپ';
    }

    public static function matchFound(): string
    {
        return implode("\n\n", [
            '🎉 هم‌صحبت پیدا شد!',
            'یه نفر منتظر گفتگو با توئه. برای شروع گفتگو مینی‌اپ را باز کن 👇',
        ]);
    }

    public static function chatRequestReceived(string $senderName): string
    {
        return implode("\n\n", [
            '💬 درخواست چت جدید',
            "{$senderName} می‌خواهد با شما گفتگو کند.",
            'برای دیدن پروفایل و پاسخ‌دادن، روی دکمه زیر بزنید',
        ]);
    }

    public static function viewProfileButton(): string
    {
        return 'مشاهده پروفایل';
    }

    public static function chatRequestAccepted(): string
    {
        return "✅ درخواست گفتگوی شما پذیرفته شد!\n\nبرای شروع گفتگو مینی‌اپ را باز کنید 👇";
    }

    public static function chatRequestStatus(string $status): string
    {
        return match (strtolower($status)) {
            'rejected' => 'درخواست شما رد شد.',
            'cancelled' => 'درخواست گفتگو لغو شد.',
            'expired' => 'درخواست گفتگو منقضی شد.',
            default => 'وضعیت درخواست گفتگو به‌روزرسانی شد.',
        };
    }

    public static function anonymousMessageReceived(): string
    {
        return 'پیام ناشناس جدید در صندوق ورودی شماست.';
    }

    public static function anonymousMessageViewButton(): string
    {
        return 'مشاهده';
    }

    public static function walletBalanceChanged(int $amount): string
    {
        return 'موجودی کیف پول به‌روز شد: '.$amount.' سکه';
    }

    public static function profileRevealed(): string
    {
        return 'هم‌صحبت شما پروفایل را در چت تصادفی آشکار کرد.';
    }

    /**
     * Contract 10.0.0 — progress toast for a successful invite (no plan grant).
     *
     * @param  array{milestone_key?: string, plan_code?: string, threshold?: int, remaining?: int}|null  $nextMilestone
     */
    public static function referralQualified(int $qualifiedCount, ?array $nextMilestone = null): string
    {
        $count = max(0, $qualifiedCount);
        $lines = [
            '🎉 یک دعوت موفق ثبت شد.',
            'تعداد دعوت‌های موفق: '.$count,
        ];

        if ($nextMilestone === null) {
            $lines[] = 'همه پاداش‌های دعوت فعال شد.';

            return implode("\n", $lines);
        }

        $remaining = max(0, (int) ($nextMilestone['remaining'] ?? 0));
        $plan = self::referralPlanLabel((string) ($nextMilestone['plan_code'] ?? $nextMilestone['milestone_key'] ?? 'pro'));
        $lines[] = $remaining.' دعوت تا پلن '.$plan;

        return implode("\n", $lines);
    }

    /**
     * Contract 10.0.0 — plan activated via referral milestone.
     */
    public static function referralMilestoneReached(
        string $planCode,
        ?string $ctaKey = null,
        ?array $nextMilestone = null,
    ): string {
        $plan = self::referralPlanLabel($planCode);
        $cta = self::referralMilestoneCta($ctaKey, $plan, $nextMilestone);

        return implode("\n", [
            '🏆 تبریک! پلن '.$plan.' یک‌ماهه از دعوت فعال شد.',
            $cta,
        ]);
    }

    /**
     * @param  array{milestone_key?: string, plan_code?: string, remaining?: int}|null  $nextMilestone
     */
    public static function referralMilestoneCta(
        ?string $ctaKey,
        ?string $planLabel = null,
        ?array $nextMilestone = null,
    ): string {
        return match (trim((string) $ctaKey)) {
            'referral.milestone.cta.next_plus' => 'پلن پرو فعال شد. ۵ دوست دیگر دعوت کن تا پلاس یک‌ماهه بگیری.',
            'referral.milestone.cta.next_ultra' => 'پلن پلاس فعال شد. ۱۰ دوست دیگر دعوت کن تا اولترا یک‌ماهه بگیری.',
            'referral.milestone.cta.complete' => 'پلن اولترا فعال شد. همه پاداش‌های دعوت فعال شد.',
            default => self::referralMilestoneCtaFallback($planLabel, $nextMilestone),
        };
    }

    /**
     * @param  array{milestone_key?: string, plan_code?: string, remaining?: int}|null  $nextMilestone
     */
    private static function referralMilestoneCtaFallback(?string $planLabel, ?array $nextMilestone): string
    {
        if ($nextMilestone === null) {
            return $planLabel
                ? 'پلن '.$planLabel.' فعال شد.'
                : 'پلن دعوت فعال شد.';
        }

        $remaining = max(0, (int) ($nextMilestone['remaining'] ?? 0));
        $nextPlan = self::referralPlanLabel((string) ($nextMilestone['plan_code'] ?? $nextMilestone['milestone_key'] ?? 'pro'));

        return $remaining.' دعوت تا پلن '.$nextPlan;
    }

    public static function referralPlanLabel(string $planCode): string
    {
        return match (strtolower(trim($planCode))) {
            'plus' => 'پلاس',
            'ultra' => 'اولترا',
            default => 'پرو',
        };
    }

    public static function discoveryListRefreshed(): string
    {
        return 'لیست کشف اعضا به‌روزرسانی شد.';
    }

    public static function aiMatchDailyReady(bool $firstPeriodFree): string
    {
        $lines = [
            '✨ مچ‌های روزانه AI آماده‌اند!',
            'برای دیدن پیشنهادهای امروز مینی‌اپ را باز کن 👇',
        ];

        if ($firstPeriodFree) {
            $lines[] = 'اولین لیستت کاملاً رایگانه — همه پروفایل‌ها بدون سکه در دسترس‌اند.';
        }

        return implode("\n\n", $lines);
    }

    public static function aiMatchDailyReadyButton(): string
    {
        return 'مشاهده مچ AI';
    }

    public static function gameStarted(): string
    {
        return implode("\n\n", [
            '🎮 بازی در گفتگو شروع شد.',
            'برای ادامه گفتگو مینی‌اپ را باز کن 👇',
        ]);
    }

    public static function gameEnded(): string
    {
        return '🏁 بازی در گفتگو به پایان رسید.';
    }

    public static function truthOrDareMatchFound(): string
    {
        return implode("\n\n", [
            '🎉 هم‌بازی جرات یا حقیقت پیدا شد!',
            'برای شروع گفتگو مینی‌اپ را باز کن 👇',
        ]);
    }

    public static function likedYou(): string
    {
        return implode("\n\n", [
            '👍 یه نفر لایکت کرده',
            'ببین کی بوده 👇',
        ]);
    }

    public static function viewLikesButton(): string
    {
        return 'مشاهده لایک‌ها';
    }

    /** Contract 6.9.0 — anonymous; never include viewer display name. */
    public static function profileViewed(): string
    {
        return implode("\n\n", [
            '👀 یکی پروفایلت رو دید',
            'بزن ببین کیه 👇',
        ]);
    }

    public static function viewProfileViewsButton(): string
    {
        return 'مشاهده بازدیدها';
    }

    /** Contract 5.11.0 — first of three LikesMatched Telegram messages. */
    public static function likesMatchedEmojiParty(): string
    {
        return '🎉';
    }

    /** Contract 5.11.0 — second of three LikesMatched Telegram messages. */
    public static function likesMatchedEmojiHearts(): string
    {
        return '👍';
    }

    /** Contract 5.11.0 — third LikesMatched Telegram message body. */
    public static function likesMatched(string $name): string
    {
        return "تبریک \nشما با \"{$name}\" مچ شدید😃\n\nدر نگاه اول جفتتون از همدیگه خوشتون اومده \nچت کنید ببینید آیا میتونید دوستای خوبی برای همدیگه باشید؟";
    }

    /** Contract 6.1.0 — admin panel login OTP (do not log the code). */
    public static function adminLoginOtp(string $code, ?string $expiresAt = null): string
    {
        $lines = [
            '🔐 کد ورود پنل ادمین:',
            $code,
        ];

        if ($expiresAt !== null && $expiresAt !== '') {
            $lines[] = '';
            $lines[] = 'این کد تا '.$expiresAt.' معتبر است.';
        }

        return implode("\n", $lines);
    }
}
