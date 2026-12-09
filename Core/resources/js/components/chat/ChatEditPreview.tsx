import { Pencil, X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';

interface ChatEditPreviewProps {
    body: string | null;
    onClear: () => void;
    className?: string;
}

export function ChatEditPreview({ body, onClear, className }: ChatEditPreviewProps) {
    const { t } = useTranslation();
    const trimmed = body?.trim();
    const preview = trimmed || t('chat.replyQuoteEmpty');

    return (
        <div
            className={cn(
                'mx-3 mb-1.5 flex items-stretch gap-2 overflow-hidden rounded-xl bg-muted/80 py-2 pe-2 ps-2 ring-1 ring-border/80',
                className,
            )}
        >
            <div className="flex w-9 shrink-0 items-center justify-center self-stretch rounded-lg bg-brand/10 text-brand" aria-hidden>
                <Pencil className="h-4 w-4" />
            </div>
            <div className="min-w-0 flex-1">
                <p className="text-[11px] font-semibold leading-tight text-brand">{t('chat.edit.preview')}</p>
                <p className="mt-0.5 line-clamp-2 text-[13px] leading-snug text-foreground/80">{preview}</p>
            </div>
            <button
                type="button"
                onClick={onClear}
                className="shrink-0 self-center rounded-full p-1.5 text-muted-foreground transition-colors hover:bg-background/80 hover:text-foreground"
                aria-label={t('chat.edit.cancel')}
            >
                <X className="h-4 w-4" />
            </button>
        </div>
    );
}
