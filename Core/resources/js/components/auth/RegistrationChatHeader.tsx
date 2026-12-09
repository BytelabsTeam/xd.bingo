import { Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { LocaleToggle } from '@/components/layout/LocaleToggle';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { cn } from '@/lib/utils';

interface RegistrationChatHeaderProps {
    className?: string;
    subtitleKey?: string;
}

export function RegistrationChatHeader({
    className,
    subtitleKey = 'auth.chat.assistantSubtitle',
}: RegistrationChatHeaderProps) {
    const { t } = useTranslation();

    return (
        <header
            className={cn(
                'z-20 flex h-[52px] items-center gap-2 border-b border-border/80 bg-card/95 px-3 shadow-sm backdrop-blur-md safe-top',
                className,
            )}
        >
            <Avatar className="h-9 w-9 shrink-0 ring-2 ring-card">
                <AvatarFallback className="bg-gradient-to-br from-brand/20 to-brand/5 text-brand">
                    <Sparkles className="h-4 w-4" aria-hidden />
                </AvatarFallback>
            </Avatar>

            <div className="min-w-0 flex-1">
                <p className="truncate text-[15px] font-semibold leading-tight text-foreground">
                    {t('auth.chat.assistantName')}
                </p>
                <p className="truncate text-xs text-muted-foreground">{t(subtitleKey)}</p>
            </div>

            <LocaleToggle className="shrink-0" />
        </header>
    );
}
