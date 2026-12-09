import type { ReactNode } from 'react';

export interface EmptyStateAction {
    label: string;
    onClick: () => void;
    icon?: ReactNode;
    /** Visual weight of the button. Defaults to the filled primary style. */
    variant?: 'primary' | 'ghost';
}

interface EmptyStateProps {
    icon?: ReactNode;
    title: string;
    description?: string;
    /** Primary call-to-action shown below the copy (e.g. "start a new chat"). */
    action?: EmptyStateAction;
    /** Optional secondary, lower-emphasis action rendered under the primary CTA. */
    secondaryAction?: EmptyStateAction;
    className?: string;
    id?: string;
}

export function EmptyState({
    icon,
    title,
    description,
    action,
    secondaryAction,
    className = '',
    id,
}: EmptyStateProps) {
    return (
        <div id={id} className={`empty-state ${className}`.trim()}>
            {icon ? (
                <div className="empty-state__icon" aria-hidden="true">
                    <span className="empty-state__icon-glyph">{icon}</span>
                </div>
            ) : null}
            <h3 className="empty-state__title">{title}</h3>
            {description ? <p className="empty-state__desc">{description}</p> : null}
            {action || secondaryAction ? (
                <div className="empty-state__actions">
                    {action ? (
                        <button
                            type="button"
                            className={`empty-state__cta${
                                action.variant === 'ghost' ? ' empty-state__cta--ghost' : ''
                            }`}
                            onClick={action.onClick}
                        >
                            {action.icon ? (
                                <span className="empty-state__cta-icon">{action.icon}</span>
                            ) : null}
                            {action.label}
                        </button>
                    ) : null}
                    {secondaryAction ? (
                        <button
                            type="button"
                            className="empty-state__cta empty-state__cta--ghost"
                            onClick={secondaryAction.onClick}
                        >
                            {secondaryAction.icon ? (
                                <span className="empty-state__cta-icon">{secondaryAction.icon}</span>
                            ) : null}
                            {secondaryAction.label}
                        </button>
                    ) : null}
                </div>
            ) : null}
        </div>
    );
}
