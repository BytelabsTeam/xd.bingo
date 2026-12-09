import type { ReactNode } from 'react';

interface MenuGroupProps {
    children: ReactNode;
    className?: string;
}

export function MenuGroup({ children, className = '' }: MenuGroupProps) {
    return <div className={`surface ${className}`.trim()}>{children}</div>;
}

interface MenuRowProps {
    icon?: ReactNode;
    label: string;
    description?: string;
    meta?: string;
    onClick?: () => void;
    href?: string;
    className?: string;
    id?: string;
}

export function MenuRow({
    icon,
    label,
    description,
    meta,
    onClick,
    href,
    className = '',
    id,
}: MenuRowProps) {
    const content = (
        <>
            {icon ? <span className="menu-row__icon">{icon}</span> : null}
            <span className="menu-row__body">
                <span className="menu-row__label">{label}</span>
                {description ? <span className="menu-row__desc">{description}</span> : null}
            </span>
            {meta ? <span className="menu-row__meta">{meta}</span> : null}
            <span className="menu-row__chevron" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2">
                    <polyline points="15 18 9 12 15 6"/>
                </svg>
            </span>
        </>
    );

    if (href) {
        return (
            <a id={id} href={href} className={`menu-row ${className}`.trim()}>
                {content}
            </a>
        );
    }

    return (
        <button id={id} type="button" className={`menu-row ${className}`.trim()} onClick={onClick}>
            {content}
        </button>
    );
}
