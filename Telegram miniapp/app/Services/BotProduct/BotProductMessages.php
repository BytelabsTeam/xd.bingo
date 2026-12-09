<?php

namespace App\Services\BotProduct;

final class BotProductMessages
{
    public static function startWelcomeFirstTime(): string
    {
        return implode("\n", [
            '⛽️به ایکسدی خوش اومدی',
            '',
            'من یه ai هستم که کمک ات می‌کنم دوست‌های جدید و پارتنر پیدا کنی.',
            'از همین‌جا آشنا می‌شیم — اگه خواستی مینی‌اپ رو هم باز کن👇',
        ]);
    }

    public static function startWelcomeReturning(): string
    {
        return implode("\n", [
            'سلام 🙃',
            'رو دکمه Find Someone کلیک کن تا مینی اپ باز بشه',
        ]);
    }

    public static function previewWelcome(): string
    {
        return implode("\n\n", [
            '✨ <b>به XD خوش آمدی</b>',
            'از منوی پایین می‌تونی ناشناس وصل شی، جستجو کنی، پلن بگیری و دوستات رو دعوت کنی.',
            'اگه هنوز آنبوردینگ نکردی، اول از مینی‌اپ انجامش بده — بعد همین‌جا ادامه بده 👇',
        ]);
    }

    public static function onboardingRequired(): string
    {
        return implode("\n\n", [
            '🔒 برای استفاده از این بخش، اول آنبوردینگ رو کامل کن.',
            'می‌تونی همین‌جا تو ربات ادامه بدی، یا مینی‌اپ رو باز کنی.',
        ]);
    }

    public static function onboardingAskGreeting(): string
    {
        return 'سلام! خوش اومدی. می‌خوام چند تا سوال ساده ازت بپرسم تا پروفایلت آماده بشه.';
    }

    public static function onboardingAskName(): string
    {
        return 'چه نامی دوست داری توی پروفایلت نشون داده بشه؟';
    }

    public static function onboardingAskGender(): string
    {
        return 'جنسیتت چیه؟';
    }

    public static function onboardingAskBirth(): string
    {
        return 'تاریخ تولدت رو بفرست؛ مثل ۱۳۷۵/۰۵/۱۲';
    }

    public static function onboardingAskPhoto(): string
    {
        return 'یه عکس پروفایل بفرست — ترجیحاً چهره‌ات مشخص باشه.';
    }

    public static function onboardingContinue(): string
    {
        return 'ادامه';
    }

    public static function onboardingPhotoFailed(): string
    {
        return 'آپلود عکس ناموفق بود. دوباره بفرست.';
    }

    public static function onboardingPhotoRejected(): string
    {
        return 'چهره تو این عکس پیدا نشد. یه عکس واضح‌تر بفرست.';
    }

    public static function onboardingPhotoNotSkippable(): string
    {
        return 'حداقل یک عکس لازم است. عکس خودت را بفرست.';
    }

    public static function primaryFaceNudge(): string
    {
        return implode("\n", [
            'هنوز عکس اصلی با چهره نداری؛ تا وقتی ست نشود در دیسکاوری نمایش داده نمی‌شوی.',
            'از مینی‌اپ برو ویرایش پروفایل و عکس با چهره بگذار.',
        ]);
    }

    public static function primaryFaceRequired(): string
    {
        return 'برای این کار باید اول عکس اصلی با چهره بگذاری. از مینی‌اپ ویرایش پروفایل را باز کن.';
    }

    public static function primaryPhotoNeedsFace(): string
    {
        return 'عکس اصلی باید چهره داشته باشد. یک عکس واضح‌تر بفرست یا از مینی‌اپ آپلود کن.';
    }

    public static function onboardingThinking(): string
    {
        return 'در حال فکر کردن…';
    }

    public static function onboardingFinalizing(): string
    {
        return 'دارم پروفایلت رو آماده می‌کنم…';
    }

    public static function onboardingChooseOption(): string
    {
        return 'یکی از گزینه‌ها رو انتخاب کن:';
    }

    public static function onboardingChooseLookingFor(): string
    {
        return 'دنبال چی هستی؟';
    }

    public static function onboardingChooseAppearance(string $hint): string
    {
        return "ظاهر خودت رو انتخاب کن ({$hint}):";
    }

    public static function onboardingAppearanceInvalid(): string
    {
        return 'تعداد انتخاب‌ها درست نیست. دوباره انتخاب کن و تأیید بزن.';
    }

    public static function onboardingFailed(): string
    {
        return 'آنبوردینگ موقتاً در دسترس نیست. کمی بعد دوباره امتحان کن یا از مینی‌اپ ادامه بده.';
    }

    public static function onboardingCompleted(): string
    {
        return implode("\n", [
            '✅ آنبوردینگ تموم شد!',
            'حالا می‌تونی مینی‌اپ رو باز کنی و شروع کنی👇',
        ]);
    }

    public static function searching(): string
    {
        return "🔎 در حال پیدا کردن یه ناشناس…\nلطفاً صبر کن یا جستجو رو لغو کن.";
    }

    public static function searchCancelled(): string
    {
        return '❌ جستجوی ناشناس لغو شد.';
    }

