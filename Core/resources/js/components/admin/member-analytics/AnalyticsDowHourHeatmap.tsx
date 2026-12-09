import { cn } from '@/lib/utils';

interface AnalyticsDowHourHeatmapProps {
    cells: Array<{ dow: number; hour: number; engagers: number }>;
    dowLabels: string[];
}

function cellColor(value: number, max: number): string {
    if (max <= 0 || value <= 0) {
        return 'bg-muted/30 text-muted-foreground';
    }
    const ratio = value / max;
    if (ratio >= 0.75) {
        return 'bg-violet-600 text-white';
    }
    if (ratio >= 0.5) {
        return 'bg-violet-500/70 text-white';
    }
    if (ratio >= 0.25) {
        return 'bg-violet-400/50 text-foreground';
    }

    return 'bg-violet-300/30 text-foreground';
}

export function AnalyticsDowHourHeatmap({ cells, dowLabels }: AnalyticsDowHourHeatmapProps) {
    const max = cells.reduce((m, c) => Math.max(m, c.engagers), 0);
    const lookup = new Map(cells.map((c) => [`${c.dow}:${c.hour}`, c.engagers]));

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[720px] border-collapse text-xs">
                <thead>
                    <tr>
                        <th className="px-1 py-1 text-start font-medium text-muted-foreground"> </th>
                        {Array.from({ length: 24 }, (_, h) => (
                            <th
                                key={h}
                                className="px-0.5 py-1 text-center font-medium text-muted-foreground"
                            >
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {dowLabels.map((label, dow) => (
                        <tr key={label}>
                            <td className="whitespace-nowrap px-1 py-0.5 font-medium text-muted-foreground">
                                {label}
                            </td>
                            {Array.from({ length: 24 }, (_, h) => {
                                const value = lookup.get(`${dow}:${h}`) ?? 0;

                                return (
                                    <td key={h} className="p-0.5">
                                        <div
                                            title={`${label} ${h}:00 — ${value}`}
                                            className={cn(
                                                'rounded px-0.5 py-1 text-center tabular-nums',
                                                cellColor(value, max),
                                            )}
                                        >
                                            {value > 0 ? value : ''}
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
