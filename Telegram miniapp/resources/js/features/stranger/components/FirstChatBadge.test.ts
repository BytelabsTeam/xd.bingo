import { describe, expect, it } from 'vitest';
import { shouldShowFirstChatBadge } from '@/features/stranger/components/FirstChatBadge';

describe('shouldShowFirstChatBadge', () => {
    it('shows when has_chat is explicitly false and no blocking context', () => {
        expect(shouldShowFirstChatBadge({ has_chat: false })).toBe(true);
    });

    it('hides when has_chat is true', () => {
        expect(shouldShowFirstChatBadge({ has_chat: true })).toBe(false);
    });

    it('hides when has_chat is undefined', () => {
        expect(shouldShowFirstChatBadge({})).toBe(false);
    });

    it('hides on own profile', () => {
        expect(shouldShowFirstChatBadge({ has_chat: false }, { isOwnProfile: true })).toBe(false);
    });

    it('hides for active chat partner', () => {
        expect(shouldShowFirstChatBadge({ has_chat: false }, { isActiveChatPartner: true })).toBe(false);
    });
});
