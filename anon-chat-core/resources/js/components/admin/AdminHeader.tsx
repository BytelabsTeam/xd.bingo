import { Link } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { LocaleToggle } from '@/components/layout/LocaleToggle';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

interface AdminHeaderProps {
    title?: string;
    sticky?: boolean;
}

export function AdminHeader({ title, sticky = true }: AdminHeaderProps) {
    const { t } = useTranslation();

    return (
        <header
            className={cn(
                'flex h-14 shrink-0 items-center justify-between gap-4 border-b border-border bg-card px-4 lg:px-6',
                sticky && 'sticky top-0 z-30',
            )}
        >
            <div className="flex min-w-0 items-center gap-3">
                <Button variant="ghost" size="sm" asChild className="shrink-0">
                    <Link to="/">
                        <ArrowLeft className="h-4 w-4" />
                        {t('admin.backToApp')}
                    </Link>
                </Button>
                {title && (
                    <h2 className="truncate text-sm font-semibold text-foreground lg:hidden">{title}</h2>
                )}
            </div>
            <LocaleToggle />
        </header>
    );
}
