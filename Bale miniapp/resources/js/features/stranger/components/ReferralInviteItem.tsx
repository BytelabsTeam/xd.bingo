import type { ReferralInvite } from '@/platform/api/types';
import { formatLedgerTime } from '../helpers';

interface ReferralInviteItemProps {
    invite: ReferralInvite;
}

export function ReferralInviteItem({ invite }: ReferralInviteItemProps) {
    const name = invite.display_name || 'کاربر';
    const when = invite.rewarded_at || invite.qualified_at || invite.invited_at;
    const initial = name.trim().slice(0, 1) || '؟';
    const statusKey = (invite.status || '').toLowerCase();

    return (
        <article className="referral-invite-item" role="listitem">
            <span className={`referral-invite-item__avatar referral-invite-item__avatar--${statusKey || 'invited'}`} aria-hidden="true">
                {initial}
            </span>
            <div className="referral-invite-item-body">
                <p className="referral-invite-item-name">{name}</p>
                {when ? (
                    <p className="referral-invite-item-time">{formatLedgerTime(when)}</p>
                ) : null}
            </div>
            {invite.status_label ? (
                <span className={`referral-invite-pill referral-invite-pill--${statusKey}`}>
                    {invite.status_label}
                </span>
            ) : null}
        </article>
    );
}
