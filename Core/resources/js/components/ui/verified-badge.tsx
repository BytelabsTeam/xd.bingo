import { BadgeCheck } from 'lucide-react';
import type { ElementType, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';

const iconSize = {
    sm: 'h-4 w-4',
    md: 'h-5 w-5',
} as const;

interface VerifiedBadgeProps {
    className?: string;
    size?: keyof typeof iconSize;
}

export function VerifiedBadge({ className, size = 'sm' }: VerifiedBadgeProps) {
    const { t } = useTranslation();

    return (
        <BadgeCheck
            className={cn('shrink-0 fill-sky-500 text-white dark:fill-sky-400', iconSize[size], className)}
            aria-label={t('common.verified')}
        />
    );
}

interface UserDisplayNameProps {
    children: ReactNode;
    verified?: boolean;
    className?: string;
    as?: ElementType;
}

export function UserDisplayName({
    children,
    verified = false,
    className,
    as: Component = 'span',
}: UserDisplayNameProps) {
    return (
        <Component className={cn('inline-flex min-w-0 max-w-full items-center gap-1', className)}>
            <span className="truncate">{children}</span>
            {verified && <VerifiedBadge />}
        </Component>
    );
}
