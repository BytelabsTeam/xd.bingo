import { useLocale } from '@/hooks/useLocale';
import { formatCoins } from '@/lib/utils';

interface StatBarItem {
    label: string;
    value: number;
}

interface Member360StatBarsProps {
    items: StatBarItem[];
}

export function Member360StatBars({ items }: Member360StatBarsProps) {
    const { locale } = useLocale();
    const max = Math.max(1, ...items.map((i) => i.value));

    return (
        <div className="space-y-3">
            {items.map((item) => {
                const pct = (item.value / max) * 100;
                return (
                    <div key={item.label}>
                        <div className="mb-1 flex justify-between text-sm">
                            <span className="font-medium text-foreground">{item.label}</span>
                            <span className="text-muted-foreground">{formatCoins(item.value, locale)}</span>
                        </div>
                        <div className="h-2 overflow-hidden rounded-full bg-muted">
                            <div
                                className="h-full rounded-full bg-brand transition-all"
                                style={{ width: `${pct}%` }}
                            />
                        </div>
                    </div>
                );
            })}
        </div>
    );
}
