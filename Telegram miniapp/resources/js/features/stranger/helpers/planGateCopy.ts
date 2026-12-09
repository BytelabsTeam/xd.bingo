import type { PlanGateInfo } from '@/platform/api/types';

/** Possessive/action noun for quota titles (e.g. «لایکت»). */
const FEATURE_ACTION_NOUN: Record<string, string> = {
    like_send: 'لایکت',
    direct_message: 'پیامت',
    like_unlock: 'باز کردن لایک‌هات',
    profile_view_unlock: 'باز کردن بازدیدهات',
    discovery_profiles: 'دیدن پروفایل‌هات',
    discovery_boost_days: 'بوستت',
    tag_pair_match: 'مچ تگ‌جفتت',
    chat_ai_suggest: 'پیشنهاد AI چتت',
    truth_or_dare: 'حقیقت یا جراتت',
    quiz_battle: 'کوییزت',
};

export interface PlanGateCopy {
    kicker: string;
    title: string;
    desc: string;
    primaryLabel: string;
}

export function planGateCopy(info: PlanGateInfo | null | undefined): PlanGateCopy {
    const isQuota = info?.code === 'plan.quota_exceeded';
    const feature = info?.feature?.trim() ?? '';
    const actionNoun = feature ? FEATURE_ACTION_NOUN[feature] : undefined;

    if (isQuota) {
        return {
            kicker: 'محدودیت امروز',
            title: actionNoun
                ? `${actionNoun} برای امروز تموم شد`
                : 'برای امروز تموم شد',
            desc: 'تا رفرش بعدی باید صبر کنی. اگه نمی‌خوای منتظر بمونی، پلن بگیر یا با دعوت دوستان پلن رایگان فعال کن.',
            primaryLabel: 'خرید پلن',
        };
    }

    return {
        kicker: 'پلن اشتراک',
        title: 'این قابلیت در پلن فعلی نیست',
        desc: 'برای دسترسی، یکی از پلن‌ها رو فعال کن — یا با دعوت دوستان، بدون پرداخت پلن رایگان بگیر.',
        primaryLabel: 'مشاهده پلن‌ها',
    };
}
