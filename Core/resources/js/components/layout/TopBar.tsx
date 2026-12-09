import { ChevronLeft } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { plansApi } from '@/api/plans';
import { NotificationBell } from '@/components/notifications/NotificationBell';

interface TopBarProps {
    title?: string;
    showBalance?: boolean;
    trailing?: React.ReactNode;
    onBack?: () => void;
}

export function TopBar({ title, showBalance = true, trailing, onBack }: TopBarProps) {
    const { t } = useTranslation();
    const { data: snapshot } = useQuery({
        queryKey: ['plans-me'],
        queryFn: plansApi.me,
        enabled: showBalance,
        staleTime: 30_000,
    });

    return (
        <header className="sticky top-0 z-40 border-b border-border/80 bg-card/90 backdrop-blur-md safe-top">
            <div className="flex h-14 items-center justify-between gap-3 px-4">
                <div className="flex min-w-0 flex-1 items-center gap-2">
                    {onBack && (
                        <button
                            type="button"
                            onClick={onBack}
                            aria-label={t('common.back')}
                            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-foreground transition-colors hover:bg-muted active:bg-muted"
                        >
                            <ChevronLeft className="h-5 w-5 rtl:rotate-180" />
                        </button>
                    )}
                    {title ? (
                        <h1 className="truncate text-base font-semibold">{title}</h1>
                    ) : (
                        <span className="text-base font-semibold text-brand">{t('app.name')}</span>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    {showBalance && snapshot?.subscription.plan && (
                        <Link
                            to="/plans"
                            className="rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-medium text-zinc-800 dark:bg-zinc-800 dark:text-zinc-100"
                        >
                            {snapshot.subscription.plan.name}
                        </Link>
                    )}
                    <NotificationBell />
                    {trailing}
                </div>
            </div>
        </header>
    );
}
