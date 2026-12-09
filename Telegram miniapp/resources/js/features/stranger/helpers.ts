import type { BootstrapData, HomeTab, ScreenName, UserProfile } from '@/platform/api/types';
import {
    buildProfileFillItems,
    meetsProfileCompletionV2,
    profileFillProgressFromItems,
    profileToFillSource,
} from './helpers/profileFillProgress';

export const CHAT_REQUESTS_PER_PAGE = 10;
export const CHAT_SESSIONS_PER_PAGE = 30;
export const MAX_AVATAR_BYTES = 25 * 1024 * 1024;

export function getMiniappConfig() {
    return window.__MINIAPP_CONFIG__ ?? {
        defaultAvatarUrl: '',
        defaultMaleAvatarUrl: '',
        defaultFemaleAvatarUrl: '',
        deletedAvatarUrl: '',
        appDebug: false,
        telegramMock: true,
        devUserId: '123456789',
    };
}

export function getDefaultAvatarUrl(gender?: string | null): string {
    const config = getMiniappConfig();
    // Normalize casing/language: the stranger API sends lowercase `male`/`female`,
    // but Core (e.g. onboarding match candidates) sends capitalized `Male`/`Female`.
    // Without normalizing, capitalized values fell through to the generic default
    // instead of the gender-specific boy/girl image.
    const g = (gender ?? '').trim().toLowerCase();
    if (g === 'male' || g === 'مرد' || g === 'm') {
        return config.defaultMaleAvatarUrl || config.defaultAvatarUrl || '';
    }
    if (g === 'female' || g === 'زن' || g === 'f') {
        return config.defaultFemaleAvatarUrl || config.defaultAvatarUrl || '';
    }
    return config.defaultAvatarUrl || '';
}

/** Ghost silhouette used when a chat partner's account has been deleted. */
export function getDeletedAvatarUrl(): string {
    const config = getMiniappConfig();
    return config.deletedAvatarUrl || config.defaultAvatarUrl || '';
}

export function getBirthDateInput() {
    return window.JalaliBirthDateInput ?? null;
}

export function parseBirthDateInput(value: string) {
    const lib = getBirthDateInput();
    return lib ? lib.parseInput(value) : null;
}

export function formatBirthDateFromParts(year?: number, month?: number, day?: number): string {
    const lib = getBirthDateInput();
    if (!lib || !year || !month || !day) {
        return '';
    }
    return lib.formatFromParts(year, month, day);
}

export function isBirthDateAllowed(year: number, month: number, day: number): boolean {
    const lib = getBirthDateInput();
    if (!lib) {
        return false;
    }
    const limits = lib.defaultConstraints;
    return lib.isAllowed(year, month, day, limits.minAge, limits.maxAge);
}

export function isOwnProfile(
    profile: Pick<UserProfile, 'user_id'> | null | undefined,
    cachedProfile: UserProfile | null,
): boolean {
    const myId = cachedProfile?.user_id;
    const profileId = profile?.user_id;
    return myId != null && profileId != null && myId === profileId;
}

export function profileFieldsAreComplete(profile: UserProfile | null): boolean {
    if (!profile) {
        return false;
    }
    if (typeof profile.is_complete === 'boolean') {
        return profile.is_complete;
    }
    return meetsProfileCompletionV2(profile);
}

export type ProfileCompletionItem = {
    id: string;
    label: string;
    done: boolean;
};

/**
 * Hub-side profile fill checklist from cached profile.
 * Every fillable edit-profile slot counts (tag categories + more_info included).
 */
export function getCachedProfileCompletionItems(
    profile: UserProfile | null | undefined,
): ProfileCompletionItem[] {
    const source = profileToFillSource(profile);
    if (!source) {
        return [];
    }

    return buildProfileFillItems(source).map((item) => ({
        id: item.id,
        label: item.label,
        done: item.done,
    }));
}

export function getCachedProfileCompletionProgress(
    profile: UserProfile | null | undefined,
    _profileComplete = false,
): { done: number; total: number; percent: number; items: ProfileCompletionItem[]; requiredDone: boolean } {
    const source = profileToFillSource(profile);
    if (!source) {
        return { done: 0, total: 0, percent: 0, items: [], requiredDone: false };
    }

    const fillItems = buildProfileFillItems(source);
    const progress = profileFillProgressFromItems(fillItems, {
        hasAnyOwnTag: source.ownTags.length > 0,
    });
    const items = fillItems.map((item) => ({
        id: item.id,
        label: item.label,
        done: item.done,
    }));

    return {
        done: progress.done,
        total: progress.total,
        percent: progress.percent,
        items,
        requiredDone: progress.requiredDone,
    };
}

