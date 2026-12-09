import { useEffect, useState } from 'react';
import { IconBolt, IconFilter } from '@/components/ui/AppIcon';
import { isBoostActive } from '@/features/stranger/controllers/boostController';
import { showScreen } from '@/features/stranger/controllers/navigationController';
import { hasActiveDiscoveryFilters } from '@/features/stranger/helpers/discoveryFilters';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { DiscoveryDeckProgress } from './DiscoveryDeckProgress';

interface DiscoveryHeaderProps {
    /** Deck progress — shown in the header center instead of a page title. */
    progressCurrentIndex?: number;
    progressTotalCards?: number;
    progressOnEndSlide?: boolean;
}

export function DiscoveryHeader({
    progressCurrentIndex = 0,
    progressTotalCards = 0,
    progressOnEndSlide = false,
}: DiscoveryHeaderProps) {
    const boostExpiresAt = useStrangerStore((s) => s.cachedProfile?.boost_expires_at);
    const discoveryFilters = useStrangerStore((s) => s.discoveryFilters);
    const filterSheetOpen = useStrangerStore((s) => s.discoveryFilterSheetOpen);
    const filtersActive = hasActiveDiscoveryFilters(discoveryFilters);
    const [boostActive, setBoostActive] = useState(() => isBoostActive(boostExpiresAt));

    useEffect(() => {
        setBoostActive(isBoostActive(boostExpiresAt));
        if (!boostExpiresAt || !isBoostActive(boostExpiresAt)) {
            return undefined;
        }
        const ms = Date.parse(boostExpiresAt) - Date.now();
        const id = window.setTimeout(() => setBoostActive(false), Math.max(0, ms + 50));
        return () => window.clearTimeout(id);
    }, [boostExpiresAt]);

    return (
        <header className="dc-brutal-header">
            <div className="dc-brutal-header__row">
                <button
                    type="button"
                    className={`dc-brutal-header__filter${filtersActive ? ' is-active' : ''}`}
                    data-discovery-filter-anchor
                    aria-label="فیلتر"
                    title="فیلتر"
                    aria-expanded={filterSheetOpen}
                    onClick={() => {
                        useStrangerStore.getState().setDiscoveryFilterSheetOpen(!filterSheetOpen);
                    }}
                >
                    <IconFilter width={22} height={22} aria-hidden="true" />
                    {filtersActive ? (
                        <span className="dc-brutal-header__filter-badge" aria-hidden="true" />
                    ) : null}
                </button>

                <div className="dc-brutal-header__progress">
                    <DiscoveryDeckProgress
                        currentIndex={progressCurrentIndex}
                        totalCards={progressTotalCards}
                        onEndSlide={progressOnEndSlide}
                    />
                </div>

                <button
                    type="button"
                    className={`dc-brutal-header__boost${boostActive ? ' is-active' : ''}`}
                    aria-label={boostActive ? 'بوست فعال — مشاهده وضعیت' : 'بوست کشف'}
                    title={boostActive ? 'بوست فعال' : 'بوست کشف'}
                    onClick={() => showScreen('boost')}
                >
                    <IconBolt width={22} height={22} filled={boostActive} aria-hidden="true" />
                    {boostActive ? (
                        <span className="dc-brutal-header__boost-badge" aria-hidden="true" />
                    ) : null}
                </button>
            </div>
        </header>
    );
}
