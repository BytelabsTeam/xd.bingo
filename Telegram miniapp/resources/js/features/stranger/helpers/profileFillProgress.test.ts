import { describe, expect, it } from 'vitest';
import type { UserProfile } from '@/platform/api/types';
import {
    buildProfileFillItems,
    profileFillProgressFromItems,
    profileToFillSource,
} from './profileFillProgress';

function profile(overrides: Partial<UserProfile> = {}): UserProfile {
    return {
        display_name: 'سارا',
        bio: 'بیو',
        looking_for: 'Friendship',
        height: 170,
        photos: [{ id: 1, url: '/a.jpg', sort_order: 0, is_primary: true, face_detected: true, analysis_pending: false }],
        gender: 'female',
        birth_year: 1375,
        birth_month: 1,
        birth_day: 1,
        province: { name_en: 'tehran', name_fa: 'تهران' },
        city: { name_en: 'tehran', name_fa: 'تهران' },
        own_tags: [{ id: 1, name: 'خنده‌رو', category: 'Personality' }],
        more_info: {
            job: null,
            education: null,
            field_of_study: null,
            exercise: null,
            drinking: null,
            smoking: null,
        },
        ...overrides,
    };
}

function progressFor(p: UserProfile) {
    const source = profileToFillSource(p)!;
    const items = buildProfileFillItems(source);
    return profileFillProgressFromItems(items, { hasAnyOwnTag: source.ownTags.length > 0 });
}

describe('profileFillProgress', () => {
    it('stays incomplete when v2 more_info / tag categories are empty', () => {
        const progress = progressFor(profile());
        expect(progress.percent).toBeLessThan(100);
        expect(progress.requiredDone).toBe(false);
    });

    it('increases percent when another own-tag category is filled', () => {
        const withPersonalityOnly = progressFor(profile());
        const withAppearanceToo = progressFor(profile({
            own_tags: [
                { id: 1, name: 'خنده‌رو', category: 'Personality' },
                { id: 2, name: 'قد بلند', category: 'Appearance' },
            ],
        }));
        expect(withAppearanceToo.percent).toBeGreaterThan(withPersonalityOnly.percent);
    });

    it('reaches 100% only when every fillable slot is done', () => {
        const progress = progressFor(profile({
            own_tags: [
                { id: 1, name: 'a', category: 'Appearance' },
                { id: 2, name: 'b', category: 'Personality' },
                { id: 3, name: 'c', category: 'Habits' },
                { id: 4, name: 'd', category: 'Lifestyle' },
                { id: 5, name: 'e', category: 'Interests' },
                { id: 6, name: 'f', category: 'Values' },
            ],
            more_info: {
                job: 'مهندس',
                education: 'UndergraduateDegree',
                field_of_study: 'کامپیوتر',
                exercise: 'Frequently',
                drinking: 'Never',
                smoking: 'Never',
            },
        }));
        expect(progress.percent).toBe(100);
        expect(progress.done).toBe(progress.total);
    });
});
