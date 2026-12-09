import { WifiOff } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { cn } from '@/lib/utils';

interface ChatConnectionBannerProps {
    className?: string;
}

export function ChatConnectionBanner({ className }: ChatConnectionBannerProps) {
    const { t } = useTranslation();
    const realtime = useRealtimeOptional();
    const state = realtime?.connectionState ?? 'disconnected';

    if (state === 'connected') {
        return null;
    }

    const reconnecting = state === 'connecting' || state === 'reconnecting';

    return (
        <div
            className={cn(
                'flex items-center justify-center gap-2 border-b border-border/60 bg-muted/80 px-3 py-2 text-center text-xs text-muted-foreground backdrop-blur-sm',
                className,
            )}
            role="status"
        >
            <WifiOff className="h-3.5 w-3.5 shrink-0 opacity-70" />
            <span>
                {reconnecting ? t('chat.liveReconnecting') : t('chat.liveDisconnectedBanner')}
            </span>
        </div>
    );
}
