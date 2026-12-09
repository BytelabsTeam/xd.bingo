import type { ProfilePhoto } from '@/platform/api/types';

export type EditPhotoEntry =
    | { kind: 'existing'; id: number; url: string; isPrimary: boolean }
    | { kind: 'pending'; clientId: string; file: File; previewUrl: string; isPrimary: boolean };

export interface PhotoDiff {
    deletes: number[];
    uploads: Array<{ file: File; isPrimary: boolean; clientId: string }>;
    primaryExistingId: number | null;
    orderChanged: boolean;
    hasChanges: boolean;
}

function entryKey(entry: EditPhotoEntry): string {
    return entry.kind === 'existing' ? `existing-${entry.id}` : `pending-${entry.clientId}`;
}

function existingIdOrder(entries: EditPhotoEntry[]): number[] {
    return sortEditPhotosForDisplay(entries)
        .filter((entry): entry is Extract<EditPhotoEntry, { kind: 'existing' }> => entry.kind === 'existing')
        .map((entry) => entry.id);
}

function sameIdOrder(a: number[], b: number[]): boolean {
    if (a.length !== b.length) {
        return false;
    }

    return a.every((id, index) => id === b[index]);
}

export function photoOrdersEqual(a: number[], b: number[]): boolean {
    return sameIdOrder(a, b);
}

export function visibleSlotCount(filled: number, max: number): number {
    if (filled <= 0) {
        return 1;
    }

    return Math.min(filled + Math.min(2, max - filled), max);
}

export function createClientId(): string {
    return `photo-${Date.now()}-${Math.random().toString(36).slice(2, 9)}`;
}

export function profilePhotosToEditEntries(photos: ProfilePhoto[]): EditPhotoEntry[] {
    return [...photos]
        .sort((a, b) => a.sort_order - b.sort_order)
        .map((photo) => ({
            kind: 'existing' as const,
            id: photo.id,
            url: photo.url,
            isPrimary: photo.is_primary,
        }));
}

export function cloneEditPhotoEntries(entries: EditPhotoEntry[]): EditPhotoEntry[] {
    return entries.map((entry) => {
        if (entry.kind === 'existing') {
            return { ...entry };
        }

        return { ...entry };
    });
}

export function sortEditPhotosForDisplay(entries: EditPhotoEntry[]): EditPhotoEntry[] {
    const primary = entries.find((entry) => entry.isPrimary);
    const rest = entries.filter((entry) => !entry.isPrimary);

    return primary ? [primary, ...rest] : [...entries];
}

export function splitEditPhotos(entries: EditPhotoEntry[]): {
    primary: EditPhotoEntry | null;
    secondaries: EditPhotoEntry[];
} {
    const primary = entries.find((entry) => entry.isPrimary) ?? null;
    const secondaries = entries.filter((entry) => !entry.isPrimary);
    return { primary, secondaries };
}

export function replaceAtSlot(
    entries: EditPhotoEntry[],
    slotIndex: number,
    file: File,
    previewUrl: string,
): EditPhotoEntry[] {
    const ordered = sortEditPhotosForDisplay([...entries]);
    const target = ordered[slotIndex];

    if (target?.kind === 'pending') {
        URL.revokeObjectURL(target.previewUrl);
    }

    const replacement: EditPhotoEntry = {
        kind: 'pending',
        clientId: createClientId(),
        file,
        previewUrl,
        isPrimary: slotIndex === 0,
    };

    if (slotIndex < ordered.length) {
        ordered[slotIndex] = replacement;
    } else {
        ordered.push(replacement);
    }

    return ordered.map((entry, index) => ({
        ...entry,
        isPrimary: index === 0,
    }));
}

export function insertAsPrimary(
    entries: EditPhotoEntry[],
    file: File,
    previewUrl: string,
): EditPhotoEntry[] {
    const ordered = sortEditPhotosForDisplay([...entries]);
    const primary: EditPhotoEntry = {
        kind: 'pending',
        clientId: createClientId(),
        file,
        previewUrl,
        isPrimary: true,
    };

    return [primary, ...ordered].map((entry, index) => ({
        ...entry,
        isPrimary: index === 0,
    }));
}

