import type { ReferralCode } from '@/platform/api/types';
import { COIN_IMAGE_SRC, IconCopy } from '@/components/ui/AppIcon';
import {
    copyReferralCode,
    copyReferralLink,
    shareReferral,
} from '@/features/stranger/controllers/referralController';

interface ReferralShareHeroProps {
    data: ReferralCode | null;
    loading?: boolean;
}

export function ReferralShareHero({ data, loading }: ReferralShareHeroProps) {
    const code = data?.referral_code;

    return (
        <div className="referral-share-hero">
            <div className="referral-share-hero__glow" aria-hidden="true" />
            <div className="referral-share-hero__coin" aria-hidden="true">
                <span className="referral-share-hero__sparkle referral-share-hero__sparkle--1" />
                <span className="referral-share-hero__sparkle referral-share-hero__sparkle--2" />
                <span className="referral-share-hero__sparkle referral-share-hero__sparkle--3" />
                <span className="referral-share-hero__sparkle referral-share-hero__sparkle--4" />
                <div className="referral-share-hero__coin-orbit">
                    <div className="referral-share-hero__coin-disc referral-share-hero__coin-disc--front">
                        <img
                            className="referral-share-hero__coin-img"
                            src={COIN_IMAGE_SRC}
                            alt=""
                            width={78}
                            height={78}
                            draggable={false}
                        />
                        <span className="referral-share-hero__coin-shine" />
                    </div>
                    <div className="referral-share-hero__coin-disc referral-share-hero__coin-disc--back">
                        <img
                            className="referral-share-hero__coin-img"
                            src={COIN_IMAGE_SRC}
                            alt=""
                            width={78}
                            height={78}
                            draggable={false}
                        />
                    </div>
                </div>
            </div>
            <h1 className="referral-share-hero__title">دعوت از دوستان</h1>
            <p className="referral-share-hero__lead">
                لینک یا کد را بفرست؛ با تکمیل آنبوردینگ دوستت، به سمت پلن رایگان پیش می‌روی.
            </p>

            <div className="referral-share-hero__code-wrap">
                <span className="referral-share-hero__code-label">کد دعوت شما</span>
                <p className="referral-share-hero__code" id="referral-my-code">
                    {loading && !code ? '…' : code || '—'}
                </p>
            </div>

            <button
                type="button"
                className="referral-btn referral-btn--primary referral-share-hero__share"
                onClick={() => shareReferral().catch(() => {})}
                disabled={!code}
                id="btn-referral-share"
            >
                اشتراک‌گذاری دعوت
            </button>

            <div className="referral-share-hero__actions">
                <button
                    type="button"
                    className="referral-btn referral-btn--ghost"
                    onClick={() => copyReferralLink().catch(() => {})}
                    disabled={!code}
                    id="btn-referral-copy-link"
                >
                    <IconCopy width={16} height={16} aria-hidden="true" />
                    کپی لینک
                </button>
                <button
                    type="button"
                    className="referral-btn referral-btn--ghost"
                    onClick={() => copyReferralCode().catch(() => {})}
                    disabled={!code}
                    id="btn-referral-copy-code"
                >
                    <IconCopy width={16} height={16} aria-hidden="true" />
                    کپی کد
                </button>
            </div>
        </div>
    );
}
