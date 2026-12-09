import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface AnalyticsPanelProps {
    title?: string;
    subtitle?: string;
    children: ReactNode;
    className?: string;
}

export function AnalyticsPanel({ title, subtitle, children, className }: AnalyticsPanelProps) {
    return (
        <div
            className={cn(
                'rounded-xl border border-border/50 bg-muted/30 p-4 sm:p-5',
                className,
            )}
        >
            {title && <h3 className="mb-1 text-sm font-semibold text-foreground">{title}</h3>}
            {subtitle && <p className="mb-3 text-xs text-muted-foreground">{subtitle}</p>}
            {!subtitle && title && <div className="mb-3" />}
            {children}
        </div>
    );
}
