import {
    Area,
    AreaChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

interface AnalyticsAreaChartProps {
    data: Array<Record<string, string | number>>;
    height?: number;
    color?: string;
    /** X-axis key. Defaults to `date` for member-analytics callers. */
    xKey?: string;
    /** Y-axis key. Defaults to `count`. */
    yKey?: string;
    gradientId?: string;
    yWidth?: number;
}

export function AnalyticsAreaChart({
    data,
    height = 240,
    color = '#60a5fa',
    xKey = 'date',
    yKey = 'count',
    gradientId = 'signupFill',
    yWidth = 36,
}: AnalyticsAreaChartProps) {
    return (
        <div className="w-full" style={{ height }}>
            <ResponsiveContainer width="100%" height="100%">
                <AreaChart
                    data={data}
                    margin={{ top: 8, right: 8, left: 0, bottom: 8 }}
                >
                    <defs>
                        <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
                            <stop offset="5%" stopColor={color} stopOpacity={0.25} />
                            <stop offset="95%" stopColor={color} stopOpacity={0.02} />
                        </linearGradient>
                    </defs>
                    <CartesianGrid
                        strokeDasharray="3 3"
                        className="stroke-border/60"
                        vertical={false}
                    />
                    <XAxis
                        dataKey={xKey}
                        tick={{ fontSize: 10, fill: 'hsl(var(--muted-foreground))' }}
                        tickLine={false}
                        axisLine={false}
                        minTickGap={40}
                    />
                    <YAxis
                        tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }}
                        tickLine={false}
                        axisLine={false}
                        allowDecimals={false}
                        width={yWidth}
                    />
                    <Tooltip
                        contentStyle={{
                            borderRadius: 10,
                            border: '1px solid hsl(var(--border))',
                            background: 'hsl(var(--card))',
                            boxShadow: '0 4px 12px rgb(0 0 0 / 0.08)',
                        }}
                    />
                    <Area
                        type="monotone"
                        dataKey={yKey}
                        stroke={color}
                        fill={`url(#${gradientId})`}
                        strokeWidth={2}
                        dot={false}
                        activeDot={{ r: 4, strokeWidth: 0 }}
                    />
                </AreaChart>
            </ResponsiveContainer>
        </div>
    );
}
