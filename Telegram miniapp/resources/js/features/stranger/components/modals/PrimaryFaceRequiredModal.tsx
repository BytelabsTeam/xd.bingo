import { IconProfile } from '@/components/ui/AppIcon';
import { openPrimaryFaceEdit } from '@/features/stranger/controllers/primaryFaceController';
import { closePrimaryFaceRequiredModal } from '@/features/stranger/helpers/primaryFace';
import { useStrangerStore } from '../../state/strangerStore';

export function PrimaryFaceRequiredModal() {
    const open = useStrangerStore((s) => s.primaryFaceRequiredOpen);

    if (!open) {
        return null;
    }

    return (
        <div
            id="primary-face-required-modal"
            className="modal-overlay open ip-brutal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="primary-face-required-title"
            dir="rtl"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    closePrimaryFaceRequiredModal();
                }
            }}
        >
            <div className="ip-brutal-card pf-brutal-card">
                <button
                    type="button"
                    className="ip-brutal-close"
                    aria-label="بستن"
                    onClick={() => closePrimaryFaceRequiredModal()}
                >
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18" />
                        <line x1="6" y1="6" x2="18" y2="18" />
                    </svg>
                </button>

                <div className="pf-brutal-hero" aria-hidden="true">
                    <div className="pf-brutal-hero__frame">
                        <IconProfile width={44} height={44} />
                    </div>
                    <span className="pf-brutal-hero__badge">عکس اصلی</span>
                </div>

                <h2 id="primary-face-required-title" className="ip-brutal-card__title pf-brutal-card__title">
                    عکس اصلیت را بگذار
                </h2>
                <p className="ip-brutal-card__desc pf-brutal-card__desc">
                    تا وقتی یک عکس اصلی با چهره واضح نداشته باشی، در دیسکاوری به بقیه نشان داده نمی‌شوی و نمی‌توانی لایک یا پیام بفرستی.
                </p>

                <div className="ip-brutal-card__actions">
                    <button
                        type="button"
                        className="ip-brutal-card__btn ip-brutal-card__btn--primary"
                        onClick={() => openPrimaryFaceEdit()}
                    >
                        گذاشتن عکس اصلی
                    </button>
                </div>
            </div>
        </div>
    );
}
