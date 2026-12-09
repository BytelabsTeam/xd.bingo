import { describe, expect, it } from 'vitest';
import {
    cloneEditPhotoEntries,
    computePhotoDiff,
    gridRowCount,
    insertAsPrimary,
    photosDirty,
    profilePhotosToEditEntries,
    removeAtSlot,
    reorderEditPhotos,
    replaceAtSlot,
    visibleSlotCount,
    splitEditPhotos,
    type EditPhotoEntry,
} from './photoEditHelpers';
import type { ProfilePhoto } from '@/platform/api/types';

function existing(id: number, isPrimary = false): EditPhotoEntry {
    return { kind: 'existing', id, url: `https://example.com/${id}.jpg`, isPrimary };
}

function pending(clientId: string, isPrimary = false): EditPhotoEntry {
    return {
        kind: 'pending',
        clientId,
        file: new File(['bytes'], `${clientId}.jpg`, { type: 'image/jpeg' }),
        previewUrl: `blob:${clientId}`,
        isPrimary,
    };
}

describe('visibleSlotCount', () => {
    it('shows one empty slot when gallery is empty', () => {
        expect(visibleSlotCount(0, 9)).toBe(1);
    });

    it('opens two extra slots after the first photo', () => {
        expect(visibleSlotCount(1, 9)).toBe(3);
        expect(visibleSlotCount(2, 9)).toBe(4);
        expect(visibleSlotCount(3, 9)).toBe(5);
    });

    it('caps at max photos', () => {
        expect(visibleSlotCount(8, 9)).toBe(9);
        expect(visibleSlotCount(9, 9)).toBe(9);
    });
});

describe('computePhotoDiff', () => {
    it('detects no changes when baseline matches current', () => {
        const baseline = [existing(1, true), existing(2)];
        const current = cloneEditPhotoEntries(baseline);

        expect(photosDirty(baseline, current)).toBe(false);
        expect(computePhotoDiff(baseline, current).hasChanges).toBe(false);
        expect(computePhotoDiff(baseline, current).orderChanged).toBe(false);
    });

    it('detects deletes and uploads', () => {
        const baseline = [existing(1, true), existing(2)];
        const current = [existing(1, true), pending('new-1')];

        const diff = computePhotoDiff(baseline, current);

        expect(diff.hasChanges).toBe(true);
        expect(diff.deletes).toEqual([2]);
        expect(diff.uploads).toHaveLength(1);
        expect(diff.uploads[0]?.clientId).toBe('new-1');
    });

    it('detects primary changes on existing photos', () => {
        const baseline = [existing(1, true), existing(2)];
        const current = [existing(1), existing(2, true)];

        const diff = computePhotoDiff(baseline, current);

        expect(diff.hasChanges).toBe(true);
        expect(diff.primaryExistingId).toBe(2);
    });

    it('detects pure reorder of existing photos', () => {
        const baseline = [existing(1, true), existing(2), existing(3)];
        const current = [existing(2, true), existing(1), existing(3)];

        const diff = computePhotoDiff(baseline, current);

        expect(diff.hasChanges).toBe(true);
        expect(diff.orderChanged).toBe(true);
        expect(diff.deletes).toEqual([]);
        expect(diff.uploads).toEqual([]);
        expect(diff.primaryExistingId).toBe(2);
    });
});

describe('profilePhotosToEditEntries', () => {
    it('maps core photos to edit entries sorted by sort_order', () => {
        const photos: ProfilePhoto[] = [
            { id: 2, url: 'b.jpg', sort_order: 1, is_primary: false, face_detected: true, analysis_pending: false },
            { id: 1, url: 'a.jpg', sort_order: 0, is_primary: true, face_detected: true, analysis_pending: false },
        ];

        const entries = profilePhotosToEditEntries(photos);

        expect(entries[0]).toMatchObject({ kind: 'existing', id: 1, isPrimary: true });
        expect(entries[1]).toMatchObject({ kind: 'existing', id: 2, isPrimary: false });
    });
});

