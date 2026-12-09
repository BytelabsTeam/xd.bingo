import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    buildTelegramMiniAppReferralUrl,
    normalizeTelegramReferralShareUrl,
    parseReferralStartParam,
    resolveReferralShareUrl,
} from './referralHelpers';

describe('referralHelpers share urls', () => {
    /** The helpers read window.__MINIAPP_CONFIG__ directly, so stub a window in Vitest's node environment. */
    beforeEach(() => {
        vi.stubGlobal('window', {});
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('parses ref_ start params used after miniapp open', () => {
        expect(parseReferralStartParam('ref_DVRVWVW7')).toBe('DVRVWVW7');
        expect(parseReferralStartParam('DVRVWVW7')).toBeNull();
        expect(parseReferralStartParam('wallet')).toBeNull();
    });

    it('replaces placeholder bot username from Core', () => {
        window.__MINIAPP_CONFIG__ = {
            defaultAvatarUrl: '',
            defaultMaleAvatarUrl: '',
            defaultFemaleAvatarUrl: '',
            appDebug: false,
            telegramMock: false,
            devUserId: '1',
            telegramBotUsername: 'XD_AppBot',
            telegramMiniAppShortName: 'miniapp',
        };

        expect(
            normalizeTelegramReferralShareUrl(
                'https://t.me/something/miniapp?startapp=ref_DVRVWVW7',
                'DVRVWVW7',
            ),
        ).toBe('https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7');
    });

    it('fixes bare-query miniapp links from Core', () => {
        window.__MINIAPP_CONFIG__ = {
            defaultAvatarUrl: '',
            defaultMaleAvatarUrl: '',
            defaultFemaleAvatarUrl: '',
            appDebug: false,
            telegramMock: false,
            devUserId: '1',
            telegramBotUsername: 'XD_AppBot',
            telegramMiniAppShortName: 'miniapp',
        };

        expect(normalizeTelegramReferralShareUrl('t.me/something/miniapp?DVRVWVW7', 'DVRVWVW7')).toBe(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7',
        );
    });

    it('ensures startapp includes ref_ prefix', () => {
        window.__MINIAPP_CONFIG__ = {
            defaultAvatarUrl: '',
            defaultMaleAvatarUrl: '',
            defaultFemaleAvatarUrl: '',
            appDebug: false,
            telegramMock: false,
            devUserId: '1',
            telegramBotUsername: 'XD_AppBot',
            telegramMiniAppShortName: 'miniapp',
        };

        expect(
            normalizeTelegramReferralShareUrl(
                'https://t.me/something/miniapp?startapp=DVRVWVW7',
                'DVRVWVW7',
            ),
        ).toBe('https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7');
    });

    it('builds fallback from miniapp config', () => {
        window.__MINIAPP_CONFIG__ = {
            defaultAvatarUrl: '',
            defaultMaleAvatarUrl: '',
            defaultFemaleAvatarUrl: '',
            appDebug: false,
            telegramMock: false,
            devUserId: '1',
            telegramBotUsername: 'XD_AppBot',
            telegramMiniAppShortName: 'miniapp',
        };

        expect(buildTelegramMiniAppReferralUrl('DVRVWVW7')).toBe(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7',
        );
        expect(resolveReferralShareUrl({}, null, 'DVRVWVW7')).toBe(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7',
        );
    });

    it('never falls back to Core web /invite/ urls', () => {
        window.__MINIAPP_CONFIG__ = {
            defaultAvatarUrl: '',
            defaultMaleAvatarUrl: '',
            defaultFemaleAvatarUrl: '',
            appDebug: false,
            telegramMock: false,
            devUserId: '1',
            telegramBotUsername: 'XD_AppBot',
            telegramMiniAppShortName: 'miniapp',
        };

        const webInvite = 'http://localhost:8093/invite/UASFECOI';

        expect(normalizeTelegramReferralShareUrl(webInvite, 'UASFECOI')).toBe(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_UASFECOI',
        );
        expect(
            resolveReferralShareUrl(
                { Web: webInvite },
                webInvite,
                'UASFECOI',
            ),
        ).toBe('https://t.me/XD_AppBot/miniapp?startapp=ref_UASFECOI');
        expect(
            resolveReferralShareUrl(
                { Telegram: '', Web: webInvite },
                webInvite,
                'UASFECOI',
            ),
        ).toBe('https://t.me/XD_AppBot/miniapp?startapp=ref_UASFECOI');
    });
});
