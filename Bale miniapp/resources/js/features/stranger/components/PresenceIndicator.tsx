import type { PartnerPresence } from '@/features/chat/types';
import { getPresenceUi } from '../lib/presenceDisplay';

type PresenceVariant = 'corner' | 'inline' | 'meta';

interface PresenceIndicatorProps {
    presence?: PartnerPresence | null;
    variant: PresenceVariant;
    className?: string;
}

export function PresenceIndicator({ presence, variant, className }: PresenceIndicatorProps) {
    const ui = getPresenceUi(presence);
    if (!ui) {
        return null;
    }

    const online = ui.kind === 'online';
    const label = online ? 'آنلاین' : ui.text;

    const rootClass = [
        'presence-indicator',
        `presence-indicator--${variant}`,
        online ? 'presence-indicator--online' : 'presence-indicator--last-seen',
        className,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <span className={rootClass} title={label} aria-label={label}>
            {online ? <span className="presence-indicator__dot" aria-hidden="true" /> : null}
            <span className="presence-indicator__text">{label}</span>
        </span>
    );
}
