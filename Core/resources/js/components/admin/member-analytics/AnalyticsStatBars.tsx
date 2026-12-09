import { useLocale } from '@/hooks/useLocale';
import { cn, formatCoins } from '@/lib/utils';

export interface StatBarItem {
    key: string;
    label: string;
    value: number;
    color?: string;
}

interface AnalyticsStatBarsProps {
    items: StatBarItem[];
    maxValue?: number;
    total?: number;
    showPercent?: boolean;
    className?: string;
    emptyLabel?: string;
}

export function AnalyticsStatBars({
    items,
    maxValue,
    total,
    showPercent = true,
    className,
    emptyLabel,
}: AnalyticsStatBarsProps) {
    const { locale } = useLocale();
    const filtered = items.filter((item) => item.value > 0);
    const computedMax = maxValue ?? Math.max(1, ...filtered.map((item) => item.value));
    const computedTotal = total ?? filtered.reduce((sum, item) => sum + item.value, 0);

    if (filtered.length === 0) {
        return (
            <p className={cn('text-sm text-muted-foreground', className)}>
                {emptyLabel ?? '—'}
            </p>
        );
    }

    return (
        <div className={cn('space-y-3', className)}>
            {filtered.map((item) => {
                const pct = computedTotal > 0 ? (item.value / computedTotal) * 100 : 0;
                const width = (item.value / computedMax) * 100;

                return (
                    <div key={item.key}>
                        <div className="mb-1.5 flex items-center justify-between gap-3 text-sm">
                            <span className="min-w-0 truncate font-medium text-foreground">
                                {item.label}
                            </span>
                            <span className="shrink-0 text-muted-foreground">
                                {formatCoins(item.value, locale)}
                                {showPercent && (
                                    <span className="ms-1.5 text-xs">({pct.toFixed(1)}%)</span>
                                )}
                            </span>
                        </div>
                        <div className="h-2 overflow-hidden rounded-full bg-background/80">
                            <div
                                className="h-full rounded-full transition-all duration-500"
                                style={{
                                    width: `${width}%`,
                                    backgroundColor: item.color ?? 'hsl(var(--brand))',
                                }}
                            />
                        </div>
                    </div>
                );
            })}
        </div>
    );
}
