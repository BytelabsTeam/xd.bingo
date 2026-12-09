import { describe, expect, it, vi } from 'vitest';
import {
    preloadChatImageFull,
    preloadChatImageThumbnail,
    preloadChatImageUrls,
} from '@/lib/chat-media-preload';

describe('chat-media-preload', () => {
    it('preloads thumbnails without duplicating requests', () => {
        const srcSetter = vi.fn();
        const OriginalImage = globalThis.Image;

        class MockImage {
            decoding = 'async';
            onload: (() => void) | null = null;
            onerror: (() => void) | null = null;

            set src(value: string) {
                srcSetter(value);
            }
        }

        globalThis.Image = MockImage as unknown as typeof Image;

        preloadChatImageThumbnail('https://example.com/thumb.webp');
        preloadChatImageThumbnail('https://example.com/thumb.webp');
        preloadChatImageUrls(['https://example.com/thumb-2.webp']);

        expect(srcSetter).toHaveBeenCalledTimes(2);
        expect(srcSetter).toHaveBeenNthCalledWith(1, 'https://example.com/thumb.webp');
        expect(srcSetter).toHaveBeenNthCalledWith(2, 'https://example.com/thumb-2.webp');

        globalThis.Image = OriginalImage;
    });

    it('resolves full preload after image load', async () => {
        const OriginalImage = globalThis.Image;

        class MockImage {
            decoding = 'async';
            onload: (() => void) | null = null;
            onerror: (() => void) | null = null;
            decode = vi.fn().mockResolvedValue(undefined);

            set src(_value: string) {
                this.onload?.();
            }
        }

        globalThis.Image = MockImage as unknown as typeof Image;

        await expect(preloadChatImageFull('https://example.com/full.jpg', true)).resolves.toBe(true);
        await expect(preloadChatImageFull('https://example.com/full.jpg', true)).resolves.toBe(true);

        globalThis.Image = OriginalImage;
    });
});
