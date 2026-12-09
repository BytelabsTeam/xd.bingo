import { useCallback, useEffect, useRef, useState } from 'react';

export const CAROUSEL_SWIPE_THRESHOLD = 40;

/** Finger-following: drag left → next, drag right → previous. */
export function photoIndexAfterSwipe(
    currentIndex: number,
    dragPx: number,
    photoCount: number,
    threshold = CAROUSEL_SWIPE_THRESHOLD,
): number {
    if (photoCount <= 1) {
        return 0;
    }
    if (dragPx < -threshold) {
        return Math.min(currentIndex + 1, photoCount - 1);
    }
    if (dragPx > threshold) {
        return Math.max(currentIndex - 1, 0);
    }

    return currentIndex;
}

export function carouselShowsControls(photoCount: number): boolean {
    return photoCount > 1;
}

export type ProfilePhotoCarouselVariant = 'hero' | 'card' | 'grid';

export interface ProfilePhotoCarouselProps {
    photos: string[];
    alt?: string;
    className?: string;
    variant?: ProfilePhotoCarouselVariant;
    index?: number;
    defaultIndex?: number;
    onIndexChange?: (index: number) => void;
    /** Live horizontal drag offset while parent (e.g. card discovery) handles touch. */
    dragOffsetPx?: number;
    /** When false, swipe is handled by parent; arrows/dots still work. */
    enableSwipe?: boolean;
    onImageError?: () => void;
    /** Fired after a horizontal drag so parents can suppress click. */
    onDragEnd?: () => void;
}

function CarouselChevron({ direction }: { direction: 'left' | 'right' }) {
    return (
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" aria-hidden="true">
            {direction === 'left' ? (
                <polyline points="15 18 9 12 15 6" />
            ) : (
                <polyline points="9 18 15 12 9 6" />
            )}
        </svg>
    );
}

function clampDragOffset(
    offset: number,
    index: number,
    photoCount: number,
    slideWidth: number,
): number {
    if (slideWidth <= 0 || photoCount <= 1) {
        return 0;
    }

    const atStart = index === 0 && offset > 0;
    const atEnd = index >= photoCount - 1 && offset < 0;

    if (atStart || atEnd) {
        return offset * 0.28;
    }

    return offset;
}

