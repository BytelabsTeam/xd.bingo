import { useCallback, useEffect, useMemo, useState } from 'react';
import type { PointerEvent as ReactPointerEvent, TouchEvent as ReactTouchEvent } from 'react';
import { createPortal } from 'react-dom';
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

export function DiscoveryFilterSheet() {
    const open = useStrangerStore((s) => s.discoveryFilterSheetOpen);
    const storedFilters = useStrangerStore((s) => s.discoveryFilters);
    const provinces = useStrangerStore((s) => s.provinces);
    const showToast = useStrangerStore((s) => s.showToast);

    const [ageMin, setAgeMin] = useState<number>(DISCOVERY_AGE_DEFAULT.min);
    const [ageMax, setAgeMax] = useState<number>(DISCOVERY_AGE_DEFAULT.max);
    const [provinceId, setProvinceId] = useState('');
    const [busy, setBusy] = useState(false);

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

    const provinceOptions = useMemo(
        () => [
            { value: '', label: 'همه استان‌ها' },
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
                onClick={(event) => event.stopPropagation()}
                onTouchStart={stopTouchPropagation}
                onTouchMove={stopTouchPropagation}
                onPointerDown={stopTouchPropagation}
            >
                <div className="dc-filter-sheet__handle" aria-hidden="true" />
                <header className="dc-filter-sheet__head">
                    <h2 className="dc-filter-sheet__title">فیلتر کشف</h2>
                    <p className="dc-filter-sheet__sub">سن و استان مورد نظرت رو انتخاب کن</p>
                </header>

                <section className="dc-filter-sheet__section">
                    <div className="dc-filter-sheet__section-head">
                        <h3 className="dc-filter-sheet__section-title">بازه سن</h3>
                        <span className="dc-filter-sheet__age-value">
                            {toPersianDigits(ageMin)} – {toPersianDigits(ageMax)} سال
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
                        placeholder="همه استان‌ها"
                        searchPlaceholder="جستجوی استان…"
                        emptyLabel="استانی پیدا نشد"
                    />
                </section>

                <div className="dc-filter-sheet__actions">
                    <button
                        type="button"
                        className="dc-filter-sheet__apply"
                        disabled={busy}
                        onClick={() => { void onApply(); }}
                    >
                        {busy ? 'در حال اعمال…' : 'اعمال فیلتر'}
                    </button>
                    <button
                        type="button"
                        className="dc-filter-sheet__clear"
                        disabled={busy || !canClear}
                        onClick={() => { void onClear(); }}
                    >
                        پاک کردن فیلترها
                    </button>
                </div>
            </div>
        </div>,
        document.body,
    );
}
