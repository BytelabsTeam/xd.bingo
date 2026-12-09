import { useCallback, useEffect, useLayoutEffect, useMemo, useState } from 'react';
import type { CSSProperties, PointerEvent as ReactPointerEvent, TouchEvent as ReactTouchEvent } from 'react';
import { createPortal } from 'react-dom';
import { IconClose } from '@/components/ui/AppIcon';
import { AgeRangeSlider } from '@/components/ui/AgeRangeSlider';
import { SearchableSelect } from '@/components/ui/SearchableSelect';
import { loadProvinces } from '../controllers/editProfileController';
import {
    applyDiscoveryFilters,
    clearDiscoveryFilters,
} from '../controllers/usersController';
import {
    DISCOVERY_AGE_BOUNDS,
    DISCOVERY_AGE_DEFAULT,
    discoveryFiltersDraftFromStored,
    hasActiveDiscoveryFilters,
    toDiscoveryFiltersPayload,
} from '../helpers/discoveryFilters';
import { useStrangerStore } from '../state/strangerStore';

function toPersianDigits(text: string | number): string {
    return String(text).replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)] ?? digit);
}

function stopTouchPropagation(event: ReactTouchEvent | ReactPointerEvent): void {
    event.stopPropagation();
}

function panelStyleUnderFilterAnchor(): CSSProperties {
    const anchor = document.querySelector<HTMLElement>('[data-discovery-filter-anchor]');
    const gap = 10;
    const sidePad = 12;
    const maxWidth = Math.min(352, window.innerWidth - sidePad * 2);

    if (!anchor) {
        return {
            top: `calc(12px + var(--safe-top, 0px) + 56px)`,
            left: sidePad,
            right: sidePad,
            width: maxWidth,
            marginInline: 'auto',
            maxHeight: `calc(100vh - 88px - var(--safe-top, 0px) - var(--safe-bottom, 0px))`,
        };
    }

    const rect = anchor.getBoundingClientRect();
    const top = Math.min(rect.bottom + gap, window.innerHeight * 0.22);

    return {
        top,
        left: sidePad,
        right: sidePad,
        width: maxWidth,
        marginInline: 'auto',
        maxHeight: `calc(100vh - ${top + 16}px - var(--safe-bottom, 0px))`,
    };
}