export function screenTitle(name: ScreenName): string {
    const titles: Record<ScreenName, string> = {
        loading: 'چت با غریبه',
        users: 'کاربران',
        profile: 'پروفایل',
        edit: 'ویرایش پروفایل',
        'own-tags': 'ویژگی‌های من',
        'desired-tags': 'ترجیحات پارتنر',
        blocked: 'کاربران مسدود شده',
        likes: 'لایک‌ها',
        plans: 'پلن‌های اشتراک',
        'payment-result': 'نتیجه پرداخت',
        referral: 'دعوت از دوستان',
        settings: 'تنظیمات',
        'delete-account': 'حذف حساب',
        faq: 'سوالات متداول',
        privacy: 'حریم خصوصی',
        boost: 'بوست کشف',
    };
    return titles[name] || 'چت با غریبه';
}

export function homeTabTitle(tab: HomeTab): string {
    const titles: Record<HomeTab, string> = {
        users: 'کاربران',
        incoming: 'درخواست‌های دریافتی',
        outgoing: 'درخواست‌های ارسالی',
    };
    return titles[tab] || 'کاربران';
}

export type BottomTab = 'discover' | 'sparkles' | 'tag-pair-match' | 'chat' | 'profile' | 'likes';

export function bottomTabTitle(tab: BottomTab, _homeTab: HomeTab = 'users'): string {
    const titles: Record<BottomTab, string> = {
        discover: 'کاربران',
        sparkles: 'مچ AI',
        'tag-pair-match': 'مچ هوشمند',
        chat: 'چت',
        profile: 'پروفایل',
        likes: 'لایک‌ها',
    };
    return titles[tab] || 'کاربران';
}

export function isMainTabScreen(screen: ScreenName): boolean {
    return screen === 'users' || screen === 'loading';
}

export function formatLedgerTime(iso?: string): string {
    if (!iso) {
        return '';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '';
    }
    const now = new Date();
    const timeOpts: Intl.DateTimeFormatOptions = { hour: '2-digit', minute: '2-digit' };
    if (date.toDateString() === now.toDateString()) {
        return `امروز، ${date.toLocaleTimeString('fa-IR', timeOpts)}`;
    }
    return date.toLocaleDateString('fa-IR', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** Wallet brutal UI — e.g. `10:15 PM - 12/10/2026` */
export function formatBrutalLedgerTime(iso?: string): string {
    if (!iso) {
        return '';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '';
    }
    const time = date.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
    const datePart = date.toLocaleDateString('en-US', {
        month: '2-digit',
        day: '2-digit',
        year: 'numeric',
    });
    return `${time} - ${datePart}`;
}

/** Settings brutal UI — e.g. `Blocked - yesterday`, `Blocked - 4 days ago` */
export function formatBlockedSubtitle(iso?: string | null): string {
    if (!iso) {
        return 'مسدود شده';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return 'مسدود شده';
    }
    const now = new Date();
    const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const startOfBlockDay = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    const dayDiff = Math.round((startOfToday.getTime() - startOfBlockDay.getTime()) / 86_400_000);

    if (dayDiff <= 0) {
        return 'مسدود شده - امروز';
    }
    if (dayDiff === 1) {
        return 'مسدود شده - دیروز';
    }
    if (dayDiff < 7) {
        return `مسدود شده - ${dayDiff.toLocaleString('fa-IR')} روز پیش`;
    }
    if (dayDiff < 14) {
        return 'مسدود شده - ۱ هفته پیش';
    }
    const weeks = Math.floor(dayDiff / 7);
    if (weeks < 5) {
        return `مسدود شده - ${weeks.toLocaleString('fa-IR')} هفته پیش`;
    }
    return `مسدود شده - ${date.toLocaleDateString('fa-IR')}`;
}

export function formatChatSessionTime(iso?: string | null): string {
    if (!iso) {
        return '';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '';
    }
    return date.toLocaleDateString('fa-IR', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function buildHomeNotice(data: Pick<BootstrapData, 'has_active_chat' | 'in_queue'>): string {
    if (data.has_active_chat) {
        return 'یک چت فعال در بات دارید. برای ادامه به چت بات بروید یا ابتدا چت را متوقف کنید.';
    }
    if (data.in_queue) {
        return 'جستجوی شما در بات در جریان است. برای لغو یا وضعیت، به چت بات بروید.';
    }
    return '';
}


export function genderClass(gender?: string): string {
    if (gender === 'female') {
        return 'gender-pill gender-pill-female';
    }
    if (gender === 'male') {
        return 'gender-pill gender-pill-male';
    }
    return 'gender-pill';
}
