import { cn } from '@/lib/utils';

export function PageTransition({ children, className }: { children: React.ReactNode; className?: string }) {
    return (
        <div
            className={cn(
                'flex min-h-0 flex-1 flex-col overflow-hidden animate-in fade-in slide-in-from-bottom-2 duration-200 motion-reduce:animate-none',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function PageScroll({ children, className }: { children: React.ReactNode; className?: string }) {
    return (
        <div className={cn('app-scrollbar min-h-0 flex-1 overflow-y-auto overscroll-contain', className)}>
            {children}
        </div>
    );
}
