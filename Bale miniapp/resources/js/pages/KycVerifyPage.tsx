import { useEffect, useState } from 'react';
import { apiPost } from '@/platform/api/client';
import {
    fetchBootstrap,
    jalaliPartsToGregorianDate,
} from '@/platform/api/coreMappers';
import { routes } from '@/platform/api/endpoints';
import { JalaliBirthDateInput } from '@/components/layout/JalaliBirthDateInput';
import { useNavigate } from 'react-router-dom';

function toAsciiDigits(value: string): string {
    const lib = window.JalaliBirthDateInput;
    return lib?.toAsciiDigits ? lib.toAsciiDigits(value) : value;
}

function isValidNationalCode(code: string): boolean {
    if (!/^\d{10}$/.test(code)) return false;
    if (/^(\d)\1{9}$/.test(code)) return false;
    let sum = 0;
    for (let i = 0; i < 9; i++) sum += parseInt(code[i], 10) * (10 - i);
    const rem = sum % 11;
    const ctrl = parseInt(code[9], 10);
    return rem < 2 ? ctrl === rem : ctrl === 11 - rem;
}

export function KycVerifyPage() {
    const navigate = useNavigate();
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [nationalCode, setNationalCode] = useState('');
    const [birthDate, setBirthDate] = useState('');
    const [nationalHint, setNationalHint] = useState('');
    const [birthHint, setBirthHint] = useState('مثال: ۱۳۸۶/۰۵/۱۵ — با / جدا کنید');
    const [nationalValid, setNationalValid] = useState<boolean | null>(null);
    const [birthValid, setBirthValid] = useState<boolean | null>(null);
    const [toast, setToast] = useState('');
    const [toastVisible, setToastVisible] = useState(false);

    const showToast = (msg: string) => {
        setToast(msg);
        setToastVisible(true);
        window.setTimeout(() => setToastVisible(false), 3500);
    };

    useEffect(() => {
        (async () => {
            try {
                const data = await fetchBootstrap();
                if (!data.profile_complete) {
                    navigate(routes.strangerChat, { replace: true });
                    return;
                }
                if (data.profile?.is_verified) {
                    showToast('هویت شما قبلاً تأیید شده است.');
                    window.setTimeout(() => navigate(routes.strangerChat, { replace: true }), 1200);
                    return;
                }
                const lib = window.JalaliBirthDateInput;
                if (data.profile && lib) {
                    const formatted = lib.formatFromParts(
                        data.profile.birth_year!,
                        data.profile.birth_month!,
                        data.profile.birth_day!,
                    );
                    if (formatted) {
                        setBirthDate(formatted);
                    }
                }
            } catch (err) {
                showToast(err instanceof Error ? err.message : 'خطا در بارگذاری.');
            } finally {
                setLoading(false);
            }
        })();
    }, [navigate]);

    const validateNationalCode = (silent = false) => {
        const value = toAsciiDigits(nationalCode).replace(/\D/g, '').slice(0, 10);
        if (value !== nationalCode) setNationalCode(value);
        if (!value) {
            if (!silent) {
                setNationalValid(false);
                setNationalHint('کد ملی را وارد کنید.');
            }
            return false;
        }
        if (value.length < 10) {
            setNationalValid(false);
            setNationalHint(`${value.length} از ۱۰ رقم وارد شده`);
            return false;
        }
        if (!isValidNationalCode(value)) {
            setNationalValid(false);
            setNationalHint('کد ملی معتبر نیست.');
            return false;
        }
        setNationalValid(true);
        setNationalHint('کد ملی تأیید شد.');
        return true;
    };

    const validateBirthDate = (silent = false) => {
        const lib = window.JalaliBirthDateInput;
        const parsed = lib?.parseInput(birthDate) ?? null;
        if (!parsed) {
            if (!silent) {
                setBirthValid(false);
                setBirthHint('تاریخ تولد را به صورت ۱۳۸۶/۰۵/۱۵ وارد کنید.');
            } else if (!birthDate) {
                setBirthValid(null);
                setBirthHint('مثال: ۱۳۸۶/۰۵/۱۵ — با / جدا کنید');
            }
            return false;
        }
        const allowed = lib?.isAllowed(parsed.year, parsed.month, parsed.day, 18, 99) ?? false;
        if (!allowed) {
            setBirthValid(false);
            setBirthHint('سن باید بین 18 تا 99 سال باشد.');
            return false;
        }
        setBirthValid(true);
        setBirthHint('تاریخ تولد معتبر است.');
        return true;
    };

    const progressFilled = [nationalValid, birthValid].filter((v) => v === true).length;

    const onSubmit = async () => {
        if (!validateNationalCode(false) || !validateBirthDate(false)) {
            showToast('لطفاً خطاهای فرم را برطرف کنید.');
            return;
        }
        const lib = window.JalaliBirthDateInput;
        const parsed = lib?.parseInput(birthDate);
        if (!parsed) return;

        setSubmitting(true);
        try {
            await apiPost('/verification/submit', {
                national_id: nationalCode,
                birth_date: jalaliPartsToGregorianDate(parsed.year, parsed.month, parsed.day),
            });
            showToast('احراز هویت با موفقیت انجام شد. تیک آبی فعال شد ✓');
            window.setTimeout(() => navigate(routes.strangerChat, { replace: true }), 1400);
        } catch (err) {
            showToast(err instanceof Error ? err.message : 'احراز هویت ناموفق بود.');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <>
            <header className="kyc-header">احراز هویت (تیک آبی)</header>

            <section id="kyc-loading" className="kyc-loading" aria-hidden={!loading} hidden={!loading}>
                <div className="kyc-loading-inner">
                    <div className="btn-spinner" aria-hidden="true"></div>
                    <p>در حال بارگذاری اطلاعات...</p>
                </div>
            </section>

            <main className="kyc-wrap" id="kyc-main" role="main" hidden={loading}>
                <div className="kyc-hero">
                    <div className="kyc-icon" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor" strokeWidth="1.6"
                             strokeLinecap="round" strokeLinejoin="round"
                             style={{ color: 'var(--primary-light)', position: 'relative', zIndex: 1 }}>
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                            <polyline points="9 12 11 14 15 10"/>
                        </svg>
                    </div>
                    <h1>تأیید هویت</h1>
                    <p>برای دریافت <strong>تیک آبی</strong> اطلاعات هویتی خود را وارد کنید.<br />اطلاعات شما با سامانه ثبت احوال تطبیق داده می‌شود.</p>
                </div>

                <div className="kyc-progress" role="progressbar" aria-label="پیشرفت فرم">
                    <div className={`dot${progressFilled > 0 ? ' done' : ' active'}`} data-step="0" title="کد ملی"></div>
                    <div className={`dot${progressFilled > 1 ? ' done' : progressFilled === 1 ? ' active' : ''}`} data-step="1" title="تاریخ تولد"></div>
                </div>

                <div className="kyc-card">
                    <div className={`field${nationalValid === false ? ' is-invalid' : nationalValid ? ' is-valid' : ''}`} id="field-national-code">
                        <label className="field-label" htmlFor="input-national-code">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none"
                                 stroke="currentColor" strokeWidth="1.8" strokeLinecap="round">
                                <rect x="1" y="3" width="14" height="10" rx="2"/>
                                <path d="M5 7h6M5 10h4"/>
                            </svg>
                            کد ملی
                        </label>
                        <div className="field-wrapper">
                            <input
                                type="text"
                                id="input-national-code"
                                name="national_code"
                                inputMode="numeric"
                                maxLength={10}
                                autoComplete="off"
                                placeholder="۱۰ رقم کد ملی"
                                aria-describedby="hint-national-code"
                                aria-required="true"
                                value={nationalCode}
                                onChange={(e) => setNationalCode(e.target.value)}
                                onBlur={() => validateNationalCode(false)}
                            />
                            <span className="field-status" aria-hidden="true"></span>
                        </div>
                        <span className="field-hint" id="hint-national-code" role="alert">{nationalHint}</span>
                    </div>

                    <div className="section-divider">تاریخ تولد</div>

                    <div className={`field${birthValid === false ? ' is-invalid' : birthValid ? ' is-valid' : ''}`} id="field-birth-date">
                        <label className="field-label" htmlFor="input-birth-date">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none"
                                 stroke="currentColor" strokeWidth="1.8" strokeLinecap="round">
                                <rect x="2" y="3" width="12" height="11" rx="1.5"/>
                                <path d="M2 6h12M5 1.5v3M11 1.5v3"/>
                            </svg>
                            تاریخ تولد شمسی
                        </label>
                        <div className="field-wrapper">
                            <JalaliBirthDateInput
                                id="input-birth-date"
                                name="birth_date"
                                value={birthDate}
                                onChange={setBirthDate}
                                aria-label="تاریخ تولد شمسی"
                            />
                            <span className="field-status" aria-hidden="true"></span>
                        </div>
                        <span className="field-hint" id="hint-birth-date" role="alert">{birthHint}</span>
                    </div>

                    <div className="kyc-info" role="note">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none"
                             stroke="currentColor" strokeWidth="1.6" strokeLinecap="round">
                            <circle cx="8" cy="8" r="6"/>
                            <line x1="8" y1="5" x2="8" y2="5.5"/>
                            <line x1="8" y1="7.5" x2="8" y2="11"/>
                        </svg>
                        <span>اطلاعات شما با سامانه ثبت احوال تطبیق داده می‌شود.</span>
                    </div>
                </div>

                <button
                    type="button"
                    className={`kyc-submit${submitting ? ' loading' : ''}`}
                    id="kyc-submit"
                    aria-label="تأیید و ارسال"
                    disabled={submitting}
                    onClick={onSubmit}
                >
                    <span className="btn-text">تأیید هویت و دریافت تیک آبی</span>
                    <span className="btn-spin" aria-hidden="true">
                        <span className="btn-spinner"></span>
                    </span>
                </button>
            </main>

            <div id="kyc-toast" className={`toast${toastVisible ? ' show' : ''}`} role="status" aria-live="polite">{toast}</div>
        </>
    );
}
