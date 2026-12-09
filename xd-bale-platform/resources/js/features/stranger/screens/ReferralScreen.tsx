import type { ReferralInvite } from '@/platform/api/types';
import { IconChevronLeft, IconCoin, IconCopy, IconPaperPlane } from '@/components/ui/AppIcon';
import { goBack } from '@/features/stranger/controllers/navigationController';
import { openFaq } from '@/features/stranger/controllers/legalController';
import {
    copyReferralCode,
    shareReferral,
} from '@/features/stranger/controllers/referralController';
import { ReferralMilestoneProgress } from '../components/ReferralMilestoneProgress';
import { formatLedgerTime } from '../helpers';
import { useStrangerStore } from '../state/strangerStore';

function FrBrutalInviteRow({ invite }: { invite: ReferralInvite }) {
    const name = invite.display_name || 'کاربر';
    const when = invite.rewarded_at || invite.qualified_at || invite.invited_at;
    const statusKey = (invite.status || '').toLowerCase();
    const initial = name.trim().slice(0, 1) || '؟';

    return (
        <div className="fr-brutal__invite-row" role="listitem">
            <span
                className={`fr-brutal__invite-avatar fr-brutal__invite-avatar--${statusKey || 'invited'}`}
                aria-hidden="true"
            >
                {initial}
            </span>
            <div className="fr-brutal__invite-copy">
                <p className="fr-brutal__invite-name">{name}</p>
                {when ? (
                    <p className="fr-brutal__invite-meta">{formatLedgerTime(when)}</p>
                ) : null}
            </div>
            {invite.status_label ? (
                <span className={`fr-brutal__invite-pill fr-brutal__invite-pill--${statusKey}`}>
                    {invite.status_label}
                </span>
            ) : null}
        </div>
    );
}

export function ReferralScreen() {
    const referralCode = useStrangerStore((s) => s.referralCode);
    const referralSummary = useStrangerStore((s) => s.referralSummary);
    const referralLoading = useStrangerStore((s) => s.referralLoading);
    const referralInvites = useStrangerStore((s) => s.referralInvites);

    const code = referralCode?.referral_code?.toUpperCase() ?? '';

    return (
        <section id="screen-referral" className="screen screen-referral screen-referral--brutal active">
            <div className="fr-brutal">
                <header className="fr-brutal__header">
                    <button
                        type="button"
                        className="fr-brutal__icon-btn fr-brutal__icon-btn--back"
                        aria-label="بازگشت"
                        onClick={() => goBack()}
                    >
                        <IconChevronLeft width={22} height={22} />
                    </button>
                    <h1 className="fr-brutal__title">دوستان</h1>
                    <button
                        type="button"
                        className="fr-brutal__icon-btn fr-brutal__icon-btn--help"
                        aria-label="راهنما"
                        onClick={() => openFaq()}
                    >
                        ?
                    </button>
                </header>

                <div className="fr-brutal__invite-panel">
                    <IconCoin className="fr-brutal__coin" width={72} height={72} />
                    <p className="fr-brutal__invite-heading">دعوت کن و پلن رایگان بگیر</p>
                    <div className="fr-brutal__code-box">
                        <code className="fr-brutal__code" id="referral-my-code">
                            {referralLoading && !code ? '········' : code || '—'}
                        </code>
                        <button
                            type="button"
                            className="fr-brutal__code-copy"
                            aria-label="کپی کد دعوت"
                            onClick={() => copyReferralCode().catch(() => {})}
                            disabled={!code}
                            id="btn-referral-copy-code"
                        >
                            <IconCopy width={18} height={18} />
                        </button>
                    </div>
                </div>

                <button
                    type="button"
                    className="fr-brutal__send-btn"
                    onClick={() => shareReferral().catch(() => {})}
                    disabled={!code}
                    id="btn-referral-share"
                >
                    <span>ارسال دعوت</span>
                    <IconPaperPlane width={20} height={20} aria-hidden="true" />
                </button>

                <ReferralMilestoneProgress summary={referralSummary} loading={referralLoading} />

                <h2 className="fr-brutal__section-title">دوستانی که دعوت کردم</h2>

                <div className="fr-brutal__invites-panel">
                    {referralLoading && referralInvites.length === 0 ? (
                        <div className="fr-brutal__invite-row fr-brutal__invite-row--skeleton" aria-hidden="true" />
                    ) : referralInvites.length === 0 ? (
                        <p className="fr-brutal__invites-empty" id="referral-invites-empty">
                            هنوز کسی رو دعوت نکردی.
                        </p>
                    ) : (
                        <div id="referral-invites-list" className="fr-brutal__invites-list" role="list">
                            {referralInvites.map((invite) => (
                                <FrBrutalInviteRow key={invite.user_id} invite={invite} />
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}