export function removeAtSlot(entries: EditPhotoEntry[], slotIndex: number): EditPhotoEntry[] {
    const ordered = sortEditPhotosForDisplay([...entries]);

    // Keep at least one photo — never wipe the last remaining image.
    if (ordered.length <= 1) {
        return entries;
    }

    if (slotIndex < 0 || slotIndex >= ordered.length) {
        return entries;
    }

    const target = ordered[slotIndex];

    if (!target) {
        return entries;
    }

    if (target.kind === 'pending') {
        URL.revokeObjectURL(target.previewUrl);
    }

    ordered.splice(slotIndex, 1);

    return ordered.map((entry, index) => ({
        ...entry,
        isPrimary: index === 0,
    }));
}

export function reorderEditPhotos(
    entries: EditPhotoEntry[],
    fromIndex: number,
    toIndex: number,
): EditPhotoEntry[] {
    const ordered = sortEditPhotosForDisplay([...entries]);

    if (
        fromIndex < 0
        || toIndex < 0
        || fromIndex >= ordered.length
        || toIndex >= ordered.length
        || fromIndex === toIndex
    ) {
        return entries;
    }

    const [moved] = ordered.splice(fromIndex, 1);
    ordered.splice(toIndex, 0, moved);

    return ordered.map((entry, index) => ({
        ...entry,
        isPrimary: index === 0,
    }));
}

export function getEditPhotoEntryKey(entry: EditPhotoEntry): string {
    return entryKey(entry);
}

export function getSlotGridStyle(index: number): { gridColumn: number; gridRow: string | number } {
    if (index === 0) {
        return { gridColumn: 1, gridRow: '1 / 3' };
    }

    if (index === 1) {
        return { gridColumn: 2, gridRow: 1 };
    }

    if (index === 2) {
        return { gridColumn: 2, gridRow: 2 };
    }

    const row = 3 + Math.floor((index - 3) / 2);
    const col = index % 2 === 1 ? 1 : 2;

    return { gridColumn: col, gridRow: row };
}

export function gridRowCount(slotCount: number): number {
    if (slotCount <= 3) {
        return 2;
    }

    return 2 + Math.ceil((slotCount - 3) / 2);
}

export function getPrimaryExistingId(entries: EditPhotoEntry[]): number | null {
    const primary = entries.find((entry) => entry.isPrimary && entry.kind === 'existing');
    return primary?.kind === 'existing' ? primary.id : null;
}

export function photosDirty(baseline: EditPhotoEntry[], current: EditPhotoEntry[]): boolean {
    return computePhotoDiff(baseline, current).hasChanges;
}

export function computePhotoDiff(baseline: EditPhotoEntry[], current: EditPhotoEntry[]): PhotoDiff {
    const baselineOrdered = sortEditPhotosForDisplay(baseline);
    const currentOrdered = sortEditPhotosForDisplay(current);

    const baselineExistingIds = baselineOrdered
        .filter((entry): entry is Extract<EditPhotoEntry, { kind: 'existing' }> => entry.kind === 'existing')
        .map((entry) => entry.id);

    const currentExistingIds = new Set(
        currentOrdered
            .filter((entry): entry is Extract<EditPhotoEntry, { kind: 'existing' }> => entry.kind === 'existing')
            .map((entry) => entry.id),
    );

    const deletes = baselineExistingIds.filter((id) => !currentExistingIds.has(id));

    const uploads = currentOrdered
        .filter((entry): entry is Extract<EditPhotoEntry, { kind: 'pending' }> => entry.kind === 'pending')
        .map((entry) => ({
            file: entry.file,
            isPrimary: entry.isPrimary,
            clientId: entry.clientId,
        }));

    const baselinePrimaryId = getPrimaryExistingId(baselineOrdered);
    const currentPrimaryId = getPrimaryExistingId(currentOrdered);
    const currentHasPendingPrimary = currentOrdered.some((entry) => entry.isPrimary && entry.kind === 'pending');

    const primaryChanged = baselinePrimaryId !== currentPrimaryId
        || currentHasPendingPrimary
        || baselineOrdered.some((entry) => entry.isPrimary) !== currentOrdered.some((entry) => entry.isPrimary);

    const orderChanged = !sameIdOrder(
        existingIdOrder(baselineOrdered).filter((id) => currentExistingIds.has(id)),
        existingIdOrder(currentOrdered),
    );

    const hasChanges = deletes.length > 0
        || uploads.length > 0
        || primaryChanged
        || orderChanged;

    return {
        deletes,
        uploads,
        primaryExistingId: currentPrimaryId,
        orderChanged,
        hasChanges,
    };
}

export function revokeEditPhotoPreviews(entries: EditPhotoEntry[]): void {
    for (const entry of entries) {
        if (entry.kind === 'pending') {
            URL.revokeObjectURL(entry.previewUrl);
        }
    }
}
