import { cn } from '@/lib/utils';

interface AnalyticsHeatmapTableProps {
    weeks: number[];
    cohorts: Array<{
        week_start: string;
        cohort_size: number;
        retention: Record<string, number | null>;
    }>;
    weekLabel: (week: number) => string;
    sizeLabel: string;
}

function retentionColor(value: number | null): string {
    if (value === null) {
        return 'bg-muted/40 text-muted-foreground';
    }
    if (value >= 70) {
        return 'bg-emerald-500/80 text-white';
    }
    if (value >= 40) {
        return 'bg-emerald-500/40 text-foreground';
    }
    if (value >= 20) {
        return 'bg-amber-500/40 text-foreground';
    }
    if (value > 0) {
        return 'bg-orange-500/30 text-foreground';
    }
    return 'bg-muted text-muted-foreground';
}

export function AnalyticsHeatmapTable({
    weeks,
    cohorts,
    weekLabel,
    sizeLabel,
}: AnalyticsHeatmapTableProps) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[560px] border-collapse text-sm">
                <thead>
                    <tr>
                        <th className="px-2 py-2 text-start font-medium text-muted-foreground">
                            Cohort
                        </th>
                        <th className="px-2 py-2 text-start font-medium text-muted-foreground">
                            {sizeLabel}
                        </th>
                        {weeks.map((w) => (
                            <th
                                key={w}
                                className="px-2 py-2 text-center font-medium text-muted-foreground"
                            >
                                {weekLabel(w)}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {cohorts.map((cohort) => (
                        <tr key={cohort.week_start} className="border-t border-border">
                            <td className="whitespace-nowrap px-2 py-1.5 font-medium">
                                {cohort.week_start}
                            </td>
                            <td className="px-2 py-1.5 text-muted-foreground">
                                {cohort.cohort_size}
                            </td>
                            {weeks.map((w) => {
                                const value = cohort.retention[String(w)] ?? null;
                                return (
                                    <td key={w} className="px-1 py-1">
                                        <div
                                            className={cn(
                                                'rounded px-2 py-1.5 text-center text-xs font-medium',
                                                retentionColor(value),
                                            )}
                                        >
                                            {value === null ? '—' : `${value}%`}
                                        </div>
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
