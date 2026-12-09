import { useState } from 'react';
import { IconCheck } from '@/components/ui/AppIcon';
import { applyReferralCode } from '@/features/stranger/controllers/referralController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

interface ReferralApplyFormProps {
    disabled?: boolean;
}

export function ReferralApplyForm({ disabled }: ReferralApplyFormProps) {
    const applying = useStrangerStore((s) => s.referralApplying);
    const referralStatus = useStrangerStore((s) => s.referralCode?.referral_status);
    const [code, setCode] = useState('');

    const alreadyReferred = Boolean(referralStatus);
    const isDisabled = disabled || applying || alreadyReferred;

    return (
        <section className="referral-apply" aria-labelledby="referral-apply-title">
            <div className="referral-apply__head">
                <h2 id="referral-apply-title" className="referral-section-title">
                    کد دعوت دوستت
                </h2>
                <p className="referral-apply-desc">
                    {alreadyReferred
                        ? 'قبلاً با کد دعوت ثبت‌نام کرده‌ای.'
                        : 'اگر با لینک دعوت نیامده‌ای، کد معرف را اینجا وارد کن.'}
                </p>
            </div>

            {alreadyReferred ? (
                <div className="referral-apply__done">
                    <span className="referral-apply__done-icon" aria-hidden="true">
                        <IconCheck width={18} height={18} />
                    </span>
                    <span>کد دعوت ثبت شده است</span>
                </div>
            ) : (
                <div className="referral-apply-row">
                    <input
                        type="text"
                        className="referral-apply-input"
                        value={code}
                        onChange={(e) => setCode(e.target.value.toUpperCase())}
                        placeholder="مثلاً ABC123"
                        maxLength={16}
                        disabled={isDisabled}
                        id="referral-apply-input"
                        autoComplete="off"
                        spellCheck={false}
                    />
                    <button
                        type="button"
                        className="referral-btn referral-btn--primary referral-apply-submit"
                        disabled={isDisabled || !code.trim()}
                        onClick={() => {
                            void applyReferralCode(code).then((ok) => {
                                if (ok) {
                                    setCode('');
                                }
                            });
                        }}
                        id="btn-referral-apply"
                    >
                        {applying ? '…' : 'ثبت'}
                    </button>
                </div>
            )}
        </section>
    );
}
