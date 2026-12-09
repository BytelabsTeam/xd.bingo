import type { ReactNode, SVGProps } from 'react';
import type { PaymentStatus } from '@/platform/api/types';
import { useStrangerStore } from '../state/strangerStore';
import { cancelPendingPayment, openPlans } from '../controllers/plansController';
import { formatToman } from '../data/planPricing';

function IconSuccess(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <circle cx="12" cy="12" r="9" />
            <path d="M8 12.5l2.5 2.5L16 9" />
        </svg>
    );
}

function IconFailure(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <circle cx="12" cy="12" r="9" />
            <path d="M9 9l6 6M15 9l-6 6" />
        </svg>
    );
}

const FAILURE_MESSAGES: Record<Exclude<PaymentStatus, 'Pending' | 'Paid'>, string> = {
    Failed: 'پرداخت ناموفق بود. مبلغی از حساب شما کسر نشده است.',
    Expired: 'مهلت پرداخت به پایان رسید. لطفاً دوباره تلاش کنید.',
    Canceled: 'پرداخت لغو شد.',
};

function PaymentShell({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section
            id="screen-payment-result"
            className="screen screen-payment-result screen-payment-result--brutal active"
        >
            <div className="pr-brutal">
                <header className="pr-brutal__header">
                    <span className="pr-brutal__header-spacer" aria-hidden="true" />
                    <h1 className="pr-brutal__title">{title}</h1>
                    <span className="pr-brutal__header-spacer" aria-hidden="true" />
                </header>
                {children}
            </div>
        </section>
    );
}

export function PaymentResultScreen() {
    const payment = useStrangerStore((s) => s.paymentResult);
    const activePaymentId = useStrangerStore((s) => s.activePaymentId);
    const paymentCanceling = useStrangerStore((s) => s.paymentCanceling);

    const status = payment?.status ?? 'Pending';

    // Still polling (no terminal status yet).
    if (!payment || status === 'Pending') {
        return (
            <PaymentShell title="بررسی پرداخت">
                <div className="pr-brutal__card pr-brutal__card--pending">
                    <span className="pr-brutal__badge pr-brutal__badge--pending" aria-hidden="true">
                        <span className="pr-brutal__spinner" />
                    </span>
                    <h2 className="pr-brutal__heading">در حال بررسی پرداخت…</h2>
                    <p className="pr-brutal__text">
                        لطفاً چند لحظه صبر کنید؛ در حال دریافت نتیجه پرداخت از درگاه هستیم.
                    </p>
                    {activePaymentId ? (
                        <div className="pr-brutal__cancel">
                            <p className="pr-brutal__cancel-hint">
                                اگر پرداخت را انجام نداده‌اید، می‌توانید آن را لغو کنید.
                            </p>
                            <button
                                type="button"
                                className={`pr-brutal__cancel-btn${paymentCanceling ? ' pr-brutal__cancel-btn--loading' : ''}`}
                                onClick={() => void cancelPendingPayment()}
                                disabled={paymentCanceling}
                                aria-busy={paymentCanceling}
                            >
                                {paymentCanceling ? (
                                    <span className="pr-brutal__cancel-label">
                                        <span className="pr-brutal__cancel-dots" aria-hidden="true">
                                            <span />
                                            <span />
                                            <span />
                                        </span>
                                        در حال لغو…
                                    </span>
                                ) : (
                                    'لغو پرداخت'
                                )}
                            </button>
                        </div>
                    ) : null}
                </div>
            </PaymentShell>
        );
    }

    if (status === 'Paid') {
        return (
            <PaymentShell title="نتیجه پرداخت">
                <div className="pr-brutal__card pr-brutal__card--success">
                    <span className="pr-brutal__badge pr-brutal__badge--success" aria-hidden="true">
                        <IconSuccess width={36} height={36} />
                    </span>
                    <h2 className="pr-brutal__heading">پرداخت موفق بود</h2>
                    <p className="pr-brutal__text">
                        اشتراک شما فعال شد.
                    </p>
                    {payment.amount_irr ? (
                        <p className="pr-brutal__meta">
                            مبلغ پرداختی: {formatToman(payment.amount_irr)} تومان
                        </p>
                    ) : null}
                    <button
                        type="button"
                        className="pr-brutal__cta"
                        onClick={() => void openPlans()}
                    >
                        مشاهده پلن‌ها
                    </button>
                </div>
            </PaymentShell>
        );
    }

    const message = FAILURE_MESSAGES[status as Exclude<PaymentStatus, 'Pending' | 'Paid'>]
        ?? 'پرداخت انجام نشد.';

    return (
        <PaymentShell title="نتیجه پرداخت">
            <div className="pr-brutal__card pr-brutal__card--failure">
                <span className="pr-brutal__badge pr-brutal__badge--failure" aria-hidden="true">
                    <IconFailure width={36} height={36} />
                </span>
                <h2 className="pr-brutal__heading">پرداخت ناموفق</h2>
                <p className="pr-brutal__text">{message}</p>
                <button
                    type="button"
                    className="pr-brutal__cta"
                    onClick={() => void openPlans()}
                >
                    مشاهده پلن‌ها
                </button>
            </div>
        </PaymentShell>
    );
}
