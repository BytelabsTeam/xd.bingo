import { describe, expect, it } from 'vitest';
import { jalaliPartsToGregorianDate } from '@/platform/api/coreMappers';
import type { AiOnboardingStatus } from '@/platform/api/types';
import {
    ageFromJalaliBirth,
    assembleAppearanceEcho,
    assembleChoiceMessage,
    clampJalaliDay,
    daysInJalaliMonth,
    defaultJalaliBirthParts,
    formatJalaliBirthLabel,
    isAppearanceSelectionValid,
    isAutoProcessing,
    isFinalizing,
    isGenericTagAck,
    isJalaliLeapYear,
    isValidBirthParts,
    jalaliBirthYearRange,
    resolveOnboardingInputMode,
    isPhotoStepSkippable,
    todayJalali,
} from './helpers';

function status(overrides: Partial<AiOnboardingStatus> = {}): AiOnboardingStatus {
    return {
        session_id: 1,
        status: 'InProgress',
        onboarding_completed: false,
        conversation_phase: 'self_tags_block_1',
        missing_requirements: [],
        messages: [],
        last_reply: null,
        pending_replies: [],
        pending_location: null,
        awaiting_location_confirmation: false,
        quick_replies: [],
        choice_options: [],
        nearby_match_estimate: null,
        photos: [],
        photo_step_active: false,
        photo_skippable: false,
        photo_skipped: false,
        behavior_synthesis_pending: false,
        profile_text_synthesis_pending: false,
        match_preview: null,
        tags: { self: [], desired: [] },
        ...overrides,
    };
}

describe('resolveOnboardingInputMode', () => {
    it('prefers choice_options over free text when chips are present', () => {
        expect(
            resolveOnboardingInputMode(
                status({
                    choice_options: [{ id: 'a', label: 'اهل ورزش' }],
                }),
            ),
        ).toBe('choice_options');
    });

    it('prefers appearance_selection over choice_options and free text', () => {
        expect(
            resolveOnboardingInputMode(
                status({
                    conversation_phase: 'self_appearance',
                    appearance_selection: {
                        group_slug: 'hair_color',
                        group_name: 'رنگ مو',
                        selection_mode: 'single',
                        min_selections: 1,
                        max_selections: 1,
                        free_text_allowed: false,
                        options: [{ own_tag_id: 12, label: 'مشکی' }],
                    },
                    choice_options: [{ id: 'a', label: 'اهل ورزش' }],
                }),
            ),
        ).toBe('appearance_selection');
    });

    it('prefers looking_for_options over appearance and free text', () => {
        expect(
            resolveOnboardingInputMode(
                status({
                    conversation_phase: 'looking_for',
                    looking_for_options: {
                        selection_mode: 'single',
                        min_selections: 1,
                        max_selections: 1,
                        free_text_allowed: false,
                        options: [
                            { id: 'LongTerm', label: 'یه رابطه طولانی مدت' },
                            { id: 'Friendship', label: 'دوستی' },
                        ],
                    },
                    appearance_selection: {
                        group_slug: 'hair_color',
                        selection_mode: 'single',
                        min_selections: 1,
                        max_selections: 1,
                        free_text_allowed: false,
                        options: [{ own_tag_id: 12, label: 'مشکی' }],
                    },
                }),
            ),
        ).toBe('looking_for');
    });

    it('keeps quick_replies above looking_for_options', () => {
        expect(
            resolveOnboardingInputMode(
                status({
                    quick_replies: ['ok'],
                    looking_for_options: {
                        selection_mode: 'single',
                        min_selections: 1,
                        max_selections: 1,
                        free_text_allowed: false,
                        options: [{ id: 'Marriage', label: 'ازدواج' }],
                    },
                }),
            ),
        ).toBe('quick_replies');
    });

    it('keeps quick_replies above choice_options', () => {
        expect(
            resolveOnboardingInputMode(
                status({
                    quick_replies: ['yes', 'no'],
                    choice_options: [{ id: 'a', label: 'اهل ورزش' }],
                }),
            ),
        ).toBe('quick_replies');
    });

    it('uses choice_options during tag_restart when present', () => {
        expect(
            resolveOnboardingInputMode(
                status({
                    session_kind: 'tag_restart',
                    choice_options: [{ id: 'a', label: 'اهل ورزش' }],
                }),
            ),
        ).toBe('choice_options');
    });

    it('uses appearance_selection during tag_restart when present', () => {
        expect(
            resolveOnboardingInputMode(
                status({
                    session_kind: 'tag_restart',
                    conversation_phase: 'self_appearance',
                    appearance_selection: {
                        group_slug: 'eyes',
                        selection_mode: 'single',
                        min_selections: 1,
                        max_selections: 1,
                        free_text_allowed: false,
                        options: [{ own_tag_id: 3, label: 'عسلی' }],
                    },
                }),
            ),
        ).toBe('appearance_selection');
    });
});

describe('assembleChoiceMessage', () => {
    const options = [
        { id: 'a', label: 'گزینه یک' },
        { id: 'b', label: 'گزینه دو' },
        { id: 'c', label: 'گزینه سه' },
    ];

    it('joins selected labels in option order with custom text last', () => {
        expect(assembleChoiceMessage(options, ['c', 'a'], 'خودم نوشتم')).toBe(
            "گزینه یک\nگزینه سه\nخودم نوشتم",
        );
    });

    it('allows custom-only and chips-only payloads', () => {
        expect(assembleChoiceMessage(options, [], 'فقط من')).toBe('فقط من');
        expect(assembleChoiceMessage(options, ['b'], '')).toBe('گزینه دو');
    });
});

