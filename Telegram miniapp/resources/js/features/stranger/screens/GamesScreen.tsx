import type { CSSProperties, ReactNode } from 'react';
import { IconGamepad } from '@/components/ui/AppIcon';

// ── Game glyphs (inline so the screen is fully self-contained) ────────────────

function GlyphTruthOrDare() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.8.4-1.5 1-1.5 2v.2" />
            <circle cx="11.5" cy="17" r="0.6" fill="currentColor" stroke="none" />
            <path d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z" opacity="0.35" />
        </svg>
    );
}

function GlyphHotSeat() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M7 4v7h10V4" />
            <path d="M6 11h12l-1 5H7l-1-5z" />
            <path d="M8 16v4M16 16v4" />
            <path d="M12 2.5c-1 .9-1 1.9 0 2.8M14.5 2.5c-1 .9-1 1.9 0 2.8" opacity="0.7" />
        </svg>
    );
}

function GlyphMore() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M12 4v16M4 12h16" />
            <path d="M18.5 5.5l.01 0M5.5 18.5l.01 0M19 18l.01 0M5 6l.01 0" opacity="0.6" />
        </svg>
    );
}

interface GameEntry {
    title: string;
    description: string;
    glyph: ReactNode;
    featured?: boolean;
}

const GAMES: GameEntry[] = [
    {
        title: 'جرات یا حقیقت',
        description: 'با غریبه‌ها یا هم‌صحبت‌هات بازی کن؛ جرات رو قبول کن یا حقیقت رو بگو. با حالت داور یا نفر‌به‌نفر.',
        glyph: <GlyphTruthOrDare />,
        featured: true,
    },
    {
        title: 'صندلی داغ',
        description: 'روی صندلی داغ بشین و به رگبار سوال‌ها جواب بده.',
        glyph: <GlyphHotSeat />,
    },
    {
        title: 'و بازی‌های بیشتر…',
        description: 'این تازه شروع ماجراست؛ بازی‌های تازه در راه‌اند.',
        glyph: <GlyphMore />,
    },
];

// A tiny helper so each revealed element gets its own staggered delay.
function revealStyle(index: number): CSSProperties {
    return { ['--reveal-i' as string]: index } as CSSProperties;
}

export function GamesScreen() {
    return (
        <section id="screen-games" className="screen active games-screen">
            <div className="games-hero games-reveal" style={revealStyle(0)}>
                <div className="games-hero__glow" aria-hidden="true" />
                <div className="games-hero__orbit" aria-hidden="true">
                    <span className="games-hero__spark games-hero__spark--1" />
                    <span className="games-hero__spark games-hero__spark--2" />
                    <span className="games-hero__spark games-hero__spark--3" />
                </div>
                <div className="games-hero__badge-wrap">
                    <IconGamepad filled className="games-hero__icon" />
                </div>
                <span className="games-soon-pill">به‌زودی</span>
                <h1 className="games-hero__title">بخش بازی‌ها در راه است</h1>
                <p className="games-hero__subtitle">
                    به‌زودی می‌تونی همین‌جا با دیگران بازی کنی و یخِ گفتگو رو بشکنی.
                    داریم هیجان‌انگیزترین بازی‌ها رو برات آماده می‌کنیم.
                </p>
            </div>

            <div className="games-list">
                {GAMES.map((game, i) => (
                    <article
                        key={game.title}
                        className={`games-card games-reveal${game.featured ? ' games-card--featured' : ''}`}
                        style={revealStyle(i + 1)}
                    >
                        {game.featured ? <span className="games-card__shine" aria-hidden="true" /> : null}
                        <div className="games-card__icon" aria-hidden="true">
                            {game.glyph}
                        </div>
                        <div className="games-card__body">
                            <div className="games-card__head">
                                <h2 className="games-card__title">{game.title}</h2>
                                <span className="games-card__tag">به‌زودی</span>
                            </div>
                            <p className="games-card__desc">{game.description}</p>
                        </div>
                    </article>
                ))}
            </div>

            <p className="games-footnote">✨ منتظر بمون، ارزشش رو داره.</p>
        </section>
    );
}
