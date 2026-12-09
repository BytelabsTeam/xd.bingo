import { describe, expect, it } from 'vitest';
import {
    carouselShowsControls,
    photoIndexAfterSwipe,
} from '../components/ProfilePhotoCarousel';

describe('carouselShowsControls', () => {
    it('returns false for a single photo', () => {
        expect(carouselShowsControls(1)).toBe(false);
    });

    it('returns true when multiple photos exist', () => {
        expect(carouselShowsControls(3)).toBe(true);
    });
});

describe('photoIndexAfterSwipe', () => {
    it('advances index on left swipe', () => {
        expect(photoIndexAfterSwipe(0, -80, 4)).toBe(1);
    });

    it('goes back on right swipe', () => {
        expect(photoIndexAfterSwipe(2, 80, 4)).toBe(1);
    });

    it('clamps at boundaries', () => {
        expect(photoIndexAfterSwipe(0, 80, 4)).toBe(0);
        expect(photoIndexAfterSwipe(3, -80, 4)).toBe(3);
    });

    it('ignores small drags below threshold', () => {
        expect(photoIndexAfterSwipe(1, -20, 4)).toBe(1);
    });
});
