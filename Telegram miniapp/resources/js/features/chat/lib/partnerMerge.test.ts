import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mergeChatPartners, normalizePartnerAvatarUrl } from './partnerMerge';

vi.mock('@/platform/api/endpoints', () => ({
    CORE_BASE_URL: 'https://core.test',
}));

vi.mock('./cache', () => ({
    loadPartnerMeta: vi.fn(() => null),
}));

describe('normalizePartnerAvatarUrl', () => {
    it('rewrites absolute /storage/ URLs onto CORE_BASE_URL', () => {
        expect(normalizePartnerAvatarUrl('https://wrong.app/storage/avatars/a.jpg')).toBe(
            'https://core.test/storage/avatars/a.jpg',
        );
    });

    it('leaves nullish values alone', () => {
        expect(normalizePartnerAvatarUrl(null)).toBeNull();
        expect(normalizePartnerAvatarUrl(undefined)).toBeUndefined();
        expect(normalizePartnerAvatarUrl('')).toBe('');
    });
});

describe('mergeChatPartners', () => {
    beforeEach(async () => {
        const { loadPartnerMeta } = await import('./cache');
        vi.mocked(loadPartnerMeta).mockReturnValue(null);
    });

    it('keeps previous avatar when incoming is null', () => {
        const merged = mergeChatPartners(
            { id: 1, avatar_url: 'https://core.test/storage/a.jpg', gender: 'Female' },
            { id: 1, display_name: 'A', avatar_url: null },
        );
        expect(merged?.avatar_url).toBe('https://core.test/storage/a.jpg');
        expect(merged?.gender).toBe('Female');
        expect(merged?.display_name).toBe('A');
    });

    it('fills from partner_meta when both sides omit avatar', async () => {
        const { loadPartnerMeta } = await import('./cache');
        vi.mocked(loadPartnerMeta).mockReturnValue({
            avatar_url: 'https://core.test/storage/meta.jpg',
            gender: 'Male',
        });

        const merged = mergeChatPartners(undefined, { id: 9, display_name: 'Meta' });
        expect(merged?.avatar_url).toBe('https://core.test/storage/meta.jpg');
        expect(merged?.gender).toBe('Male');
    });
});
