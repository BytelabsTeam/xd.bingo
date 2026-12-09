import { cn } from '@/lib/utils';

export function Badge({
    className,
    variant = 'default',
    ...props
}: React.HTMLAttributes<HTMLSpanElement> & {
    variant?: 'default' | 'secondary' | 'success' | 'online' | 'outline' | 'destructive';
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                variant === 'default' && 'bg-brand/10 text-brand',
                variant === 'secondary' && 'bg-muted text-foreground',
                variant === 'success' && 'bg-status-positive-muted text-status-positive',
                variant === 'online' && 'bg-status-online text-status-online-foreground',
                variant === 'destructive' && 'bg-red-500/15 text-red-700',
                variant === 'outline' && 'border border-border text-muted-foreground',
                className,
            )}
            {...props}
        />
    );
}
