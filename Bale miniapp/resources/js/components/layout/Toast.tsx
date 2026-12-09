import React from 'react';
import type { SVGProps } from 'react';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import type { AlertType } from '@/features/stranger/state/strangerStore';

function IconSuccess() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.5} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <polyline points="20 6 9 17 4 12" />
        </svg>
    );
}

function IconError() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.5} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
        </svg>
    );
}

function IconWarning() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.5} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
            <line x1="12" y1="9" x2="12" y2="13" />
            <line x1="12" y1="17" x2="12.01" y2="17" />
        </svg>
    );
}

function IconInfo() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.5} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
        </svg>
    );
}

type SvgIcon = (props: SVGProps<SVGSVGElement>) => React.ReactElement;

const ALERT_ICONS: Record<AlertType, SvgIcon> = {
    success: IconSuccess,
    error: IconError,
    warning: IconWarning,
    info: IconInfo,
};

export function Toast() {
    const message = useStrangerStore((s) => s.toastMessage);
    const visible = useStrangerStore((s) => s.toastVisible);
    const type = useStrangerStore((s) => s.toastType);

    const Icon = ALERT_ICONS[type] ?? IconInfo;

    return (
        <div
            className={`alert-toast alert-toast--brutal alert-toast--${type}`}
            role="alert"
            aria-live="assertive"
            hidden={!visible}
        >
            <div className="alert-toast__icon">
                <Icon />
            </div>
            <p className="alert-toast__text">{message}</p>
        </div>
    );
}
