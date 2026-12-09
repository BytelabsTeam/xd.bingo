import { useLocale } from '@/hooks/useLocale';
import { cn, formatCoins } from '@/lib/utils';

export interface MetricListItem {
    key: string;
    label: string;
    value: number;
    percent?: number;
    color?: string;
}

interface AnalyticsMetricListProps {
    items: MetricListItem[];
    total?: number;
    showBar?: boolean;
    className?: string;
    compact?: boolean;
}

export function AnalyticsMetricList({
    items,
    total,
    showBar = false,
    className,
    compact = false,
}: AnalyticsMetricListProps) {
    const { locale } = useLocale();
    const filtered = items.filter((item) => item.value > 0);
    const computedTotal = total ?? filtered.reduce((sum, item) => sum + item.value, 0);
    const maxValue = Math.max(1, ...filtered.map((item) => item.value));

    if (filtered.length === 0) {
        return null;
    }

    return (
        <ul className={cn('space-y-2.5', className)}>
            {filtered.map((item) => {
                const pct =
                    item.percent ??
                    (computedTotal > 0 ? (item.value / computedTotal) * 100 : 0);

                return (
                    <li key={item.key}>
                        <div className="flex items-center justify-between gap-3">
                            <div className="flex min-w-0 items-center gap-2">
                                {item.color && (
                                    <span
                                        className="h-2.5 w-2.5 shrink-0 rounded-full"
                                        style={{ backgroundColor: item.color }}
                                    />
                                )}
                                <span
                                    className={cn(
                                        'truncate text-foreground',
                                        compact ? 'text-xs' : 'text-sm',
                                    )}
                                >
                                    {item.label}
                                </span>
                            </div>
                            <div className="shrink-0 text-end">
                                <span
                                    className={cn(
                                        'font-semibold tabular-nums text-foreground',
                                        compact ? 'text-sm' : 'text-base',
                                    )}
                                >
                                    {formatCoins(item.value, locale)}
                                </span>
                                <span className="ms-1.5 text-xs text-muted-foreground">
                                    {pct.toFixed(1)}%
                                </span>
                            </div>
                        </div>
                        {showBar && (
                            <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-background/80">
                                <div
                                    className="h-full rounded-full transition-all duration-500"
                                    style={{
                                        width: `${(item.value / maxValue) * 100}%`,
                                        backgroundColor: item.color ?? 'hsl(var(--brand))',
                                    }}
                                />
                            </div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
