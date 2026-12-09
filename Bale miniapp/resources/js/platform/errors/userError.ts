const EXACT_MESSAGES: Record<string, string> = {
    'Unauthenticated.': 'لطفاً دوباره وارد شوید.',
    'Invalid or expired token.': 'نشست شما منقضی شده. لطفاً مینی‌اپ را ببندید و دوباره باز کنید.',
    'Could not reach Nahsenas Core.': 'ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.',
    'AI onboarding must be completed before accessing this feature.':
        'برای استفاده از این بخش، ابتدا مراحل آشنایی با دستیار را تکمیل کنید.',
    'Core API error': 'خطایی در سرور رخ داد. لطفاً دوباره تلاش کنید.',
    'خطایی در سرور رخ داد': 'خطایی در سرور رخ داد. لطفاً دوباره تلاش کنید.',
    'Your current plan does not include this feature.': 'پلن فعلی شما این قابلیت را ندارد.',
    'You have used all of this feature on your current plan.': 'سهمیه این قابلیت در پلن فعلی تمام شده است.',
    'Telegram WebApp SDK is not available.': 'مینی‌اپ بله در دسترس نیست. لطفاً از داخل بله باز کنید.',
    'Bale WebApp SDK is not available.': 'مینی‌اپ بله در دسترس نیست. لطفاً از داخل بله باز کنید.',
    'You have reached the maximum number of profile photos.': 'شما به حداکثر تعداد عکس پروفایل رسیدید',
    'You cannot report yourself.': 'نمی‌توانید خودتان را گزارش کنید.',
    'You have already reported this user.': 'این کاربر را قبلاً گزارش کرده‌اید.',
    'No query results for model [App\\Models\\User] desired-tags':
        'ترجیحات پارتنر از سرور لود نشد. دوباره تلاش کن.',
};

const CODE_MESSAGES: Record<string, string> = {
    'discovery.cannot_report_self': 'نمی‌توانید خودتان را گزارش کنید.',
    'discovery.already_reported': 'این کاربر را قبلاً گزارش کرده‌اید و در حال بررسی است.',
    'chat.cannot_unmatch': 'امکان آن‌مچ این گفتگو وجود ندارد.',
    'chat.already_unmatched': 'قبلاً آن‌مچ شده‌اید.',
    'chat.unmatched': 'این گفتگو آن‌مچ شده و قابل ادامه نیست.',
    'profile.desired_tags_invalid': 'یکی از تگ‌های انتخاب‌شده معتبر نیست. دوباره انتخاب کن.',
    'profile.desired_tags_group_invalid': 'تعداد انتخاب این بخش از حد مجاز بیشتر است.',
    'profile.primary_face_required': 'برای این کار باید عکس اصلی با چهره داشته باشی.',
    'profile.primary_photo_not_deletable': 'عکس اصلی را نمی‌توان حذف کرد؛ باید جایگزین شود.',
    'profile.primary_requires_face': 'عکس اصلی باید چهره داشته باشد.',
    'profile.no_face_detected': 'چهره‌ای در این عکس پیدا نشد.',
    'onboarding.photo_not_skippable': 'حداقل یک عکس لازم است.',
    'matching.photo_face_required': 'برای این کار باید عکس اصلی با چهره داشته باشی.',
};

const PATTERN_MESSAGES: Array<{ pattern: RegExp; message: string }> = [
    { pattern: /network error|failed to fetch|load failed/i, message: 'اتصال اینترنت برقرار نیست. لطفاً دوباره تلاش کنید.' },
    { pattern: /timeout|timed out/i, message: 'درخواست بیش از حد طول کشید. لطفاً دوباره تلاش کنید.' },
    {
        pattern: /No query results for model \[App\\Models\\User\].*desired-tags/i,
        message: 'ترجیحات پارتنر از سرور لود نشد. دوباره تلاش کن.',
    },
];

const PERSIAN_CHAR = /[\u0600-\u06FF]/;

export function formatUserError(message: string, fallback = 'خطایی رخ داد. لطفاً دوباره تلاش کنید.'): string {
    const trimmed = message.trim();
    if (!trimmed) {
        return fallback;
    }

    if (EXACT_MESSAGES[trimmed]) {
        return EXACT_MESSAGES[trimmed];
    }

    // Keep server-provided Persian messages as-is — they are usually specific.
    if (PERSIAN_CHAR.test(trimmed)) {
        return trimmed;
    }

    for (const { pattern, message: translated } of PATTERN_MESSAGES) {
        if (pattern.test(trimmed)) {
            return translated;
        }
    }

    // Unknown English: show as-is rather than hiding the real reason.
    return trimmed;
}

function envelopeCode(data: unknown): string | null {
    if (!data || typeof data !== 'object') {
        return null;
    }
    const code = (data as Record<string, unknown>).code;
    return typeof code === 'string' ? code : null;
}

/** Core `ApiErrorCode` carried by a thrown API error, when present. */
export function errorCode(err: unknown): string | null {
    if (!err || typeof err !== 'object') {
        return null;
    }

    const code = (err as { code?: unknown }).code;
    if (typeof code === 'string' && code) {
        return code;
    }

    return envelopeCode((err as { data?: unknown }).data);
}

export function errorMessage(err: unknown, fallback = 'خطایی رخ داد. لطفاً دوباره تلاش کنید.'): string {
    const code = errorCode(err);
    if (code && CODE_MESSAGES[code]) {
        return CODE_MESSAGES[code];
    }
    if (err instanceof Error && CODE_MESSAGES[err.message.trim()]) {
        return CODE_MESSAGES[err.message.trim()];
    }
    if (err instanceof Error && err.message.trim()) {
        return formatUserError(err.message, fallback);
    }
    if (typeof err === 'string' && err.trim()) {
        return formatUserError(err, fallback);
    }
    return fallback;
}