export function DiscoveryFilterSheet() {
    const open = useStrangerStore((s) => s.discoveryFilterSheetOpen);
    const storedFilters = useStrangerStore((s) => s.discoveryFilters);
    const provinces = useStrangerStore((s) => s.provinces);
    const showToast = useStrangerStore((s) => s.showToast);

    const [ageMin, setAgeMin] = useState<number>(DISCOVERY_AGE_DEFAULT.min);
    const [ageMax, setAgeMax] = useState<number>(DISCOVERY_AGE_DEFAULT.max);
    const [provinceId, setProvinceId] = useState('');
    const [busy, setBusy] = useState(false);
    const [panelStyle, setPanelStyle] = useState<CSSProperties>({});

    useEffect(() => {
        if (!open) {
            return;
        }
        const draft = discoveryFiltersDraftFromStored(storedFilters);
        setAgeMin(draft.ageMin);
        setAgeMax(draft.ageMax);
        setProvinceId(draft.provinceId);
        void loadProvinces().catch(() => undefined);
    }, [open, storedFilters]);

    useLayoutEffect(() => {
        if (!open) {
            return;
        }
        const reposition = () => setPanelStyle(panelStyleUnderFilterAnchor());
        reposition();
        window.addEventListener('resize', reposition);
        window.addEventListener('scroll', reposition, true);
        return () => {
            window.removeEventListener('resize', reposition);
            window.removeEventListener('scroll', reposition, true);
        };
    }, [open]);

    const provinceOptions = useMemo(
        () => [
            { value: '', label: 'همه استان ها' },
            ...provinces.map((province) => ({
                value: String(province.id ?? ''),
                label: province.name_fa || province.name_en,
            })).filter((option) => option.value !== ''),
        ],
        [provinces],
    );

    const close = useCallback(() => {
        if (busy) {
            return;
        }
        useStrangerStore.getState().setDiscoveryFilterSheetOpen(false);
    }, [busy]);

    const onAgeMinChange = useCallback((value: number) => {
        setAgeMin(Math.min(value, ageMax));
    }, [ageMax]);

    const onAgeMaxChange = useCallback((value: number) => {
        setAgeMax(Math.max(value, ageMin));
    }, [ageMin]);

    const onApply = useCallback(async () => {
        if (busy) {
            return;
        }
        setBusy(true);
        try {
            await applyDiscoveryFilters(toDiscoveryFiltersPayload(ageMin, ageMax, provinceId));
            useStrangerStore.getState().setDiscoveryFilterSheetOpen(false);
        } catch (err) {
            showToast(err instanceof Error ? err.message : 'خطا در اعمال فیلتر', 'error');
        } finally {
            setBusy(false);
        }
    }, [ageMax, ageMin, busy, provinceId, showToast]);

    const onClear = useCallback(async () => {
        if (busy) {
            return;
        }
        setBusy(true);
        try {
            await clearDiscoveryFilters();
            useStrangerStore.getState().setDiscoveryFilterSheetOpen(false);
        } catch (err) {
            showToast(err instanceof Error ? err.message : 'خطا در پاک کردن فیلتر', 'error');
        } finally {
            setBusy(false);
        }
    }, [busy, showToast]);

    if (!open) {
        return null;
    }

    const canClear = hasActiveDiscoveryFilters(storedFilters);

    // Portal outside `.dc-viewport` so z-index sits above the bottom nav (viewport is z-index 5).
    return createPortal(
        <div
            className="dc-filter-sheet"
            onClick={close}
            role="presentation"
            onTouchStart={stopTouchPropagation}
            onTouchMove={stopTouchPropagation}
            onTouchEnd={stopTouchPropagation}
            onPointerDown={stopTouchPropagation}
        >
            <div
                className="dc-filter-sheet__panel"
                role="dialog"
                aria-modal="true"
                aria-label="فیلتر کشف"
                style={panelStyle}
                onClick={(event) => event.stopPropagation()}
                onTouchStart={stopTouchPropagation}
                onTouchMove={stopTouchPropagation}
                onPointerDown={stopTouchPropagation}
            >
                <header className="dc-filter-sheet__head">
                    <button
                        type="button"
                        className="dc-filter-sheet__close"
                        aria-label="بستن"
                        disabled={busy}
                        onClick={close}
                    >
                        <IconClose width={16} height={16} aria-hidden="true" />
                    </button>
                    <h2 className="dc-filter-sheet__title">فیلتر کشف</h2>
                </header>

                <section className="dc-filter-sheet__section">
                    <div className="dc-filter-sheet__section-head">
                        <h3 className="dc-filter-sheet__section-title">بازه سن</h3>
                        <span className="dc-filter-sheet__age-value">
                            {toPersianDigits(ageMin)} - {toPersianDigits(ageMax)}
                        </span>
                    </div>
                    <AgeRangeSlider
                        className="dc-filter-sheet__slider"
                        min={DISCOVERY_AGE_BOUNDS.min}
                        max={DISCOVERY_AGE_BOUNDS.max}
                        valueMin={ageMin}
                        valueMax={ageMax}
                        onMinChange={onAgeMinChange}
                        onMaxChange={onAgeMaxChange}
                    />
                </section>

                <section className="dc-filter-sheet__section">
                    <h3 className="dc-filter-sheet__section-title">استان</h3>
                    <SearchableSelect
                        className="dc-filter-sheet__select"
                        value={provinceId}
                        onChange={setProvinceId}
                        options={provinceOptions}
                        placeholder="همه استان ها"
                        emptyLabel="استانی پیدا نشد"
                        searchable={false}
                    />
                </section>

                <div className="dc-filter-sheet__actions">
                    <button
                        type="button"
                        className="dc-filter-sheet__clear"
                        disabled={busy || !canClear}
                        onClick={() => { void onClear(); }}
                    >
                        حذف فیلتر ها
                    </button>
                    <button
                        type="button"
                        className="dc-filter-sheet__apply"
                        disabled={busy}
                        onClick={() => { void onApply(); }}
                    >
                        {busy ? 'در حال اعمال…' : 'اعمال فیلتر ها'}
                    </button>
                </div>
            </div>
        </div>,
        document.body,
    );
}
