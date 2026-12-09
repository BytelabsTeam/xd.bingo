<?php

namespace App\Services\BotProduct;

/**
 * Reply-keyboard labels for the preview bot product menu.
 * Exact string match against inbound Telegram message text.
 */
final class BotMenuLabels
{
    public const CONNECT = '🔮 به یه ناشناس وصلم کن';

    public const SEARCH = '🔍 جستجو';

    public const PLANS = '💎 اشتراک و پلن‌ها';

    public const PROFILE = '👤 پروفایل';

    public const REFERRAL = '🎁 دعوت دوستان — پلن رایگان';

    public const OPEN_APP = '🚀 باز کردن مینی‌اپ';

    public const CANCEL_SEARCH = '❌ لغو جستجو';

    public const LEAVE_CHAT = '🚪 خروج از گفتگو';

    public const BACK_MENU = '🏠 منوی اصلی';

    /** @return list<string> */
    public static function featureButtons(): array
    {
        return [
            self::CONNECT,
            self::SEARCH,
            self::PLANS,
            self::PROFILE,
            self::REFERRAL,
        ];
    }

    /** @return list<string> */
    public static function allTextButtons(): array
    {
        return [
            ...self::featureButtons(),
            self::CANCEL_SEARCH,
            self::LEAVE_CHAT,
            self::BACK_MENU,
        ];
    }

    public static function isFeatureButton(string $text): bool
    {
        return in_array($text, self::featureButtons(), true);
    }

    public static function isKnownButton(string $text): bool
    {
        return in_array($text, self::allTextButtons(), true);
    }
}
