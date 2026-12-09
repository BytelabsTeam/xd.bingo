import { Link } from 'react-router-dom';
import { routes } from '@/platform/api/endpoints';

export function BlueTickInfoPage() {
    return (
        <>
            <header className="bti-header">
                <span className="bti-header-badge" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="17" height="17">
                        <path fill="currentColor" d="M12 1.6 14.4 4l3.4-.5.4 3.4 3 1.7-1.6 3 1.6 3-3 1.7-.4 3.4L14.4 20 12 22.4 9.6 20l-3.4.5-.4-3.4-3-1.7L4.4 12 2.8 9l3-1.7.4-3.4L9.6 4 12 1.6Zm-1.3 13.7 6-6-1.5-1.5-4.5 4.5-2-2-1.5 1.5 3.5 3.5Z"/>
                    </svg>
                </span>
                تیک آبی
            </header>

            <main className="bti-wrap" role="main">
                <section className="bti-hero">
                    <div className="bti-hero-icon" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="38" height="38"
                             fill="none" stroke="currentColor" strokeWidth="1.5"
                             strokeLinecap="round" strokeLinejoin="round">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                            <polyline points="9 12 11 14 15 10"/>
                        </svg>
                    </div>

                    <h1>
                        تیک آبی
                        <span className="bti-badge-inline" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24">
                                <path fill="currentColor" d="M12 1.6 14.4 4l3.4-.5.4 3.4 3 1.7-1.6 3 1.6 3-3 1.7-.4 3.4L14.4 20 12 22.4 9.6 20l-3.4.5-.4-3.4-3-1.7L4.4 12 2.8 9l3-1.7.4-3.4L9.6 4 12 1.6Zm-1.3 13.7 6-6-1.5-1.5-4.5 4.5-2-2-1.5 1.5 3.5 3.5Z"/>
                            </svg>
                        </span>
                    </h1>
                    <p>نشانه اعتماد و هویت واقعی در چت با غریبه</p>
                </section>

                <div className="bti-optional-notice" role="note" aria-label="نکته مهم">
                    <span className="bti-optional-icon" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="16" height="16">
                            <path fillRule="evenodd" d="M2.25 12c0-5.385 4.365-9.75 9.75-9.75s9.75 4.365 9.75 9.75-4.365 9.75-9.75 9.75S2.25 17.385 2.25 12zm13.36-1.814a.75.75 0 10-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 00-1.06 1.06l2.25 2.25a.75.75 0 001.14-.094l3.75-5.25z" clipRule="evenodd"/>
                        </svg>
                    </span>
                    <div>
                        <strong>کاملاً اختیاری</strong>
                        <p>بدون تیک آبی هم می‌توانید از تمام امکانات ما بهره ببرید و با افراد دیگر چت کنید — هیچ محدودیتی در کار نیست. تیک آبی فقط مزیت‌های اضافه به همراه دارد.</p>
                    </div>
                </div>

                <section className="bti-section">
                    <h2 className="bti-section-title">
                        <span className="bti-section-icon" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16"
                                 fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" y1="8" x2="12" y2="8"/>
                                <line x1="12" y1="12" x2="12" y2="16"/>
                            </svg>
                        </span>
                        تیک آبی چیست؟
                    </h2>

                    <div className="bti-card">
                        <p className="bti-card-text">
                            تیک آبی یک <strong>نشان احراز هویت</strong> است که نشان می‌دهد اطلاعات شما در نهسناس توسط سامانه رسمی ثبت احوال تأیید شده است. برای دریافت آن کافی است <strong>کد ملی</strong> و <strong>تاریخ تولد</strong> خود را وارد کنید — اگر اطلاعات با سامانه تطبیق داشته باشد، تیک آبی را دریافت خواهید کرد.
                        </p>

                        <div className="bti-demo" aria-label="نمونه نمایش تیک آبی در کنار نام کاربر">
                            <span className="bti-demo-name">علی رضایی</span>
                            <span className="bti-demo-badge" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18">
                                    <path fill="currentColor" d="M12 1.6 14.4 4l3.4-.5.4 3.4 3 1.7-1.6 3 1.6 3-3 1.7-.4 3.4L14.4 20 12 22.4 9.6 20l-3.4.5-.4-3.4-3-1.7L4.4 12 2.8 9l3-1.7.4-3.4L9.6 4 12 1.6Zm-1.3 13.7 6-6-1.5-1.5-4.5 4.5-2-2-1.5 1.5 3.5 3.5Z"/>
                                </svg>
                            </span>
                            <span className="bti-demo-label">هویت تأیید شده</span>
                        </div>

                        <p className="bti-card-text bti-card-text--sub">
                            وقتی با کسی که تیک آبی دارد چت می‌کنید، می‌دانید که <em>نام، سن، و جنسیت</em> او واقعی‌اند — نه اطلاعات فیک یا جعلی.
                        </p>

                        <div className="bti-privacy-note bti-privacy-note--prominent" role="note" aria-label="نکته حریم خصوصی">
                            <span aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18"
                                     fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                    <rect x="3" y="11" width="18" height="11" rx="2"/>
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                                </svg>
                            </span>
                            <p>اطلاعات هویتی شما (کد ملی و تاریخ تولد) <strong>هرگز</strong> به سایر کاربران نمایش داده نمی‌شود و تنها برای یک‌بار تأیید هویت استفاده می‌شود.</p>
                        </div>
                    </div>
                </section>

                <section className="bti-section">
                    <h2 className="bti-section-title">
                        <span className="bti-section-icon" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16"
                                 fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                            </svg>
                        </span>
                        مزایای تیک آبی
                    </h2>

                    <div className="bti-benefits">
                        <div className="bti-benefit">
                            <div className="bti-benefit-icon bti-benefit-icon--blue" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="22" height="22"
                                     fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">
                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                    <circle cx="9" cy="7" r="4"/>
                                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                                </svg>
                            </div>
                            <div className="bti-benefit-body">
                                <strong>دسترسی به کاربران واقعی</strong>
                                <p>می‌توانید جستجو کنید و فقط با افرادی که آن‌ها هم تیک آبی دارند چت کنید. اطمینان کامل از اینکه طرف مقابلتان کاربری حقیقی با اطلاعات تأیید شده است.</p>
                            </div>
                        </div>

                        <div className="bti-benefit">
                            <div className="bti-benefit-icon bti-benefit-icon--gold" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="22" height="22"
                                     fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="M12 7v1M12 16v1M9.17 9.17l.7.7M14.13 14.13l.7.7M7 12h1M16 12h1M9.17 14.83l.7-.7M14.13 9.87l.7-.7"/>
                                </svg>
                            </div>
                            <div className="bti-benefit-body">
                                <strong>
                                    روز پلن هدیه
                                    <span className="bti-benefit-num">پاداش</span>
                                </strong>
                                <p>به‌محض دریافت تیک آبی، روزهای پلن پاداش به‌طور خودکار به حسابتان اضافه می‌شود.</p>
                            </div>
                        </div>

                        <div className="bti-benefit">
                            <div className="bti-benefit-icon bti-benefit-icon--teal" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="22" height="22"
                                     fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">
                                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                                </svg>
                            </div>
                            <div className="bti-benefit-body">
                                <strong>اولویت بالا در صف چت</strong>
                                <p>کاربران تیک آبی در صف انتظار همیشه اول هستند. یعنی زودتر به افراد متصل می‌شوید، کمتر منتظر می‌مانید و تجربه بهتری دارید.</p>
                            </div>
                        </div>
                    </div>
                </section>

                <section className="bti-section">
                    <h2 className="bti-section-title">
                        <span className="bti-section-icon" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16"
                                 fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                            </svg>
                        </span>
                        چرا تیک آبی ایجاد شد؟
                    </h2>

                    <div className="bti-card bti-card--story">
                        <p className="bti-card-text">
                            در اکثر اپلیکیشن‌های دوست‌یابی، یک مشکل اساسی وجود دارد: <strong>هیچ تضمینی برای واقعی بودن اطلاعات کاربران نیست.</strong> هر کسی می‌تواند با جنسیت، سن، یا نام اشتباه ثبت‌نام کند — و طرف مقابل هرگز نمی‌داند با چه کسی روبرو است.
                        </p>
                        <div className="bti-story-divider" aria-hidden="true"></div>
                        <p className="bti-card-text">
                            ما تیک آبی را ساختیم تا این اعتماد را برقرار کنیم. با تیک آبی، اطلاعات هر کاربر توسط <strong>سامانه رسمی ثبت احوال</strong> تأیید می‌شود. وقتی با کسی که تیک آبی دارد صحبت می‌کنید، می‌دانید که آن شخص دقیقاً همان کسی است که ادعا می‌کند — واقعی، صادق، و قابل اعتماد.
                        </p>
                        <p className="bti-card-text">
                            نتیجه؟ <strong>ارتباطی امن‌تر، صادقانه‌تر، و با خیال آسوده‌تر.</strong>
                        </p>
                    </div>
                </section>

                <div className="bti-cta">
                    <Link to={routes.kycVerify} className="bti-cta-btn" role="button">
                        <span aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20">
                                <path fill="currentColor" d="M12 1.6 14.4 4l3.4-.5.4 3.4 3 1.7-1.6 3 1.6 3-3 1.7-.4 3.4L14.4 20 12 22.4 9.6 20l-3.4.5-.4-3.4-3-1.7L4.4 12 2.8 9l3-1.7.4-3.4L9.6 4 12 1.6Zm-1.3 13.7 6-6-1.5-1.5-4.5 4.5-2-2-1.5 1.5 3.5 3.5Z"/>
                            </svg>
                        </span>
                        دریافت تیک آبی
                    </Link>
                </div>
            </main>
        </>
    );
}