describe('appearance selection helpers', () => {
    const selection = {
        group_slug: 'style',
        group_name: 'استایل',
        selection_mode: 'multi' as const,
        min_selections: 1,
        max_selections: 2,
        free_text_allowed: false,
        options: [
            { own_tag_id: 1, label: 'کژوال' },
            { own_tag_id: 2, label: 'رسمی' },
            { own_tag_id: 3, label: 'اسپرت' },
        ],
    };

    it('validates min/max selection counts', () => {
        expect(isAppearanceSelectionValid(selection, [])).toBe(false);
        expect(isAppearanceSelectionValid(selection, [1])).toBe(true);
        expect(isAppearanceSelectionValid(selection, [1, 2])).toBe(true);
        expect(isAppearanceSelectionValid(selection, [1, 2, 3])).toBe(false);
    });

    it('builds a chat echo from selected labels in option order', () => {
        expect(assembleAppearanceEcho(selection, [3, 1])).toBe('کژوال، اسپرت');
    });
});

describe('isGenericTagAck', () => {
    it('flags bare ok / باشه / yes-no tokens', () => {
        expect(isGenericTagAck('باشه')).toBe(true);
        expect(isGenericTagAck('OK')).toBe(true);
        expect(isGenericTagAck('بله')).toBe(true);
        expect(isGenericTagAck('آره')).toBe(true);
        expect(isGenericTagAck('درسته')).toBe(true);
        expect(isGenericTagAck('خیر')).toBe(true);
    });

    it('allows real answers and multiline chip bodies', () => {
        expect(isGenericTagAck('آدم اجتماعی و پرانرژی‌ام')).toBe(false);
        expect(isGenericTagAck("شوخ‌طبع باشه\nاهل ورزش و روتین باشه")).toBe(false);
        expect(isGenericTagAck('')).toBe(false);
    });
});

describe('isAutoProcessing / isFinalizing', () => {
    it('treats profile_text_synthesis_pending like behavior synthesis', () => {
        expect(isAutoProcessing(status({ profile_text_synthesis_pending: true }))).toBe(true);
        expect(isFinalizing(status({ profile_text_synthesis_pending: true }))).toBe(true);
        expect(isAutoProcessing(status({ behavior_synthesis_pending: true }))).toBe(true);
        expect(isFinalizing(status({ behavior_synthesis_pending: true }))).toBe(true);
        expect(isAutoProcessing(status())).toBe(false);
        expect(isFinalizing(status())).toBe(false);
    });
});

describe('Jalali birth helpers', () => {
    it('reports days in month including Esfand leap vs common', () => {
        expect(daysInJalaliMonth(1403, 1)).toBe(31);
        expect(daysInJalaliMonth(1403, 7)).toBe(30);
        // 1403 is leap in the 33-year cycle (1403 % 33 === 17)
        expect(isJalaliLeapYear(1403)).toBe(true);
        expect(daysInJalaliMonth(1403, 12)).toBe(30);
        expect(isJalaliLeapYear(1402)).toBe(false);
        expect(daysInJalaliMonth(1402, 12)).toBe(29);
    });

    it('clamps day when month/year cannot hold it', () => {
        expect(clampJalaliDay(1402, 12, 31)).toBe(29);
        expect(clampJalaliDay(1403, 12, 31)).toBe(30);
        expect(clampJalaliDay(1403, 1, 0)).toBe(1);
    });

    it('enforces 16–80 age bounds against a fixed today', () => {
        // Fixed Gregorian date ≈ mid Farvardin 1404
        const now = new Date(2025, 3, 5); // 2025-04-05
        const today = todayJalali(now);
        const { minYear, maxYear } = jalaliBirthYearRange(now);

        expect(maxYear).toBe(today.year - 16);
        expect(minYear).toBe(today.year - 80);

        expect(isValidBirthParts({ year: today.year - 25, month: 1, day: 1 }, now)).toBe(true);
        expect(isValidBirthParts({ year: today.year - 15, month: 1, day: 1 }, now)).toBe(false);
        expect(isValidBirthParts({ year: today.year - 81, month: 1, day: 1 }, now)).toBe(false);
        expect(isValidBirthParts({ year: today.year - 25, month: 12, day: 40 }, now)).toBe(false);
    });

    it('defaults to about 25 years ago and formats a chat label', () => {
        const now = new Date(2025, 3, 5);
        const today = todayJalali(now);
        const parts = defaultJalaliBirthParts(now);

        expect(parts.year).toBe(today.year - 25);
        expect(ageFromJalaliBirth(parts, now)).toBe(25);
        expect(formatJalaliBirthLabel({ year: 1386, month: 5, day: 15 })).toBe('۱۵ مرداد ۱۳۸۶');
    });

    it('converts a known Jalali triple to Gregorian Y-m-d for Core', () => {
        // 1386/05/15 ≈ 2007-08-06
        expect(jalaliPartsToGregorianDate(1386, 5, 15)).toBe('2007-08-06');
        // Nowruz 1400
        expect(jalaliPartsToGregorianDate(1400, 1, 1)).toBe('2021-03-21');
    });
});

describe('isPhotoStepSkippable', () => {
    it('is always false on contract 7.3.0 even when Core still sends photo_skippable', () => {
        expect(isPhotoStepSkippable(status({ photo_skippable: true, photo_step_active: true }))).toBe(false);
        expect(isPhotoStepSkippable(status({ photo_skippable: false }))).toBe(false);
    });
});
