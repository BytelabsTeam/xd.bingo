import { useMemo } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminAllTagsPanel } from '@/components/admin/tags/AdminAllTagsPanel';
import { AdminOwnTagsPanel } from '@/components/admin/tags/AdminOwnTagsPanel';
import { cn } from '@/lib/utils';

type TagsTab = 'all' | 'own';

export function AdminTagsPage() {
    const { t } = useTranslation();
    const [searchParams, setSearchParams] = useSearchParams();

    const tab: TagsTab = useMemo(() => {
        const value = searchParams.get('tab');
        return value === 'own' ? 'own' : 'all';
    }, [searchParams]);

    const setTab = (next: TagsTab) => {
        const params = new URLSearchParams(searchParams);
        if (next === 'all') {
            params.delete('tab');
        } else {
            params.set('tab', next);
        }
        setSearchParams(params, { replace: true });
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.tags.title')}
                description={t('admin.tags.description')}
            />

            <div className="mb-6 flex flex-wrap gap-2 border-b border-border pb-3">
                <button
                    type="button"
                    className={cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                        tab === 'all'
                            ? 'bg-brand/10 text-brand'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                    onClick={() => setTab('all')}
                >
                    {t('admin.tags.tabAll')}
                </button>
                <button
                    type="button"
                    className={cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                        tab === 'own'
                            ? 'bg-brand/10 text-brand'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                    onClick={() => setTab('own')}
                >
                    {t('admin.tags.tabOwn')}
                </button>
            </div>

            {tab === 'all' ? <AdminAllTagsPanel /> : <AdminOwnTagsPanel />}
        </div>
    );
}
