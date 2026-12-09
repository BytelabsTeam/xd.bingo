import type { ReactNode } from 'react';

interface PromoCardProps {
    title: string;
    description?: string;
    actionLabel: string;
    onAction?: () => void;
    actionHref?: string;
    icon?: ReactNode;
    className?: string;
}

export function PromoCard({
    title,
    description,
    actionLabel,
    onAction,
    actionHref,
    icon,
    className = '',
}: PromoCardProps) {
    const action = actionHref ? (
        <a href={actionHref} className="promo-card__action">{actionLabel}</a>
    ) : (
        <button type="button" className="promo-card__action" onClick={onAction}>
            {actionLabel}
        </button>
    );

    return (
        <div className={`promo-card ${className}`.trim()}>
            {icon}
            <div className="promo-card__body">
                <p className="promo-card__title">{title}</p>
                {description ? <p className="promo-card__desc">{description}</p> : null}
            </div>
            {action}
        </div>
    );
}
