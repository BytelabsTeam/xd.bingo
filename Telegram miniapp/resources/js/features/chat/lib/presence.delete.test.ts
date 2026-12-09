import { describe, expect, it } from 'vitest';
import { formatPartnerStatusLine } from './presence';

describe('formatPartnerStatusLine updating vs deleted sync', () => {
    it('clears Updating when entrySyncing is false even if deletes are still in flight', () => {
        expect(
            formatPartnerStatusLine({
                connection: 'connected',
                hasEverConnected: true,
                realtimeStartFailed: false,
                entrySyncing: false,
                isTyping: false,
                presence: { visibility: 'Everybody', is_online: true },
            }),
        ).toEqual({ text: 'برخط', online: true });
    });

    it('shows Updating only while entrySyncing is true', () => {
        expect(
            formatPartnerStatusLine({
                connection: 'connected',
                hasEverConnected: true,
                realtimeStartFailed: false,
                entrySyncing: true,
                isTyping: false,
                presence: { visibility: 'Everybody', is_online: true },
            }),
        ).toEqual({ text: 'در حال به‌روزرسانی…', online: false });
    });
});
