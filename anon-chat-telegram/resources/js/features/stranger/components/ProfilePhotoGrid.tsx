import { useMemo, useRef, useState } from 'react';
import {
    DndContext,
    DragOverlay,
    PointerSensor,
    closestCenter,
    useSensor,
    useSensors,
    type DragEndEvent,
    type DragOverEvent,
    type DragStartEvent,
} from '@dnd-kit/core';
import {
    SortableContext,
    rectSortingStrategy,
    useSortable,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import {
    getEditPhotoEntryKey,
    getSlotGridStyle,
    gridRowCount,
    insertAsPrimary,
    removeAtSlot,
    reorderEditPhotos,
    replaceAtSlot,
    sortEditPhotosForDisplay,
    visibleSlotCount,
    type EditPhotoEntry,
} from '@/features/stranger/helpers/photoEditHelpers';
import { MAX_AVATAR_BYTES } from '@/features/stranger/helpers';
import { refreshEditFieldError } from '@/features/stranger/controllers/editProfileController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { hapticImpact, hapticSelectionChanged } from '@/platform/telegram/haptics';

function validatePhotoFile(file: File): string | null {
    if (file.size > MAX_AVATAR_BYTES) {
        return 'حداکثر حجم عکس ۲۵ مگابایت است.';
    }

    if (!/^image\/(jpeg|png|webp)$/i.test(file.type)) {
        return 'فرمت عکس باید jpg، png یا webp باشد.';
    }

    return null;
}

function previewForEntry(entry: EditPhotoEntry): string {
    return entry.kind === 'existing' ? entry.url : entry.previewUrl;
}

interface SortablePhotoSlotProps {
    entry: EditPhotoEntry;
    index: number;
    disabled: boolean;
    onReplace: (slotIndex: number) => void;
    onDelete: (slotIndex: number, event: React.MouseEvent) => void;
    shouldSuppressClick: () => boolean;
}

function SortablePhotoSlot({
    entry,
    index,
    disabled,
    onReplace,
    onDelete,
    shouldSuppressClick,
}: SortablePhotoSlotProps) {
    const id = getEditPhotoEntryKey(entry);
    const isMain = index === 0;
    const placement = getSlotGridStyle(index);
    const {
        attributes,
        listeners,
        setNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id, disabled });

    const style: React.CSSProperties = {
        gridColumn: placement.gridColumn,
        gridRow: placement.gridRow,
        transform: CSS.Transform.toString(transform),
        transition,
    };

    return (
        <div
            ref={setNodeRef}
            className={`edit-photo-slot-wrap${isDragging ? ' edit-photo-slot-wrap--dragging' : ''}`}
            style={style}
        >
            <button
                type="button"
                className={`edit-photo-slot${isDragging ? ' edit-photo-slot--ghost' : ''}`}
                aria-label={isMain ? 'عکس اصلی پروفایل' : 'عکس پروفایل'}
                onClick={() => {
                    if (shouldSuppressClick()) {
                        return;
                    }
                    onReplace(index);
                }}
                {...attributes}
                {...listeners}
            >
                {isMain ? (
                    <span className="edit-photo-badge">عکس اصلی</span>
                ) : null}
                <img src={previewForEntry(entry)} alt="" className="edit-photo-img" draggable={false} />
            </button>

            {!isMain ? (
                <button
                    type="button"
                    className="edit-photo-delete"
                    aria-label="حذف عکس"
                    onClick={(event) => onDelete(index, event)}
                    onPointerDown={(event) => event.stopPropagation()}
                >
                    <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true">
                        <path
                            d="M6 6 L18 18 M18 6 L6 18"
                            stroke="currentColor"
                            strokeWidth="2.2"
                            strokeLinecap="round"
                        />
                    </svg>
                </button>
            ) : null}
        </div>
    );
}

