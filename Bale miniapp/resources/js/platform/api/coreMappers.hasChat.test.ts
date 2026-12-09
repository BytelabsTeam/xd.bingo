import { describe, expect, it } from 'vitest';
import { mapCoreProfile, mapDiscoveryPage } from './coreMappers';

describe('mapCoreProfile has_chat', () => {
    it('maps has_chat when present', () => {
        expect(mapCoreProfile({ id: 42, display_name: 'Sara', has_chat: false }).has_chat).toBe(false);
        expect(mapCoreProfile({ id: 42, display_name: 'Sara', has_chat: true }).has_chat).toBe(true);
    });

    it('omits has_chat when absent', () => {
        expect(mapCoreProfile({ id: 42, display_name: 'Sara' }).has_chat).toBeUndefined();
    });
});

describe('mapDiscoveryPage has_chat', () => {
    it('passes has_chat through on list items', () => {
        const { users } = mapDiscoveryPage({
            items: [
                { id: 1, display_name: 'A', has_chat: false },
                { id: 2, display_name: 'B', has_chat: true },
            ],
            page: 1,
            page_size: 20,
            has_more: false,
        });

        expect(users[0]?.has_chat).toBe(false);
        expect(users[1]?.has_chat).toBe(true);
    });
});
