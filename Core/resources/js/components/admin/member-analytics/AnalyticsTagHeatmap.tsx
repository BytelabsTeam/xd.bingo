import { cn } from '@/lib/utils';

interface AnalyticsTagHeatmapProps {
    matrix: {
        self: Record<string, number>;
        desired: Record<string, number>;
    };
    selfLabel: string;
    desiredLabel: string;
    tagTypeLabel: (type: string) => string;
}

function cellColor(value: number, max: number): string {
    if (max <= 0 || value <= 0) {
        return 'bg-muted/50 text-muted-foreground';
    }
    const ratio = value / max;
    if (ratio >= 0.75) {
        return 'bg-violet-500/70 text-white';
    }
    if (ratio >= 0.4) {
        return 'bg-violet-500/40 text-foreground';
    }
    return 'bg-violet-500/20 text-foreground';
}

export function AnalyticsTagHeatmap({
    matrix,
    selfLabel,
    desiredLabel,
    tagTypeLabel,
}: AnalyticsTagHeatmapProps) {
    const types = Array.from(
        new Set([...Object.keys(matrix.self), ...Object.keys(matrix.desired)]),
    );
    const max = Math.max(
        0.01,
        ...types.flatMap((t) => [matrix.self[t] ?? 0, matrix.desired[t] ?? 0]),
    );

    if (types.length === 0) {
        return <p className="text-sm text-muted-foreground">—</p>;
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[400px] border-collapse text-sm">
                <thead>
                    <tr>
                        <th className="px-2 py-2 text-start font-medium text-muted-foreground">
                            Tag
                        </th>
                        <th className="px-2 py-2 text-center font-medium text-muted-foreground">
                            {selfLabel}
                        </th>
                        <th className="px-2 py-2 text-center font-medium text-muted-foreground">
                            {desiredLabel}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {types.map((type) => {
                        const selfVal = matrix.self[type] ?? 0;
                        const desiredVal = matrix.desired[type] ?? 0;
                        return (
                            <tr key={type} className="border-t border-border">
                                <td className="px-2 py-1.5 font-medium">{tagTypeLabel(type)}</td>
                                <td className="px-1 py-1">
                                    <div
                                        className={cn(
                                            'rounded px-2 py-1.5 text-center text-xs font-medium',
                                            cellColor(selfVal, max),
                                        )}
                                    >
                                        {selfVal}
                                    </div>
                                </td>
                                <td className="px-1 py-1">
                                    <div
                                        className={cn(
                                            'rounded px-2 py-1.5 text-center text-xs font-medium',
                                            cellColor(desiredVal, max),
                                        )}
                                    >
                                        {desiredVal}
                                    </div>
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}