export function ProfilePhotoCarousel({
    photos,
    alt = '',
    className = '',
    variant = 'hero',
    index: controlledIndex,
    defaultIndex = 0,
    onIndexChange,
    dragOffsetPx = 0,
    enableSwipe = true,
    onImageError,
    onDragEnd,
}: ProfilePhotoCarouselProps) {
    const [uncontrolledIndex, setUncontrolledIndex] = useState(defaultIndex);
    const index = controlledIndex ?? uncontrolledIndex;
    const indexRef = useRef(index);

    const viewportRef = useRef<HTMLDivElement>(null);
    const [slideWidth, setSlideWidth] = useState(0);
    const [localDrag, setLocalDrag] = useState(0);
    const [animating, setAnimating] = useState(true);

    const pointerStartRef = useRef<{ x: number; y: number } | null>(null);
    const dragRef = useRef(0);
    const axisLockedRef = useRef<'x' | 'y' | null>(null);
    const didDragRef = useRef(false);

    useEffect(() => {
        indexRef.current = index;
    }, [index]);

    useEffect(() => {
        if (controlledIndex !== undefined) {
            return;
        }
        setUncontrolledIndex(defaultIndex);
    }, [photos, defaultIndex, controlledIndex]);

    useEffect(() => {
        const viewport = viewportRef.current;
        if (!viewport) {
            return;
        }

        const measure = () => {
            setSlideWidth(viewport.clientWidth);
        };

        measure();

        const observer = typeof ResizeObserver !== 'undefined'
            ? new ResizeObserver(measure)
            : null;
        observer?.observe(viewport);
        window.addEventListener('resize', measure);

        return () => {
            observer?.disconnect();
            window.removeEventListener('resize', measure);
        };
    }, [photos.length]);

    const setIndex = useCallback((next: number) => {
        const clamped = Math.max(0, Math.min(next, photos.length - 1));
        indexRef.current = clamped;
        if (controlledIndex === undefined) {
            setUncontrolledIndex(clamped);
        }
        onIndexChange?.(clamped);
    }, [controlledIndex, onIndexChange, photos.length]);

    const hasMultiple = photos.length > 1;
    const rawDrag = enableSwipe ? localDrag : dragOffsetPx;
    const dragOffset = clampDragOffset(rawDrag, index, photos.length, slideWidth);
    const translateX = slideWidth > 0
        ? -index * slideWidth + dragOffset
        : 0;
    const isDragging = enableSwipe ? !animating : dragOffsetPx !== 0;

    const finishDrag = useCallback((dx: number) => {
        setAnimating(true);
        setLocalDrag(0);
        pointerStartRef.current = null;
        axisLockedRef.current = null;
        dragRef.current = 0;

        const next = photoIndexAfterSwipe(indexRef.current, dx, photos.length);
        if (next !== indexRef.current) {
            setIndex(next);
        }

        if (didDragRef.current) {
            onDragEnd?.();
        }
        didDragRef.current = false;
    }, [onDragEnd, photos.length, setIndex]);

    const goNext = (event?: React.MouseEvent) => {
        event?.stopPropagation();
        event?.preventDefault();
        setAnimating(true);
        setIndex(indexRef.current + 1);
    };

    const goPrev = (event?: React.MouseEvent) => {
        event?.stopPropagation();
        event?.preventDefault();
        setAnimating(true);
        setIndex(indexRef.current - 1);
    };

    const onPointerDown = (event: React.PointerEvent) => {
        if (!enableSwipe || !hasMultiple || event.pointerType === 'mouse' && event.button !== 0) {
            return;
        }
        event.stopPropagation();
        pointerStartRef.current = { x: event.clientX, y: event.clientY };
        axisLockedRef.current = null;
        dragRef.current = 0;
        didDragRef.current = false;
        setAnimating(false);
        setLocalDrag(0);
        event.currentTarget.setPointerCapture(event.pointerId);
    };

    const onPointerMove = (event: React.PointerEvent) => {
        if (!enableSwipe || !hasMultiple || !pointerStartRef.current) {
            return;
        }

        const dx = event.clientX - pointerStartRef.current.x;
        const dy = event.clientY - pointerStartRef.current.y;

        if (!axisLockedRef.current) {
            if (Math.abs(dx) < 6 && Math.abs(dy) < 6) {
                return;
            }
            axisLockedRef.current = Math.abs(dx) >= Math.abs(dy) ? 'x' : 'y';
        }

        if (axisLockedRef.current !== 'x') {
            return;
        }

        event.stopPropagation();
        event.preventDefault();
        dragRef.current = dx;
        if (Math.abs(dx) > 4) {
            didDragRef.current = true;
        }
        setLocalDrag(dx);
    };

    const onPointerUp = (event: React.PointerEvent) => {
        if (!enableSwipe || !hasMultiple) {
            return;
        }
        event.stopPropagation();

        if (axisLockedRef.current === 'x') {
            finishDrag(dragRef.current);
        } else {
            pointerStartRef.current = null;
            axisLockedRef.current = null;
        }

        if (event.currentTarget.hasPointerCapture(event.pointerId)) {
            event.currentTarget.releasePointerCapture(event.pointerId);
        }
    };

    const onClickCapture = (event: React.MouseEvent) => {
        if (didDragRef.current) {
            event.stopPropagation();
            event.preventDefault();
            didDragRef.current = false;
        }
    };

    if (photos.length === 0) {
        return null;
    }

    return (
        <div
            className={`profile-photo-carousel profile-photo-carousel--${variant} ${className}`.trim()}
            onClickCapture={onClickCapture}
        >
            <div
                ref={viewportRef}
                className="profile-photo-carousel__viewport"
                aria-live="polite"
                onPointerDown={onPointerDown}
                onPointerMove={onPointerMove}
                onPointerUp={onPointerUp}
                onPointerCancel={onPointerUp}
            >
                <div
                    className="profile-photo-carousel__track"
                    style={{
                        width: slideWidth > 0 ? slideWidth * photos.length : '100%',
                        transform: `translate3d(${translateX}px, 0, 0)`,
                        transition: isDragging
                            ? 'none'
                            : 'transform 0.38s cubic-bezier(0.22, 1, 0.36, 1)',
                    }}
                >
                    {photos.map((url, photoIndex) => (
                        <div
                            key={`${url}-${photoIndex}`}
                            className="profile-photo-carousel__slide"
                            style={slideWidth > 0 ? { width: slideWidth } : undefined}
                        >
                            <img
                                src={url}
                                alt={alt}
                                className="profile-photo-carousel__img"
                                draggable={false}
                                onError={onImageError}
                            />
                        </div>
                    ))}
                </div>
            </div>

            {hasMultiple ? (
                <>
                    <button
                        type="button"
                        className="profile-photo-carousel__arrow profile-photo-carousel__arrow--prev"
                        disabled={index === 0}
                        aria-label="عکس قبلی"
                        onClick={goPrev}
                    >
                        <CarouselChevron direction="left" />
                    </button>
                    <button
                        type="button"
                        className="profile-photo-carousel__arrow profile-photo-carousel__arrow--next"
                        disabled={index >= photos.length - 1}
                        aria-label="عکس بعدی"
                        onClick={goNext}
                    >
                        <CarouselChevron direction="right" />
                    </button>
                    {variant !== 'card' ? (
                        <div className="profile-photo-carousel__dots" aria-hidden="true">
                            {photos.map((_, dotIndex) => (
                                <span
                                    key={dotIndex}
                                    className={`profile-photo-carousel__dot${dotIndex === index ? ' profile-photo-carousel__dot--active' : ''}`}
                                />
                            ))}
                        </div>
                    ) : null}
                </>
            ) : null}
        </div>
    );
}
