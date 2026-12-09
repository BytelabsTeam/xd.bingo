import { describe, expect, it } from 'vitest';
import { DIRECT_MESSAGE_RESEND_CTA_LABEL } from './DirectMessageResendBar';

describe('DirectMessageResendBar', () => {
    it('uses the product CTA label «پیام مستقیم»', () => {
        expect(DIRECT_MESSAGE_RESEND_CTA_LABEL).toBe('پیام مستقیم');
    });
});