export function ProfilePhotoGrid() {
    const editPhotos = useStrangerStore((s) => s.editPhotos);
    const maxProfilePhotos = useStrangerStore((s) => s.maxProfilePhotos);
    const setEditPhotos = useStrangerStore((s) => s.setEditPhotos);
    const showToast = useStrangerStore((s) => s.showToast);

    const fileInputRef = useRef<HTMLInputElement>(null);
    const [activeSlot, setActiveSlot] = useState<number | null>(null);
    const [activeId, setActiveId] = useState<string | null>(null);
    const lastOverIdRef = useRef<string | null>(null);
    const suppressClickRef = useRef(false);

    const displayPhotos = sortEditPhotosForDisplay(editPhotos);
    const filledCount = editPhotos.length;
    const slotCount = visibleSlotCount(filledCount, maxProfilePhotos);
    const rows = gridRowCount(slotCount);
    const sortableIds = useMemo(
        () => displayPhotos.map((entry) => getEditPhotoEntryKey(entry)),
        [displayPhotos],
    );

    const sensors = useSensors(
        useSensor(PointerSensor, {
            activationConstraint: {
                delay: 200,
                tolerance: 8,
            },
        }),
    );

    const activeEntry = activeId
        ? displayPhotos.find((entry) => getEditPhotoEntryKey(entry) === activeId) ?? null
        : null;
    const activeIndex = activeEntry
        ? displayPhotos.findIndex((entry) => getEditPhotoEntryKey(entry) === activeId)
        : -1;

    const slots: Array<EditPhotoEntry | null> = [];
    for (let i = 0; i < slotCount; i += 1) {
        slots.push(displayPhotos[i] ?? null);
    }

    const openFilePicker = (slotIndex: number) => {
        if (filledCount >= maxProfilePhotos && !slots[slotIndex]) {
            showToast(`حداکثر ${maxProfilePhotos.toLocaleString('fa-IR')} عکس می‌توانید داشته باشید.`, 'warning');
            return;
        }

        setActiveSlot(slotIndex);
        fileInputRef.current?.click();
    };

    const handleFileSelected = (file: File | undefined) => {
        if (!file || activeSlot === null) {
            return;
        }

        const validationError = validatePhotoFile(file);
        if (validationError) {
            showToast(validationError, 'error');
            setActiveSlot(null);
            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
            return;
        }

        const previewUrl = URL.createObjectURL(file);
        const target = slots[activeSlot];
        const nextPhotos = target
            ? replaceAtSlot(editPhotos, activeSlot, file, previewUrl)
            : insertAsPrimary(editPhotos, file, previewUrl);

        setEditPhotos(nextPhotos);
        refreshEditFieldError('edit_photos');

        setActiveSlot(null);
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const handleDelete = (slotIndex: number, event: React.MouseEvent) => {
        event.stopPropagation();
        setEditPhotos(removeAtSlot(editPhotos, slotIndex));
        refreshEditFieldError('edit_photos');
    };

    const handleDragStart = (event: DragStartEvent) => {
        suppressClickRef.current = true;
        setActiveId(String(event.active.id));
        lastOverIdRef.current = String(event.active.id);
        hapticImpact('medium');
    };

    const handleDragOver = (event: DragOverEvent) => {
        const overId = event.over ? String(event.over.id) : null;
        if (!overId || overId === lastOverIdRef.current) {
            return;
        }

        lastOverIdRef.current = overId;
        hapticSelectionChanged();
    };

    const handleDragEnd = (event: DragEndEvent) => {
        const { active, over } = event;
        setActiveId(null);
        lastOverIdRef.current = null;

        if (!over || active.id === over.id) {
            return;
        }

        const fromIndex = displayPhotos.findIndex(
            (entry) => getEditPhotoEntryKey(entry) === String(active.id),
        );
        const toIndex = displayPhotos.findIndex(
            (entry) => getEditPhotoEntryKey(entry) === String(over.id),
        );

        if (fromIndex < 0 || toIndex < 0) {
            return;
        }

        setEditPhotos(reorderEditPhotos(editPhotos, fromIndex, toIndex));
        hapticImpact('light');
    };

    const handleDragCancel = () => {
        setActiveId(null);
        lastOverIdRef.current = null;
    };

    const shouldSuppressClick = () => {
        if (!suppressClickRef.current) {
            return false;
        }

        suppressClickRef.current = false;
        return true;
    };

    return (
        <div className="edit-photo-section">
            <input
                ref={fileInputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="hidden"
                onChange={(e) => handleFileSelected(e.target.files?.[0])}
            />

            <DndContext
                sensors={sensors}
                collisionDetection={closestCenter}
                onDragStart={handleDragStart}
                onDragOver={handleDragOver}
                onDragEnd={handleDragEnd}
                onDragCancel={handleDragCancel}
            >
                <SortableContext items={sortableIds} strategy={rectSortingStrategy}>
                    <div
                        className="edit-photo-grid"
                        style={{
                            '--edit-photo-rows': rows,
                        } as React.CSSProperties}
                    >
                        {slots.map((entry, index) => {
                            const placement = getSlotGridStyle(index);

                            if (!entry) {
                                return (
                                    <button
                                        key={`empty-${index}`}
                                        type="button"
                                        className="edit-photo-slot edit-photo-slot--add"
                                        style={{
                                            gridColumn: placement.gridColumn,
                                            gridRow: placement.gridRow,
                                        }}
                                        aria-label={`افزودن عکس ${(index + 1).toLocaleString('fa-IR')}`}
                                        onClick={() => openFilePicker(index)}
                                    >
                                        <span className="edit-photo-add-icon" aria-hidden="true">+</span>
                                    </button>
                                );
                            }

                            return (
                                <SortablePhotoSlot
                                    key={getEditPhotoEntryKey(entry)}
                                    entry={entry}
                                    index={index}
                                    disabled={filledCount < 2}
                                    onReplace={openFilePicker}
                                    onDelete={handleDelete}
                                    shouldSuppressClick={shouldSuppressClick}
                                />
                            );
                        })}
                    </div>
                </SortableContext>

                <DragOverlay dropAnimation={{
                    duration: 180,
                    easing: 'cubic-bezier(0.2, 0, 0, 1)',
                }}
                >
                    {activeEntry ? (
                        <div
                            className={`edit-photo-drag-overlay${activeIndex === 0 ? ' edit-photo-drag-overlay--main' : ''}`}
                        >
                            {activeIndex === 0 ? (
                                <span className="edit-photo-badge">عکس اصلی</span>
                            ) : null}
                            <img
                                src={previewForEntry(activeEntry)}
                                alt=""
                                className="edit-photo-img"
                                draggable={false}
                            />
                        </div>
                    ) : null}
                </DragOverlay>
            </DndContext>

            {filledCount >= 2 ? (
                <p className="edit-photo-hint">
                    عکس اول، عکس اصلی پروفایل شماست. برای تغییرش، عکس دلخواه را نگه دارید و به جای اول بکشید.
                </p>
            ) : null}
        </div>
    );
}
