import { RefreshCw } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/useLocale';
import { formatDateTime } from '@/lib/utils';

interface AnalyticsCacheBannerProps {
    cachedAt: string | null | undefined;
    expiresAt: string | null | undefined;
    isRefreshing?: boolean;
    onRefresh: () => void;
}

export function AnalyticsCacheBanner({
    cachedAt,
    expiresAt,
    isRefreshing,
    onRefresh,
}: AnalyticsCacheBannerProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-muted/40 px-4 py-3 text-sm">
            <div className="space-y-0.5 text-muted-foreground">
                {cachedAt && (
                    <p>
                        {t('admin.memberAnalytics.cache.updatedAt', {
                            time: formatDateTime(cachedAt, locale),
                        })}
                    </p>
                )}
                {expiresAt && (
                    <p className="text-xs">
                        {t('admin.memberAnalytics.cache.expiresAt', {
                            time: formatDateTime(expiresAt, locale),
                        })}
                    </p>
                )}
            </div>
            <Button
                variant="outline"
                size="sm"
                onClick={onRefresh}
                disabled={isRefreshing}
            >
                <RefreshCw className={`me-2 h-4 w-4 ${isRefreshing ? 'animate-spin' : ''}`} />
                {t('admin.memberAnalytics.cache.refresh')}
            </Button>
        </div>
    );
}
