import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

export interface BarDatum {
    key: string;
    name: string;
    value: number;
    [extra: string]: string | number;
}

interface AnalyticsBarChartProps {
    data: BarDatum[];
    height?: number;
    color?: string;
    stackedKeys?: Array<{ key: string; name: string; color: string }>;
    hideXAxisLabels?: boolean;
}

function truncateLabel(label: string, max = 10): string {
    if (label.length <= max) {
        return label;
    }

    return `${label.slice(0, max)}…`;
}

export function AnalyticsBarChart({
    data,
    height = 240,
    color = '#60a5fa',
    stackedKeys,
    hideXAxisLabels = false,
}: AnalyticsBarChartProps) {
    const needsAngledLabels =
        !hideXAxisLabels &&
        data.some((item) => String(item.name).length > 8);

    return (
        <div className="w-full" style={{ height }}>
            <ResponsiveContainer width="100%" height="100%">
                <BarChart
                    data={data}
                    margin={{
                        top: 8,
                        right: 8,
                        left: 0,
                        bottom: needsAngledLabels ? 28 : 8,
                    }}
                >
                    <CartesianGrid
                        strokeDasharray="3 3"
                        className="stroke-border/60"
                        vertical={false}
                    />
                    <XAxis
                        dataKey="name"
                        tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }}
                        tickLine={false}
                        axisLine={false}
                        interval={0}
                        hide={hideXAxisLabels}
                        angle={needsAngledLabels ? -32 : 0}
                        textAnchor={needsAngledLabels ? 'end' : 'middle'}
                        height={needsAngledLabels ? 48 : 24}
                        tickFormatter={(value) => truncateLabel(String(value))}
                    />
                    <YAxis
                        tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }}
                        tickLine={false}
                        axisLine={false}
                        allowDecimals={false}
                        width={36}
                    />
                    <Tooltip
                        labelFormatter={(label) => String(label)}
                        contentStyle={{
                            borderRadius: 10,
                            border: '1px solid hsl(var(--border))',
                            background: 'hsl(var(--card))',
                            boxShadow: '0 4px 12px rgb(0 0 0 / 0.08)',
                        }}
                    />
                    {stackedKeys ? (
                        <>
                            <Legend
                                wrapperStyle={{ fontSize: 12, paddingTop: 8 }}
                                iconType="circle"
                                iconSize={8}
                            />
                            {stackedKeys.map((s) => (
                                <Bar
                                    key={s.key}
                                    dataKey={s.key}
                                    name={s.name}
                                    stackId="a"
                                    fill={s.color}
                                    radius={[4, 4, 0, 0]}
                                    maxBarSize={40}
                                />
                            ))}
                        </>
                    ) : (
                        <Bar
                            dataKey="value"
                            fill={color}
                            radius={[6, 6, 0, 0]}
                            maxBarSize={48}
                        />
                    )}
                </BarChart>
            </ResponsiveContainer>
        </div>
    );
}
