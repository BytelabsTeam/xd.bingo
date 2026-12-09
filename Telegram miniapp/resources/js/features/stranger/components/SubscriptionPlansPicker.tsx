import { useEffect, useMemo, useState } from 'react';
import type { SVGProps } from 'react';
import { createPortal } from 'react-dom';
import type { PlanPrice, SubscriptionPlan } from '@/platform/api/types';
import { IconChevronLeft, IconReferral } from '@/components/ui/AppIcon';
import { useStrangerStore } from '../state/strangerStore';
import { loadSubscriptionPlans, refreshPlanMe, startPurchase } from '../controllers/plansController';
import { openReferral } from '../controllers/referralController';
import {
    cheapestPurchasablePrice,
    discountLabel,
    formatToman,
    isBestValuePrice,
    isUnpriceable,
    monthlyEquivalentRial,
    planDurationLabel,
    planDurationMonths,
    planDurationShort,
} from '../data/planPricing';
import {
    PLAN_COLUMN_CODES,
    PLAN_COMPARISON_ROWS,
    comparisonCellDisplay,
    shortPlanColumnName,
    type PlanColumnCode,
} from '../data/planComparisonMatrix';

function IconShield(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M12 3l7 3v5c0 4.4-3 7.4-7 8.5C8 18.4 5 15.4 5 11V6l7-3z" />
            <path d="M9.2 12l2 2 3.6-3.8" />
        </svg>
    );
}

function IconCheck(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M5 12.5l4.5 4.5L19 7" />
        </svg>
    );
}

function IconClose(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true" {...props}>
            <path d="M6 6l12 12M18 6L6 18" />
        </svg>
    );
}

function PlanTierIcon({ code, className }: { code: string; className?: string }) {
    const key = code.toLowerCase();
    if (key === 'plus') {
        return (
            <span className={`cm-brutal__tier-icon cm-brutal__tier-icon--plus ${className ?? ''}`} aria-hidden="true">
                <svg viewBox="0 0 48 48" fill="none">
                    <path
                        className="cm-brutal__tier-icon-gem"
                        d="M24 6L38 18L24 42L10 18L24 6Z"
                        fill="currentColor"
                        fillOpacity="0.22"
                        stroke="currentColor"
                        strokeWidth="2.4"
                        strokeLinejoin="round"
                    />
                    <path d="M10 18h28M17 18l7 24 7-24M24 6l-7 12h14L24 6z" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
                </svg>
            </span>
        );
    }
    if (key === 'ultra') {
        return (
            <span className={`cm-brutal__tier-icon cm-brutal__tier-icon--ultra ${className ?? ''}`} aria-hidden="true">
                <svg viewBox="0 0 48 48" fill="none">
                    <path
                        className="cm-brutal__tier-icon-crown"
                        d="M8 34h32l-2.5-16-7.5 8-6-14-6 14-7.5-8L8 34z"
                        fill="currentColor"
                        fillOpacity="0.22"
                        stroke="currentColor"
                        strokeWidth="2.4"
                        strokeLinejoin="round"
                    />
                    <path d="M10 34h28" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" />
                    <circle cx="24" cy="12" r="2.2" fill="currentColor" />
                </svg>
            </span>
        );
    }
    return (
        <span className={`cm-brutal__tier-icon cm-brutal__tier-icon--pro ${className ?? ''}`} aria-hidden="true">
            <svg viewBox="0 0 48 48" fill="none">
                <path
                    className="cm-brutal__tier-icon-bolt"
                    d="M27 6L14 26h9l-2 16 15-22h-9L27 6z"
                    fill="currentColor"
                    fillOpacity="0.28"
                    stroke="currentColor"
                    strokeWidth="2.4"
                    strokeLinejoin="round"
                />
            </svg>
        </span>
    );
}

const PLAN_THEMES = [
    { bg: 'linear-gradient(155deg, #FFFDF5 0%, #FFF3A8 100%)', accent: '#FFE566', ink: '#111' },
    { bg: 'linear-gradient(155deg, #FFF5FB 0%, #FFD4EC 100%)', accent: '#FF9AD5', ink: '#111' },
    { bg: 'linear-gradient(155deg, #F0FFF8 0%, #C8F7E4 100%)', accent: '#6EF0B4', ink: '#111' },
] as const;

function themeForIndex(index: number) {
    return PLAN_THEMES[Math.min(index, PLAN_THEMES.length - 1)];
}

function sortPrices(prices: PlanPrice[]): PlanPrice[] {
    return [...prices]
        .filter((p) => p.is_active !== false)
        .sort((a, b) => a.sort_order - b.sort_order);
}

