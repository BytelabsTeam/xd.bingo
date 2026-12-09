import { describe, expect, it } from 'vitest';
import { planGateCopy } from './planGateCopy';

describe('planGateCopy', () => {
    it('uses action-specific quota title for likes', () => {
        const copy = planGateCopy({
            code: 'plan.quota_exceeded',
            feature: 'like_send',
        });
        expect(copy.title).toBe('لایکت برای امروز تموم شد');
        expect(copy.primaryLabel).toBe('خرید پلن');
        expect(copy.desc).toContain('رفرش');
    });

    it('uses action-specific quota title for messages', () => {
        const copy = planGateCopy({
            code: 'plan.quota_exceeded',
            feature: 'direct_message',
        });
        expect(copy.title).toBe('پیامت برای امروز تموم شد');
    });

    it('falls back when feature is unknown', () => {
        const copy = planGateCopy({
            code: 'plan.quota_exceeded',
            feature: 'unknown_feature',
        });
        expect(copy.title).toBe('برای امروز تموم شد');
    });

    it('returns access-denied copy with plans CTA', () => {
        const copy = planGateCopy({
            code: 'plan.access_denied',
            feature: 'like_unlock',
        });
        expect(copy.title).toBe('این قابلیت در پلن فعلی نیست');
        expect(copy.primaryLabel).toBe('مشاهده پلن‌ها');
        expect(copy.desc).toContain('دعوت دوستان');
    });
});
