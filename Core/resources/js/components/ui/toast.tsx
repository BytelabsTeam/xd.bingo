import * as React from 'react';
import * as ToastPrimitive from '@radix-ui/react-toast';
import { X } from 'lucide-react';
import { cn } from '@/lib/utils';

export const ToastProvider = ToastPrimitive.Provider;
export const ToastViewport = React.forwardRef<
    React.ComponentRef<typeof ToastPrimitive.Viewport>,
    React.ComponentPropsWithoutRef<typeof ToastPrimitive.Viewport>
>(({ className, ...props }, ref) => (
    <ToastPrimitive.Viewport
        ref={ref}
        className={cn(
            'fixed top-0 z-[100] flex max-h-screen w-full flex-col-reverse gap-2 p-4 safe-top sm:bottom-0 sm:end-0 sm:top-auto sm:flex-col md:max-w-[420px]',
            className,
        )}
        {...props}
    />
));
ToastViewport.displayName = ToastPrimitive.Viewport.displayName;

export const Toast = React.forwardRef<
    React.ComponentRef<typeof ToastPrimitive.Root>,
    React.ComponentPropsWithoutRef<typeof ToastPrimitive.Root> & { variant?: 'default' | 'destructive' }
>(({ className, variant = 'default', ...props }, ref) => (
    <ToastPrimitive.Root
        ref={ref}
        className={cn(
            'group pointer-events-auto relative flex w-full items-center justify-between gap-4 overflow-hidden rounded-xl border p-4 shadow-lg transition-all',
            variant === 'default' && 'border-border bg-card text-foreground',
            variant === 'destructive' && 'border-red-500/30 bg-red-500/10 text-red-700',
            className,
        )}
        {...props}
    />
));
Toast.displayName = ToastPrimitive.Root.displayName;

export const ToastTitle = React.forwardRef<
    React.ComponentRef<typeof ToastPrimitive.Title>,
    React.ComponentPropsWithoutRef<typeof ToastPrimitive.Title>
>(({ className, ...props }, ref) => (
    <ToastPrimitive.Title ref={ref} className={cn('text-sm font-semibold', className)} {...props} />
));
ToastTitle.displayName = ToastPrimitive.Title.displayName;

export const ToastDescription = React.forwardRef<
    React.ComponentRef<typeof ToastPrimitive.Description>,
    React.ComponentPropsWithoutRef<typeof ToastPrimitive.Description>
>(({ className, ...props }, ref) => (
    <ToastPrimitive.Description ref={ref} className={cn('text-sm opacity-90', className)} {...props} />
));
ToastDescription.displayName = ToastPrimitive.Description.displayName;

export function ToastClose() {
    return (
        <ToastPrimitive.Close className="rounded-lg p-1 opacity-70 transition-opacity hover:opacity-100">
            <X className="h-4 w-4" />
        </ToastPrimitive.Close>
    );
}

type ToastItem = {
    id: string;
    title: string;
    description?: string;
    variant?: 'default' | 'destructive';
};

const ToastContext = React.createContext<{
    toast: (item: Omit<ToastItem, 'id'>) => void;
} | null>(null);

export function useToast() {
    const ctx = React.useContext(ToastContext);
    if (!ctx) throw new Error('useToast must be used within Toaster');
    return ctx;
}

export function Toaster({ children }: { children?: React.ReactNode }) {
    const [toasts, setToasts] = React.useState<ToastItem[]>([]);

    const toast = React.useCallback((item: Omit<ToastItem, 'id'>) => {
        const id = crypto.randomUUID();
        setToasts((prev) => [...prev, { ...item, id }]);
    }, []);

    const remove = (id: string) => setToasts((prev) => prev.filter((t) => t.id !== id));

    return (
        <ToastContext.Provider value={{ toast }}>
            {children}
            <ToastProvider swipeDirection="right">
                {toasts.map((t) => (
                    <Toast key={t.id} variant={t.variant} duration={4000} onOpenChange={(open) => !open && remove(t.id)}>
                        <div className="grid gap-1">
                            <ToastTitle>{t.title}</ToastTitle>
                            {t.description && <ToastDescription>{t.description}</ToastDescription>}
                        </div>
                        <ToastClose />
                    </Toast>
                ))}
                <ToastViewport />
            </ToastProvider>
        </ToastContext.Provider>
    );
}
