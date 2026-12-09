import { describe, expect, it } from 'vitest';
import { routes } from '@/platform/api/endpoints';
import {
    isShellPath,
    pathForScreen,
    pathForTab,
    resolveShellPath,
    shellRoutePaths,
} from '@/platform/api/pageRoutes';

describe('pageRoutes', () => {
    it('maps profile hub and edit to the requested paths', () => {
        expect(routes.profile).toBe('/miniapp/profile');
        expect(routes.profileEdit).toBe('/miniapp/profile_edit');
        expect(pathForTab('profile')).toBe('/miniapp/profile');
        expect(pathForScreen('edit')).toBe('/miniapp/profile_edit');
        expect(pathForScreen('profile')).toBe('/miniapp/profile_view');
    });

    it('maps chat routes', () => {
        expect(routes.chatInbox).toBe('/miniapp/chat');
        expect(routes.chatThread).toBe('/miniapp/chat/:sessionId');
        expect(routes.supportChat).toBe('/miniapp/support/:sessionId');
    });

    it('resolves shell paths for tabs and overlays', () => {
        expect(resolveShellPath('/miniapp/profile')).toEqual({
            kind: 'tab',
            tab: 'profile',
            screen: 'users',
        });
        expect(resolveShellPath('/miniapp/profile_edit')).toEqual({
            kind: 'screen',
            screen: 'edit',
        });
        expect(resolveShellPath('/miniapp/wallet')).toEqual({
            kind: 'screen',
            screen: 'plans',
        });
        expect(resolveShellPath('/miniapp/chat')).toBeNull();
    });

    it('registers every shell page in shellRoutePaths', () => {
        expect(shellRoutePaths).toContain('/miniapp/profile');
        expect(shellRoutePaths).toContain('/miniapp/profile_edit');
        expect(shellRoutePaths).toContain('/miniapp/discover');
        expect(shellRoutePaths).toContain('/miniapp/wallet');
        expect(isShellPath('/miniapp/settings')).toBe(true);
        expect(isShellPath('/miniapp/chat/12')).toBe(false);
    });
});
