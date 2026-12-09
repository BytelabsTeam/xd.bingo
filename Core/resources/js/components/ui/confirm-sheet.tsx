import { type ReactNode, useEffect } from 'react';
import { createPortal } from 'react-dom';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

interface ConfirmSheetProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: ReactNode;
    error?: string | null;
    confirmLabel: string;
    cancelLabel: string;
    onConfirm: () => void;
    confirming?: boolean;
    confirmDisabled?: boolean;
    destructive?: boolean;
}

export function ConfirmSheet({
    open,
    onOpenChange,
    title,
    description,
    error,
    confirmLabel,
    cancelLabel,
    onConfirm,
    confirming = false,
    confirmDisabled = false,
    destructive = false,
}: ConfirmSheetProps) {
    useEffect(() => {
        if (!open) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    if (!open) return null;

    return createPortal(
        <div className="fixed inset-0 z-[200]">
            <button
                type="button"
                className="absolute inset-0 bg-black/45"
                aria-label={cancelLabel}
                onClick={() => onOpenChange(false)}
            />

            <div className="absolute inset-x-0 bottom-0 mx-auto w-full max-w-[430px] sm:inset-x-auto sm:bottom-auto sm:left-1/2 sm:top-1/2 sm:-translate-x-1/2 sm:-translate-y-1/2 sm:max-w-sm">
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="confirm-sheet-title"
                    className={cn(
                        'relative bg-card shadow-2xl',
                        'rounded-t-[20px] p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))]',
                        'sm:rounded-2xl sm:pb-6',
                    )}
                >
                    <h2 id="confirm-sheet-title" className="pe-2 text-lg font-semibold text-foreground">
                        {title}
                    </h2>
                    {description && (
                        <div className="mt-2 text-sm leading-relaxed text-muted-foreground">{description}</div>
                    )}

                    {error && (
                        <div
                            role="alert"
                            className="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm leading-relaxed text-red-700"
                        >
                            {error}
                        </div>
                    )}

                    <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end sm:gap-3">
                        <Button variant="outline" onClick={() => onOpenChange(false)} disabled={confirming}>
                            {cancelLabel}
                        </Button>
                        <Button
                            variant={destructive ? 'destructive' : 'default'}
                            onClick={onConfirm}
                            disabled={confirming || confirmDisabled}
                        >
                            {confirming ? '…' : confirmLabel}
                        </Button>
                    </div>
                </div>
            </div>
        </div>,
        document.body,
    );
}
