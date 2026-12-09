import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { resolvePartnerAvatar } from './avatar';

describe('resolvePartnerAvatar', () => {
    beforeEach(() => {
        vi.stubGlobal('window', {
            __MINIAPP_CONFIG__: {
                defaultAvatarUrl: '/images/default-profile.svg',
                defaultMaleAvatarUrl: '/images/boy.png',
                defaultFemaleAvatarUrl: '/images/girl.png',
                deletedAvatarUrl: '/images/deleted-profile.svg',
                appDebug: false,
                telegramMock: true,
                devUserId: '1',
            },
            localStorage: {
                getItem: () => null,
                setItem: () => undefined,
                removeItem: () => undefined,
            },
        });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('returns the ghost avatar for deleted partners even when a photo exists', () => {
        expect(
            resolvePartnerAvatar({
                id: 42,
                avatar_url: 'https://cdn.example/photo.jpg',
                gender: 'male',
                account_status: 'Deleted',
            }),
        ).toBe('/images/deleted-profile.svg');
    });

    it('falls back to the gender default for active partners without a photo', () => {
        expect(resolvePartnerAvatar({ gender: 'female', account_status: 'Active' })).toBe('/images/girl.png');
    });
});
