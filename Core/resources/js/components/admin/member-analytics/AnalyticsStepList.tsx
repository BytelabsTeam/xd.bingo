import { useLocale } from '@/hooks/useLocale';
import { cn, formatCoins } from '@/lib/utils';

export interface StepListItem {
    key: string;
    label: string;
    count: number;
    percent?: number;
}

interface AnalyticsStepListProps {
    items: StepListItem[];
    className?: string;
}

export function AnalyticsStepList({ items, className }: AnalyticsStepListProps) {
    const { locale } = useLocale();

    if (items.length === 0) {
        return null;
    }

    return (
        <ol className={cn('space-y-2', className)}>
            {items.map((item, index) => (
                <li
                    key={item.key}
                    className="flex items-start gap-3 rounded-lg bg-background/60 px-3 py-2.5"
                >
                    <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground">
                        {index + 1}
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="text-sm font-medium text-foreground">{item.label}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            {formatCoins(item.count, locale)}
                            {item.percent !== undefined && (
                                <span className="ms-1.5">· {item.percent.toFixed(1)}%</span>
                            )}
                        </p>
                    </div>
                </li>
            ))}
        </ol>
    );
}
