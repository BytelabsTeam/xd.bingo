import {
    Cell,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
} from 'recharts';

const DEFAULT_COLORS = [
    '#60a5fa',
    '#f472b6',
    '#a78bfa',
    '#94a3b8',
    '#34d399',
    '#fbbf24',
    '#fb7185',
    '#22d3ee',
];

export interface DonutSlice {
    key: string;
    name: string;
    value: number;
    color?: string;
}

interface AnalyticsDonutChartProps {
    data: DonutSlice[];
    height?: number;
    centerLabel?: string;
    centerValue?: string | number;
    showLegend?: boolean;
}

export function AnalyticsDonutChart({
    data,
    height = 220,
    centerLabel,
    centerValue,
    showLegend = false,
}: AnalyticsDonutChartProps) {
    const filtered = data.filter((d) => d.value > 0);
    const chartData =
        filtered.length > 0
            ? filtered
            : [{ key: 'empty', name: '—', value: 1, color: '#e4e4e7' }];
    const total = filtered.reduce((sum, d) => sum + d.value, 0);

    return (
        <div className="relative w-full" style={{ height }}>
            <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                    <Pie
                        data={chartData}
                        dataKey="value"
                        nameKey="name"
                        innerRadius="64%"
                        outerRadius="82%"
                        paddingAngle={filtered.length > 1 ? 3 : 0}
                        strokeWidth={2}
                        stroke="hsl(var(--card))"
                    >
                        {chartData.map((entry, index) => (
                            <Cell
                                key={entry.key}
                                fill={entry.color ?? DEFAULT_COLORS[index % DEFAULT_COLORS.length]}
                            />
                        ))}
                    </Pie>
                    <Tooltip
                        formatter={(value, name) => [
                            Number(value).toLocaleString(),
                            String(name),
                        ]}
                        contentStyle={{
                            borderRadius: 10,
                            border: '1px solid hsl(var(--border))',
                            background: 'hsl(var(--card))',
                            boxShadow: '0 4px 12px rgb(0 0 0 / 0.08)',
                        }}
                    />
                </PieChart>
            </ResponsiveContainer>
            {(centerLabel || centerValue !== undefined) && (
                <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                    {centerValue !== undefined && (
                        <span className="text-2xl font-bold tabular-nums text-foreground">
                            {centerValue}
                        </span>
                    )}
                    {centerLabel && (
                        <span className="mt-0.5 max-w-[7rem] text-center text-xs text-muted-foreground">
                            {centerLabel}
                        </span>
                    )}
                    {centerValue === undefined && total > 0 && (
                        <span className="text-2xl font-bold tabular-nums text-foreground">
                            {total.toLocaleString()}
                        </span>
                    )}
                </div>
            )}
            {showLegend && filtered.length > 0 && (
                <div className="absolute inset-x-0 bottom-0 flex flex-wrap justify-center gap-x-3 gap-y-1 px-2">
                    {filtered.map((entry, index) => (
                        <span key={entry.key} className="flex items-center gap-1 text-xs text-muted-foreground">
                            <span
                                className="h-2 w-2 rounded-full"
                                style={{
                                    backgroundColor:
                                        entry.color ?? DEFAULT_COLORS[index % DEFAULT_COLORS.length],
                                }}
                            />
                            {entry.name}
                        </span>
                    ))}
                </div>
            )}
        </div>
    );
}

export const GENDER_COLORS: Record<string, string> = {
    Male: '#60a5fa',
    Female: '#f472b6',
    Other: '#a78bfa',
    Unknown: '#cbd5e1',
};

export const CHART_COLORS = {
    primary: '#60a5fa',
    secondary: '#34d399',
    accent: '#a78bfa',
    warm: '#fbbf24',
    danger: '#fb7185',
    muted: '#94a3b8',
};