/** Prefer 6-month (usually the discounted mid tier) when opening the purchase sheet. */
function defaultSheetPriceId(prices: PlanPrice[]): number | null {
    const sorted = sortPrices(prices);
    const usable = sorted.filter((p) => p.is_purchasable && !isUnpriceable(p));
    if (usable.length === 0) {
        return null;
    }
    const sixMonth = usable.find((p) => p.duration === '6_months');
    if (sixMonth) {
        return sixMonth.id;
    }
    return usable[1]?.id ?? usable[0].id;
}

interface DurationOptionProps {
    price: PlanPrice;
    siblings: PlanPrice[];
    selected: boolean;
    onSelect: () => void;
    sheet?: boolean;
}

function DurationOption({ price, siblings, selected, onSelect, sheet }: DurationOptionProps) {
    const unpriceable = isUnpriceable(price);
    const disabled = unpriceable || !price.is_purchasable;
    const badge = discountLabel(price);
    const best = isBestValuePrice(price, siblings);
    const monthly = monthlyEquivalentRial(price);
    const hasStrike = !unpriceable
        && price.base_price_irr !== null
        && price.price_irr !== null
        && price.base_price_irr > price.price_irr;

    return (
        <button
            type="button"
            role="radio"
            aria-checked={selected}
            className={[
                'cm-brutal__duration',
                sheet ? 'cm-brutal__duration--sheet' : '',
                selected ? 'cm-brutal__duration--selected' : '',
                disabled ? 'cm-brutal__duration--disabled' : '',
                best ? 'cm-brutal__duration--best' : '',
            ].filter(Boolean).join(' ')}
            onClick={onSelect}
            disabled={disabled}
        >
            {best ? <span className="cm-brutal__duration-ribbon">بهترین ارزش</span> : null}
            {badge && !best ? <span className="cm-brutal__duration-badge">{badge}</span> : null}

            <span className="cm-brutal__duration-top">
                <span className="cm-brutal__duration-name">{planDurationShort(price.duration)}</span>
                <span className={`cm-brutal__duration-radio${selected ? ' cm-brutal__duration-radio--on' : ''}`} aria-hidden="true">
                    {selected ? <IconCheck width={12} height={12} /> : null}
                </span>
            </span>

            {unpriceable ? (
                <span className="cm-brutal__duration-unavailable">قیمت در دسترس نیست</span>
            ) : (
                <>
                    <span className="cm-brutal__duration-price-row">
                        {hasStrike ? (
                            <span className="cm-brutal__duration-strike">
                                {formatToman(price.base_price_irr as number)}
                            </span>
                        ) : null}
                        <span className="cm-brutal__duration-price">
                            {formatToman(price.price_irr as number)}
                            <span className="cm-brutal__duration-unit">تومان</span>
                        </span>
                    </span>
                    {monthly !== null && planDurationMonths(price.duration) > 1 ? (
                        <span className="cm-brutal__duration-monthly">
                            معادل {formatToman(monthly)} تومان / ماه
                        </span>
                    ) : null}
                    {!price.is_purchasable ? (
                        <span className="cm-brutal__duration-unavailable">فعلاً قابل خرید نیست</span>
                    ) : null}
                </>
            )}
        </button>
    );
}

interface PlanCardProps {
    plan: SubscriptionPlan;
    themeIndex: number;
    isCurrent: boolean;
    onOpen: () => void;
}

function PlanCard({ plan, themeIndex, isCurrent, onOpen }: PlanCardProps) {
    const theme = themeForIndex(themeIndex);
    const prices = useMemo(() => sortPrices(plan.prices), [plan.prices]);
    const teaser = cheapestPurchasablePrice(prices);
    const hasPurchasable = prices.some((p) => p.is_purchasable && !isUnpriceable(p));

    return (
        <article
            className={`cm-brutal__plan-card${isCurrent ? ' cm-brutal__plan-card--current' : ''}`}
            style={{ background: theme.bg, color: theme.ink }}
        >
            <PlanTierIcon code={plan.code} className="cm-brutal__plan-card-icon" />
            {isCurrent ? <span className="cm-brutal__plan-card-pill">پلن فعلی</span> : null}

            <div className="cm-brutal__plan-card-body">
                <h2 className="cm-brutal__plan-card-name">{plan.name}</h2>
                {teaser && !isUnpriceable(teaser) ? (
                    <p className="cm-brutal__plan-card-from">
                        از <strong>{formatToman(teaser.price_irr as number)}</strong> تومان
                    </p>
                ) : null}
            </div>

            <button
                type="button"
                className="cm-brutal__plan-card-cta"
                onClick={onOpen}
                disabled={!hasPurchasable}
                style={{ background: theme.accent }}
            >
                {hasPurchasable ? `دیدن قیمت‌های ${plan.name}` : 'فعلاً قابل خرید نیست'}
            </button>
        </article>
    );
}