    public static function matchFoundInBot(): string
    {
        return "🎉 یه ناشناس پیدا شد!\nپیامت رو همین‌جا بفرست. برای خروج از گفتگو از دکمه پایین استفاده کن.";
    }

    public static function leftChat(): string
    {
        return 'خروج از گفتگو انجام شد. از منوی پایین ادامه بده.';
    }

    public static function chatSendFailed(): string
    {
        return 'ارسال پیام ناموفق بود. دوباره تلاش کن.';
    }

    public static function chatSent(): string
    {
        return '✓ ارسال شد';
    }

    public static function discoveryEmpty(): string
    {
        return 'الان کسی برای نمایش نیست. کمی بعد دوباره امتحان کن.';
    }

    public static function discoveryFailed(): string
    {
        return 'دریافت لیست جستجو ناموفق بود. دوباره تلاش کن.';
    }

    public static function likeSent(): string
    {
        return '👍🏻 لایک ارسال شد';
    }

    public static function likeMatched(): string
    {
        return '💞 مچ شدید!';
    }

    public static function likeFailed(): string
    {
        return 'لایک ارسال نشد';
    }

    public static function alreadyLiked(): string
    {
        return 'قبلاً لایک کردی';
    }

    public static function likePlanGate(): string
    {
        return 'برای لایک به پلن مناسب نیاز داری. از «پلن‌ها» یا مینی‌اپ پلن‌ها رو باز کن.';
    }

    public static function likeSelf(): string
    {
        return 'نمی‌تونی خودت رو لایک کنی';
    }

    public static function planGate(): string
    {
        return 'این قابلیت با پلن فعلی در دسترس نیست. از منوی «پلن‌ها» یا مینی‌اپ پلن‌ها رو باز کن.';
    }

    public static function plansIntro(): string
    {
        return implode("\n\n", [
            '💎 پلن‌ها و اشتراک',
            'اشتراک فعال و سهمیه‌هات رو تو مینی‌اپ ببین و در صورت نیاز ارتقا بده.',
        ]);
    }

    public static function plansFailed(): string
    {
        return 'دریافت اطلاعات پلن ناموفق بود.';
    }

    public static function purchaseFailed(): string
    {
        return 'شروع پرداخت ناموفق بود. دوباره تلاش کن.';
    }

    public static function profileFailed(): string
    {
        return 'دریافت پروفایل ناموفق بود.';
    }

    public static function askDisplayName(): string
    {
        return 'نام نمایشی جدیدت رو بفرست (حداقل ۳ حرف):';
    }

    public static function askBio(): string
    {
        return 'بیوی جدیدت رو بفرست (یا «-» برای پاک کردن):';
    }

    public static function askSelfText(): string
    {
        return 'متن «درباره من» رو بفرست (یا «-» برای پاک کردن):';
    }

    public static function askDesiredText(): string
    {
        return 'متن «دنبال چی هستی» رو بفرست (یا «-» برای پاک کردن):';
    }

    public static function askHeight(): string
    {
        return 'قدت رو به سانتی‌متر بفرست (مثلاً ۱۷۵):';
    }

    public static function askBirthDate(): string
    {
        return 'تاریخ تولد شمسی رو بفرست؛ مثل ۱۳۷۵/۰۵/۱۲';
    }

    public static function askGender(): string
    {
        return 'جنسیتت رو انتخاب کن:';
    }

    public static function askProvince(): string
    {
        return 'استانت رو انتخاب کن:';
    }

    public static function askCity(): string
    {
        return 'شهرت رو انتخاب کن:';
    }

    public static function askPrimaryPhoto(): string
    {
        return 'عکس اصلی پروفایلت رو همین‌جا بفرست:';
    }

    public static function askDirectMessage(string $displayNameHtmlSafe): string
    {
        $name = $displayNameHtmlSafe !== '' ? $displayNameHtmlSafe : 'این کاربر';

        return implode("\n", [
            '💬 <b>پیام مستقیم</b>',
            "پیامت برای <b>{$name}</b> ارسال می‌شه — طرف مقابل باید درخواست رو قبول کنه تا گفتگو آزاد بشه.",
            '',
            'متن پیام رو بنویس و بفرست:',
        ]);
    }

    public static function directMessageSent(bool $awaitingAcceptance = true): string
    {
        if ($awaitingAcceptance) {
            return '✅ پیام ارسال شد — منتظر تأیید طرف مقابل بمون. می‌تونی از مینی‌اپ پیام مستقیم بفرستی.';
        }

        return '✅ پیام ارسال شد. طرف مقابل نوتیف می‌گیره.';
    }

    public static function directMessageFailed(): string
    {
        return 'ارسال پیام ناموفق بود. دوباره تلاش کن.';
    }

    public static function directMessageCancelled(): string
    {
        return 'ارسال پیام لغو شد.';
    }

    public static function profileUpdated(): string
    {
        return '✅ پروفایل به‌روز شد.';
    }

    public static function profileUpdateFailed(): string
    {
        return 'به‌روزرسانی پروفایل ناموفق بود.';
    }

    public static function referralFailed(): string
    {
        return 'دریافت لینک دعوت ناموفق بود.';
    }

    public static function genericError(): string
    {
        return 'مشکلی پیش آمد. دوباره تلاش کن.';
    }

    public static function backToMenu(): string
    {
        return 'منوی اصلی آماده است 👇';
    }
}
