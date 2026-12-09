import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

export interface FunnelDatum {
    key: string;
    name: string;
    count: number;
    percent_of_total?: number;
    percent_of_previous?: number;
}

interface AnalyticsFunnelChartProps {
    data: FunnelDatum[];
    height?: number;
    hideLabels?: boolean;
}

const FUNNEL_COLORS = [
    '#3b82f6',
    '#60a5fa',
    '#38bdf8',
    '#22d3ee',
    '#2dd4bf',
    '#34d399',
    '#a3e635',
    '#fbbf24',
];

export function AnalyticsFunnelChart({
    data,
    height = 280,
    hideLabels = false,
}: AnalyticsFunnelChartProps) {
    const chartData = data.map((entry, index) => ({
        ...entry,
        step: index + 1,
    }));

    return (
        <div className="w-full" style={{ height }}>
            <ResponsiveContainer width="100%" height="100%">
                <BarChart
                    data={chartData}
                    layout="vertical"
                    margin={{ top: 8, right: 16, left: hideLabels ? 8 : 12, bottom: 8 }}
                >
                    <CartesianGrid
                        strokeDasharray="3 3"
                        className="stroke-border/60"
                        horizontal={false}
                    />
                    <XAxis
                        type="number"
                        tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }}
                        tickLine={false}
                        axisLine={false}
                        allowDecimals={false}
                    />
                    <YAxis
                        type="category"
                        dataKey={hideLabels ? 'step' : 'name'}
                        width={hideLabels ? 28 : 120}
                        tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }}
                        tickLine={false}
                        axisLine={false}
                    />
                    <Tooltip
                        formatter={(value, _name, item) => {
                            const payload = item?.payload as FunnelDatum | undefined;
                            const ofTotal =
                                payload?.percent_of_total !== undefined
                                    ? ` · ${payload.percent_of_total}%`
                                    : payload?.percent_of_previous !== undefined
                                      ? ` · ${payload.percent_of_previous}%`
                                      : '';
                            return [`${Number(value).toLocaleString()}${ofTotal}`, payload?.name ?? ''];
                        }}
                        contentStyle={{
                            borderRadius: 10,
                            border: '1px solid hsl(var(--border))',
                            background: 'hsl(var(--card))',
                            boxShadow: '0 4px 12px rgb(0 0 0 / 0.08)',
                        }}
                    />
                    <Bar dataKey="count" radius={[0, 8, 8, 0]} maxBarSize={32}>
                        {chartData.map((entry, index) => (
                            <Cell
                                key={entry.key}
                                fill={FUNNEL_COLORS[index % FUNNEL_COLORS.length]}
                            />
                        ))}
                    </Bar>
                </BarChart>
            </ResponsiveContainer>
        </div>
    );
}
