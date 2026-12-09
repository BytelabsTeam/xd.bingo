import { useMemo } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminCitiesPanel } from '@/components/admin/locations/AdminCitiesPanel';
import { AdminProvincesPanel } from '@/components/admin/locations/AdminProvincesPanel';
import { cn } from '@/lib/utils';

type LocationsTab = 'cities' | 'provinces';

export function AdminLocationsPage() {
    const { t } = useTranslation();
    const [searchParams, setSearchParams] = useSearchParams();

    const tab: LocationsTab = useMemo(() => {
        const value = searchParams.get('tab');
        return value === 'provinces' ? 'provinces' : 'cities';
    }, [searchParams]);

    const setTab = (next: LocationsTab) => {
        const params = new URLSearchParams(searchParams);
        if (next === 'cities') {
            params.delete('tab');
        } else {
            params.set('tab', next);
        }
        setSearchParams(params, { replace: true });
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.locations.title')}
                description={t('admin.locations.description')}
            />

            <div className="mb-6 flex flex-wrap gap-2 border-b border-border pb-3">
                <button
                    type="button"
                    className={cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                        tab === 'cities'
                            ? 'bg-brand/10 text-brand'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                    onClick={() => setTab('cities')}
                >
                    {t('admin.locations.tabCities')}
                </button>
                <button
                    type="button"
                    className={cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                        tab === 'provinces'
                            ? 'bg-brand/10 text-brand'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                    onClick={() => setTab('provinces')}
                >
                    {t('admin.locations.tabProvinces')}
                </button>
            </div>

            {tab === 'cities' ? <AdminCitiesPanel /> : <AdminProvincesPanel />}
        </div>
    );
}
