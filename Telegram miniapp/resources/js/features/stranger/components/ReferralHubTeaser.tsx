import { openReferral } from '@/features/stranger/controllers/referralController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { IconReferral } from '@/components/ui/AppIcon';

export function ReferralHubTeaser() {
    const preview = useStrangerStore((s) => s.referralHubPreview);
    const loading = useStrangerStore((s) => s.referralHubPreviewLoading);

    const code = preview?.referral_code;
    const qualifiedCount = preview?.qualified_count ?? 0;
    const remaining = preview?.next_milestone?.remaining;

    return (
        <button
            type="button"
            className="referral-hub-teaser"
            onClick={() => openReferral().catch(() => {})}
            id="btn-open-referral"
            aria-label="دعوت از دوستان"
        >
            <span className="referral-hub-teaser-icon" aria-hidden="true">
                <IconReferral width={24} height={24} />
            </span>
            <span className="referral-hub-teaser-body">
                <span className="referral-hub-teaser-title">دعوت از دوستان</span>
                <span className="referral-hub-teaser-desc">
                    {loading && !code
                        ? 'در حال بارگذاری…'
                        : code
                            ? `کد شما: ${code}`
                            : 'دوستانت را دعوت کن و پلن رایگان بگیر'}
                </span>
            </span>
            <span className="referral-hub-teaser-meta">
                {remaining != null && remaining > 0
                    ? `${remaining.toLocaleString('fa-IR')} تا پاداش`
                    : qualifiedCount > 0
                        ? `${qualifiedCount.toLocaleString('fa-IR')} دعوت`
                        : 'مشاهده'}
            </span>
            <span className="referral-hub-teaser-chevron" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2">
                    <polyline points="9 18 15 12 9 6" />
                </svg>
            </span>
        </button>
    );
}
