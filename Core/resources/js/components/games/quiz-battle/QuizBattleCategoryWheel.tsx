import { useMemo, useRef, useState } from 'react';
import { Coins, Shuffle } from 'lucide-react';
import { cn } from '@/lib/utils';

export type WheelCategory = { id: number; title_fa: string };

const SEGMENT_COLORS = ['#ff6b3d', '#ffc857', '#3de7ff'] as const;

function polar(cx: number, cy: number, r: number, angleDeg: number) {
    const rad = ((angleDeg - 90) * Math.PI) / 180;
    return { x: cx + r * Math.cos(rad), y: cy + r * Math.sin(rad) };
}

function slicePath(cx: number, cy: number, r: number, start: number, end: number) {
    const s = polar(cx, cy, r, start);
    const e = polar(cx, cy, r, end);
    const large = end - start > 180 ? 1 : 0;
    return `M ${cx} ${cy} L ${s.x} ${s.y} A ${r} ${r} 0 ${large} 1 ${e.x} ${e.y} Z`;
}

export function QuizBattleCategoryWheel({
    categories,
    rerollLabel,
    rerollCostLabel,
    canReroll,
    pending,
    onPick,
    onReroll,
    hint,
}: {
    categories: WheelCategory[];
    rerollLabel: string;
    rerollCostLabel?: string;
    canReroll: boolean;
    pending: boolean;
    onPick: (categoryId: number) => void;
    onReroll: () => void;
    hint: string;
}) {
    const [hoverIndex, setHoverIndex] = useState<number | null>(null);
    const [spinning, setSpinning] = useState(false);
    const svgRef = useRef<SVGSVGElement>(null);
    const size = 280;
    const cx = size / 2;
    const cy = size / 2;
    const r = 118;

    const slices = useMemo(() => {
        const n = Math.max(categories.length, 1);
        const sweep = 360 / n;
        return categories.map((cat, i) => {
            const start = i * sweep;
            const end = start + sweep;
            const mid = start + sweep / 2;
            const labelPos = polar(cx, cy, r * 0.58, mid);
            return { cat, i, start, end, mid, labelPos, color: SEGMENT_COLORS[i % SEGMENT_COLORS.length] };
        });
    }, [categories, cx, cy, r]);

    const pickFromPoint = (clientX: number, clientY: number) => {
        const svg = svgRef.current;
        if (!svg || pending || categories.length === 0) return;
        const rect = svg.getBoundingClientRect();
        const x = clientX - rect.left - rect.width / 2;
        const y = clientY - rect.top - rect.height / 2;
        const dist = Math.hypot(x, y);
        if (dist < 28 || dist > rect.width / 2) return;
        let deg = (Math.atan2(y, x) * 180) / Math.PI + 90;
        if (deg < 0) deg += 360;
        const sweep = 360 / categories.length;
        const index = Math.min(categories.length - 1, Math.floor(deg / sweep));
        setSpinning(true);
        window.setTimeout(() => {
            onPick(categories[index].id);
            setSpinning(false);
        }, 280);
    };

    return (
        <div className="qb-wheel">
            {canReroll ? (
                <button
                    type="button"
                    className="qb-wheel__reroll"
                    disabled={pending}
                    onClick={onReroll}
                >
                    <Shuffle className="h-4 w-4" />
                    <span>{rerollLabel}</span>
                    {rerollCostLabel ? (
                        <span className="qb-wheel__cost">
                            <Coins className="h-3.5 w-3.5" />
                            {rerollCostLabel}
                        </span>
                    ) : null}
                </button>
            ) : (
                <div className="qb-wheel__reroll qb-wheel__reroll--spacer" aria-hidden />
            )}

            <p className="qb-wheel__hint">{hint}</p>

            <div className={cn('qb-wheel__stage', spinning && 'qb-wheel__stage--spin')}>
                <svg
                    ref={svgRef}
                    viewBox={`0 0 ${size} ${size}`}
                    className="qb-wheel__svg"
                    role="img"
                    aria-label={hint}
                    onClick={(e) => pickFromPoint(e.clientX, e.clientY)}
                    onMouseLeave={() => setHoverIndex(null)}
                    onMouseMove={(e) => {
                        const svg = svgRef.current;
                        if (!svg || categories.length === 0) return;
                        const rect = svg.getBoundingClientRect();
                        const x = e.clientX - rect.left - rect.width / 2;
                        const y = e.clientY - rect.top - rect.height / 2;
                        let deg = (Math.atan2(y, x) * 180) / Math.PI + 90;
                        if (deg < 0) deg += 360;
                        const sweep = 360 / categories.length;
                        setHoverIndex(Math.min(categories.length - 1, Math.floor(deg / sweep)));
                    }}
                >
                    <circle cx={cx} cy={cy} r={r + 6} className="qb-wheel__rim" />
                    {slices.map(({ cat, i, start, end, labelPos, color }) => (
                        <g key={cat.id}>
                            <path
                                d={slicePath(cx, cy, r, start, end)}
                                fill={color}
                                className={cn(
                                    'qb-wheel__slice',
                                    hoverIndex === i && 'qb-wheel__slice--hot',
                                )}
                                opacity={hoverIndex === null || hoverIndex === i ? 1 : 0.72}
                            />
                            <text
                                x={labelPos.x}
                                y={labelPos.y}
                                textAnchor="middle"
                                dominantBaseline="middle"
                                className="qb-wheel__label"
                            >
                                {cat.title_fa.length > 12
                                    ? `${cat.title_fa.slice(0, 11)}…`
                                    : cat.title_fa}
                            </text>
                        </g>
                    ))}
                    <circle cx={cx} cy={cy} r={34} className="qb-wheel__hub" />
                    <text
                        x={cx}
                        y={cy}
                        textAnchor="middle"
                        dominantBaseline="middle"
                        className="qb-wheel__hub-text"
                    >
                        VS
                    </text>
                </svg>
                <div className="qb-wheel__pointer" aria-hidden />
            </div>
        </div>
    );
}