interface ComparisonTableProps {
    columnNames: Record<PlanColumnCode, string>;
}

function ComparisonTable({ columnNames }: ComparisonTableProps) {
    return (
        <section className="cm-brutal__compare" aria-labelledby="cm-brutal-compare-title">
            <h2 id="cm-brutal-compare-title" className="cm-brutal__compare-title">
                امکانات اشتراک
            </h2>
            <table className="cm-brutal__compare-table">
                <thead>
                    <tr>
                        <th scope="col" className="cm-brutal__compare-feature-col" />
                        {PLAN_COLUMN_CODES.map((code) => (
                            <th
                                key={code}
                                scope="col"
                                className={`cm-brutal__compare-plan-col cm-brutal__compare-plan-col--${code}`}
                            >
                                {columnNames[code]}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {PLAN_COMPARISON_ROWS.map((row) => (
                        <tr key={row.id}>
                            <th scope="row" className="cm-brutal__compare-feature-col">
                                {row.feature}
                            </th>
                            {PLAN_COLUMN_CODES.map((code) => {
                                const cell = row.cells[code];
                                const text = comparisonCellDisplay(cell);
                                return (
                                    <td
                                        key={code}
                                        className={`cm-brutal__compare-cell cm-brutal__compare-cell--${cell.kind}`}
                                    >
                                        {cell.kind === 'unlimited' ? (
                                            <span className="cm-brutal__compare-check" aria-label="نامحدود">
                                                <IconCheck width={16} height={16} />
                                            </span>
                                        ) : (
                                            text
                                        )}
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </section>
    );
}

interface PurchaseSheetProps {
    plan: SubscriptionPlan;
    selectedPriceId: number | null;
    paying: boolean;
    onSelectPrice: (priceId: number) => void;
    onClose: () => void;
    onPay: () => void;
}

function PurchaseSheet({
    plan,
    selectedPriceId,
    paying,
    onSelectPrice,
    onClose,
    onPay,
}: PurchaseSheetProps) {
    const prices = useMemo(() => sortPrices(plan.prices), [plan.prices]);
    const selected = prices.find((p) => p.id === selectedPriceId) ?? null;
    const canPay = Boolean(
        selected
        && selected.is_purchasable
        && !isUnpriceable(selected)
        && !paying,
    );

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !paying) {
                onClose();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose, paying]);

    return createPortal(
        <div
            className="cm-brutal__purchase-sheet"
            onClick={() => {
                if (!paying) {
                    onClose();
                }
            }}
            role="presentation"
        >
            <div
                className="cm-brutal__purchase-sheet-panel"
                role="dialog"
                aria-modal="true"
                aria-label={`خرید پلن ${plan.name}`}
                onClick={(event) => event.stopPropagation()}
            >
                <header className="cm-brutal__purchase-sheet-head">
                    <button
                        type="button"
                        className="cm-brutal__purchase-sheet-close"
                        aria-label="بستن"
                        onClick={onClose}
                        disabled={paying}
                    >
                        <IconClose width={18} height={18} />
                    </button>
                    <div className="cm-brutal__purchase-sheet-brand">
                        <PlanTierIcon code={plan.code} className="cm-brutal__purchase-sheet-icon" />
                        <h2 className="cm-brutal__purchase-sheet-title">{plan.name}</h2>
                    </div>
                </header>

                <div className="cm-brutal__purchase-sheet-body" role="radiogroup" aria-label={`مدت‌های ${plan.name}`}>
                    {prices.length === 0 ? (
                        <p className="cm-brutal__empty">قیمتی برای این پلن موجود نیست.</p>
                    ) : (
                        prices.map((price) => (
                            <DurationOption
                                key={price.id}
                                price={price}
                                siblings={prices}
                                selected={selectedPriceId === price.id}
                                onSelect={() => onSelectPrice(price.id)}
                                sheet
                            />
                        ))
                    )}
                </div>

                <div className="cm-brutal__purchase-sheet-footer">
                    {selected && !isUnpriceable(selected) ? (
                        <div className="cm-brutal__checkout-summary">
                            <span className="cm-brutal__checkout-plan">
                                {plan.name}
                                {' · '}
                                {planDurationLabel(selected.duration)}
                            </span>
                            <span className="cm-brutal__checkout-amount">
                                {formatToman(selected.price_irr as number)}
                                <span> تومان</span>
                            </span>
                        </div>
                    ) : (
                        <div className="cm-brutal__checkout-summary cm-brutal__checkout-summary--empty">
                            <span>یک مدت را انتخاب کن</span>
                        </div>
                    )}
                    <button
                        type="button"
                        className="cm-brutal__purchase-btn"
                        onClick={onPay}
                        disabled={!canPay}
                    >
                        {paying ? 'در حال انتقال به درگاه…' : 'پرداخت و فعال‌سازی'}
                    </button>
                    <p className="cm-brutal__purchase-sheet-secure">
                        <IconShield width={14} height={14} />
                        <span>پرداخت امن از طریق درگاه بانکی</span>
                    </p>
                </div>
            </div>
        </div>,
        document.body,
    );
}

function PlansSkeleton() {
    return (
        <div
            className="cm-brutal__plans-skeleton"
            aria-busy="true"
            aria-live="polite"
            aria-label="در حال بارگذاری پلن‌ها"
        >
            <div className="cm-brutal__carousel" aria-hidden="true">
                {Array.from({ length: 3 }).map((_, i) => (
                    <div key={i} className="cm-brutal__carousel-item">
                        <div className={`cm-brutal__plan-card cm-brutal__plan-card--skeleton cm-brutal__plan-card--skeleton-${i}`}>
                            <span className="cm-brutal__skel cm-brutal__skel--icon" />
                            <span className="cm-brutal__skel cm-brutal__skel--title" />
                            <span className="cm-brutal__skel cm-brutal__skel--price" />
                            <span className="cm-brutal__skel cm-brutal__skel--cta" />
                        </div>
                    </div>
                ))}
            </div>
            <div className="cm-brutal__compare-skel" aria-hidden="true">
                <span className="cm-brutal__skel cm-brutal__skel--section" />
                {Array.from({ length: 5 }).map((_, i) => (
                    <div key={i} className="cm-brutal__compare-skel-row">
                        <span className="cm-brutal__skel cm-brutal__skel--feature" />
                        <span className="cm-brutal__skel cm-brutal__skel--cell" />
                        <span className="cm-brutal__skel cm-brutal__skel--cell" />
                        <span className="cm-brutal__skel cm-brutal__skel--cell" />
                        <span className="cm-brutal__skel cm-brutal__skel--cell" />
                    </div>
                ))}
            </div>
        </div>
    );
}

interface SubscriptionPlansPickerProps {
    onBack?: () => void;
}

export function SubscriptionPlansPicker({ onBack }: SubscriptionPlansPickerProps) {
    const plans = useStrangerStore((s) => s.subscriptionPlans);
    const loading = useStrangerStore((s) => s.subscriptionPlansLoading);
    const subscription = useStrangerStore((s) => s.subscription);
    const scheduled = useStrangerStore((s) => s.scheduled);
    const [sheetPlanId, setSheetPlanId] = useState<number | null>(null);
    const [selectedPriceId, setSelectedPriceId] = useState<number | null>(null);
    const [paying, setPaying] = useState(false);

    useEffect(() => {
        void loadSubscriptionPlans();
        void refreshPlanMe();
    }, []);

    const sortedPlans = useMemo(
        () => [...plans].filter((p) => !p.is_free_tier && p.is_active).sort((a, b) => a.sort_order - b.sort_order),
        [plans],
    );

    const sheetPlan = useMemo(
        () => (sheetPlanId === null ? null : sortedPlans.find((p) => p.id === sheetPlanId) ?? null),
        [sheetPlanId, sortedPlans],
    );

    const columnNames = useMemo(() => {
        const byCode = new Map(plans.map((p) => [p.code.toLowerCase(), p.name] as const));
        return Object.fromEntries(
            PLAN_COLUMN_CODES.map((code) => [code, shortPlanColumnName(code, byCode.get(code))]),
        ) as Record<PlanColumnCode, string>;
    }, [plans]);

    const openSheet = (plan: SubscriptionPlan) => {
        setSheetPlanId(plan.id);
        setSelectedPriceId(defaultSheetPriceId(plan.prices));
    };

    const closeSheet = () => {
        if (paying) {
            return;
        }
        setSheetPlanId(null);
    };

    const handlePay = async () => {
        if (selectedPriceId === null || paying) {
            return;
        }
        const plan = sheetPlan;
        const price = plan?.prices.find((p) => p.id === selectedPriceId);
        if (!price || !price.is_purchasable || isUnpriceable(price)) {
            return;
        }
        setPaying(true);
        const ok = await startPurchase(price.id);
        if (!ok) {
            setPaying(false);
        }
    };

    const currentPlanName = subscription?.plan?.name ?? 'رایگان';
    const isFree = Boolean(subscription?.plan?.is_free_tier) || !subscription?.ends_at;
    const endsAt = subscription?.ends_at
        ? new Date(subscription.ends_at).toLocaleDateString('fa-IR')
        : null;
    const currentCode = subscription?.plan?.code ?? null;

    return (
        <div className="cm-brutal cm-brutal--plans">
            <header className="cm-brutal__header">
                <button
                    type="button"
                    className="cm-brutal__icon-btn cm-brutal__icon-btn--back"
                    aria-label="بازگشت"
                    onClick={() => onBack?.()}
                >
                    <IconChevronLeft width={22} height={22} />
                </button>
                <h1 className="cm-brutal__title">پلن‌های اشتراک</h1>
                <span className="cm-brutal__header-spacer" aria-hidden="true" />
            </header>

            <div className="cm-brutal__scroll">
                <div className={`cm-brutal__status-bar${!isFree ? ' cm-brutal__status-bar--active' : ''}`}>
                    <div className="cm-brutal__status-bar-text">
                        <span className="cm-brutal__status-bar-label">پلن فعلی</span>
                        <div className="cm-brutal__status-bar-title-row">
                            {!isFree && currentCode ? (
                                <PlanTierIcon code={currentCode} className="cm-brutal__status-bar-icon" />
                            ) : null}
                            <p className="cm-brutal__status-bar-name">{currentPlanName}</p>
                        </div>
                        {!isFree && endsAt ? (
                            <p className="cm-brutal__status-bar-meta">اعتبار تا {endsAt}</p>
                        ) : (
                            <p className="cm-brutal__status-bar-meta">برای امکانات بیشتر یکی از پلن‌ها را انتخاب کن</p>
                        )}
                        {scheduled?.plan?.name ? (
                            <p className="cm-brutal__status-bar-next">بعد از پایان: {scheduled.plan.name}</p>
                        ) : null}
                    </div>
                </div>

                <button
                    type="button"
                    className="cm-brutal__free-plan-cta"
                    onClick={() => { void openReferral(); }}
                    id="btn-plans-free-referral"
                >
                    <span className="cm-brutal__free-plan-cta-icon" aria-hidden="true">
                        <IconReferral width={26} height={26} />
                    </span>
                    <span className="cm-brutal__free-plan-cta-body">
                        <span className="cm-brutal__free-plan-cta-eyebrow">بدون پرداخت</span>
                        <span className="cm-brutal__free-plan-cta-title">دریافت پلن رایگان</span>
                        <span className="cm-brutal__free-plan-cta-desc">
                            دوستات رو دعوت کن و پلن رو ارتقا بده
                        </span>
                    </span>
                    <span className="cm-brutal__free-plan-cta-chevron" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round">
                            <polyline points="15 18 9 12 15 6" />
                        </svg>
                    </span>
                </button>

                {loading && sortedPlans.length === 0 ? (
                    <PlansSkeleton />
                ) : sortedPlans.length === 0 ? (
                    <p className="cm-brutal__empty">در حال حاضر پلنی برای خرید موجود نیست.</p>
                ) : (
                    <>
                        <div
                            className="cm-brutal__carousel"
                            role="list"
                            aria-label="پلن‌های قابل خرید"
                        >
                            {sortedPlans.map((plan, index) => (
                                <div key={plan.id} className="cm-brutal__carousel-item" role="listitem">
                                    <PlanCard
                                        plan={plan}
                                        themeIndex={index}
                                        isCurrent={currentCode !== null && plan.code === currentCode && !isFree}
                                        onOpen={() => openSheet(plan)}
                                    />
                                </div>
                            ))}
                        </div>
                        <ComparisonTable columnNames={columnNames} />
                    </>
                )}
            </div>

            {sheetPlan ? (
                <PurchaseSheet
                    plan={sheetPlan}
                    selectedPriceId={selectedPriceId}
                    paying={paying}
                    onSelectPrice={setSelectedPriceId}
                    onClose={closeSheet}
                    onPay={() => { void handlePay(); }}
                />
            ) : null}
        </div>
    );
}
