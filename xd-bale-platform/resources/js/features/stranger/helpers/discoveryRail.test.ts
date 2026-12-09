import { describe, expect, it } from 'vitest';
import {
    discoveryDeckProgressPercent,
    discoveryRailLength,
    isDiscoveryEndSlideIndex,
    shouldPrefetchDiscoveryPage,
} from './discoveryRail';

describe('discoveryRailLength', () => {
    it('returns 0 for empty lists', () => {
        expect(discoveryRailLength(0, true)).toBe(0);
        expect(discoveryRailLength(0, false)).toBe(0);
    });

    it('matches profile count while more pages exist', () => {
        expect(discoveryRailLength(20, true)).toBe(20);
    });

    it('adds one end CTA slide when the list is exhausted', () => {
        expect(discoveryRailLength(20, false)).toBe(21);
        expect(discoveryRailLength(1, false)).toBe(2);
    });
});

describe('isDiscoveryEndSlideIndex', () => {
    it('is false while more pages can load', () => {
        expect(isDiscoveryEndSlideIndex(19, 20, true)).toBe(false);
        expect(isDiscoveryEndSlideIndex(20, 20, true)).toBe(false);
    });

    it('is true only at the virtual CTA index', () => {
        expect(isDiscoveryEndSlideIndex(19, 20, false)).toBe(false);
        expect(isDiscoveryEndSlideIndex(20, 20, false)).toBe(true);
        expect(isDiscoveryEndSlideIndex(21, 20, false)).toBe(false);
    });

    it('is false for empty lists', () => {
        expect(isDiscoveryEndSlideIndex(0, 0, false)).toBe(false);
    });
});

describe('shouldPrefetchDiscoveryPage', () => {
    it('prefeches near the last real profiles only', () => {
        expect(shouldPrefetchDiscoveryPage(17, 20, true)).toBe(false);
        expect(shouldPrefetchDiscoveryPage(18, 20, true)).toBe(true);
        expect(shouldPrefetchDiscoveryPage(19, 20, true)).toBe(true);
    });

    it('never prefeches when there is no next page', () => {
        expect(shouldPrefetchDiscoveryPage(19, 20, false)).toBe(false);
        expect(shouldPrefetchDiscoveryPage(20, 20, false)).toBe(false);
    });

    it('never prefeches for empty lists', () => {
        expect(shouldPrefetchDiscoveryPage(0, 0, true)).toBe(false);
    });
});

describe('discoveryDeckProgressPercent', () => {
    it('is 0 on the first card', () => {
        expect(discoveryDeckProgressPercent({
            currentIndex: 0,
            totalCards: 50,
            onEndSlide: false,
        })).toBe(0);
    });

    it('fills as the user advances through the deck', () => {
        expect(discoveryDeckProgressPercent({
            currentIndex: 25,
            totalCards: 50,
            onEndSlide: false,
        })).toBe(50);
        expect(discoveryDeckProgressPercent({
            currentIndex: 49,
            totalCards: 50,
            onEndSlide: false,
        })).toBe(98);
    });

    it('is 100 on the end CTA slide', () => {
        expect(discoveryDeckProgressPercent({
            currentIndex: 50,
            totalCards: 50,
            onEndSlide: true,
        })).toBe(100);
    });

    it('handles empty decks', () => {
        expect(discoveryDeckProgressPercent({
            currentIndex: 0,
            totalCards: 0,
            onEndSlide: false,
        })).toBe(0);
    });
});
