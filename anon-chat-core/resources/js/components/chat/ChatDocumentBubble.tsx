import { FileText } from 'lucide-react';
import { cn } from '@/lib/utils';

interface ChatDocumentBubbleProps {
    mediaUrl: string;
    fileName?: string;
    isOwn: boolean;
}

export function ChatDocumentBubble({ mediaUrl, fileName, isOwn }: ChatDocumentBubbleProps) {
    return (
        <a
            href={mediaUrl}
            target="_blank"
            rel="noopener noreferrer"
            className={cn(
                'flex min-w-[200px] items-center gap-3 rounded-xl px-2 py-2 transition-colors',
                isOwn ? 'hover:bg-white/10' : 'hover:bg-muted/60',
            )}
        >
            <span
                className={cn(
                    'flex h-10 w-10 shrink-0 items-center justify-center rounded-lg',
                    isOwn ? 'bg-white/15 text-white' : 'bg-brand/10 text-brand',
                )}
            >
                <FileText className="h-5 w-5" />
            </span>
            <span className="min-w-0 flex-1 truncate text-sm font-medium">
                {fileName ?? 'Document'}
            </span>
        </a>
    );
}