describe('splitEditPhotos', () => {
    it('keeps the primary slot empty when only secondaries exist', () => {
        const split = splitEditPhotos([existing(2), existing(3)]);
        expect(split.primary).toBeNull();
        expect(split.secondaries).toHaveLength(2);
    });

    it('isolates the primary from secondaries', () => {
        const split = splitEditPhotos([existing(1, true), existing(2), existing(3)]);
        expect(split.primary).toMatchObject({ id: 1, isPrimary: true });
        expect(split.secondaries.map((item) => item.kind === 'existing' ? item.id : null)).toEqual([2, 3]);
    });
});

describe('replaceAtSlot', () => {
    it('replaces a photo in the same slot index', () => {
        const baseline = [existing(1, true), existing(2)];
        const file = new File(['bytes'], 'new.jpg', { type: 'image/jpeg' });
        const updated = replaceAtSlot(baseline, 1, file, 'blob:new');

        expect(updated).toHaveLength(2);
        expect(updated[1]).toMatchObject({ kind: 'pending', isPrimary: false });
        expect(updated[0]).toMatchObject({ kind: 'existing', id: 1, isPrimary: true });
    });

    it('keeps primary at slot zero when replacing main photo', () => {
        const baseline = [existing(1, true)];
        const file = new File(['bytes'], 'new-main.jpg', { type: 'image/jpeg' });
        const updated = replaceAtSlot(baseline, 0, file, 'blob:main');

        expect(updated[0]).toMatchObject({ kind: 'pending', isPrimary: true });
    });
});

describe('insertAsPrimary', () => {
    it('inserts the new photo at index zero and shifts existing photos', () => {
        const baseline = [existing(1, true), existing(2), existing(3)];
        const file = new File(['bytes'], 'new-primary.jpg', { type: 'image/jpeg' });
        const updated = insertAsPrimary(baseline, file, 'blob:primary');

        expect(updated).toHaveLength(4);
        expect(updated[0]).toMatchObject({ kind: 'pending', isPrimary: true, previewUrl: 'blob:primary' });
        expect(updated[1]).toMatchObject({ kind: 'existing', id: 1, isPrimary: false });
        expect(updated[2]).toMatchObject({ kind: 'existing', id: 2, isPrimary: false });
        expect(updated[3]).toMatchObject({ kind: 'existing', id: 3, isPrimary: false });
    });

    it('becomes the only primary when gallery is empty', () => {
        const file = new File(['bytes'], 'first.jpg', { type: 'image/jpeg' });
        const updated = insertAsPrimary([], file, 'blob:first');

        expect(updated).toHaveLength(1);
        expect(updated[0]).toMatchObject({ kind: 'pending', isPrimary: true });
    });
});

describe('removeAtSlot', () => {
    it('removes any photo including primary, but never the last remaining one', () => {
        const baseline = [existing(1, true), existing(2)];
        const removedSecondary = removeAtSlot(baseline, 1);

        expect(removedSecondary).toHaveLength(1);
        expect(removedSecondary[0]).toMatchObject({ id: 1, isPrimary: true });

        const removedPrimary = removeAtSlot(baseline, 0);
        expect(removedPrimary).toHaveLength(1);
        expect(removedPrimary[0]).toMatchObject({ id: 2, isPrimary: true });

        expect(removeAtSlot(removedPrimary, 0)).toEqual(removedPrimary);
    });
});

describe('reorderEditPhotos', () => {
    it('moves a photo and promotes the new index-zero as primary', () => {
        const baseline = [existing(1, true), existing(2), existing(3)];
        const updated = reorderEditPhotos(baseline, 2, 0);

        expect(updated.map((entry) => (entry.kind === 'existing' ? entry.id : null))).toEqual([3, 1, 2]);
        expect(updated[0]?.isPrimary).toBe(true);
        expect(updated[1]?.isPrimary).toBe(false);
        expect(updated[2]?.isPrimary).toBe(false);
    });

    it('is a no-op for identical indexes', () => {
        const baseline = [existing(1, true), existing(2)];
        expect(reorderEditPhotos(baseline, 1, 1)).toEqual(baseline);
    });
});

describe('gridRowCount', () => {
    it('uses two rows for up to three visible slots', () => {
        expect(gridRowCount(1)).toBe(2);
        expect(gridRowCount(3)).toBe(2);
        expect(gridRowCount(4)).toBe(3);
    });
});
