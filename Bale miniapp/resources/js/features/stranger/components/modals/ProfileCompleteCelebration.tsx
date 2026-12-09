import { useEffect, useRef } from 'react';
import {
    PROFILE_COMPLETE_CELEBRATION_MS,
    dismissProfileCompleteCelebration,
} from '@/features/stranger/controllers/profileCompletionCelebrationController';
import { useStrangerStore } from '../../state/strangerStore';

type Particle = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    w: number;
    h: number;
    rot: number;
    vr: number;
    color: string;
    shape: 'rect' | 'circle' | 'ribbon';
    opacity: number;
    gravity: number;
    drag: number;
};

const COLORS = [
    '#FF6B6B',
    '#FFD93D',
    '#6BCB77',
    '#4D96FF',
    '#FF8FAB',
    '#C77DFF',
    '#FF9F1C',
    '#2EC4B6',
    '#E1F8A6',
    '#FFB7EB',
];

function spawnBurst(width: number, height: number, count: number): Particle[] {
    const cx = width / 2;
    const cy = height * 0.42;
    const particles: Particle[] = [];

    for (let i = 0; i < count; i += 1) {
        const angle = (Math.PI * 2 * i) / count + (Math.random() - 0.5) * 0.45;
        const speed = 7 + Math.random() * 11;
        const shapeRoll = Math.random();
        particles.push({
            x: cx + (Math.random() - 0.5) * 24,
            y: cy + (Math.random() - 0.5) * 18,
            vx: Math.cos(angle) * speed,
            vy: Math.sin(angle) * speed - (4 + Math.random() * 6),
            w: 6 + Math.random() * 8,
            h: 8 + Math.random() * 12,
            rot: Math.random() * Math.PI * 2,
            vr: (Math.random() - 0.5) * 0.35,
            color: COLORS[i % COLORS.length],
            shape: shapeRoll < 0.55 ? 'rect' : shapeRoll < 0.8 ? 'ribbon' : 'circle',
            opacity: 1,
            gravity: 0.16 + Math.random() * 0.08,
            drag: 0.988 + Math.random() * 0.008,
        });
    }

    return particles;
}

function drawParticle(ctx: CanvasRenderingContext2D, p: Particle): void {
    ctx.save();
    ctx.translate(p.x, p.y);
    ctx.rotate(p.rot);
    ctx.globalAlpha = Math.max(0, p.opacity);
    ctx.fillStyle = p.color;

    if (p.shape === 'circle') {
        ctx.beginPath();
        ctx.arc(0, 0, p.w * 0.45, 0, Math.PI * 2);
        ctx.fill();
    } else if (p.shape === 'ribbon') {
        ctx.fillRect(-p.w * 0.25, -p.h * 0.7, p.w * 0.5, p.h * 1.4);
    } else {
        ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
    }

    ctx.restore();
}

export function ProfileCompleteCelebration() {
    const open = useStrangerStore((s) => s.profileCompleteCelebrationOpen);
    const canvasRef = useRef<HTMLCanvasElement | null>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        const timer = window.setTimeout(() => {
            dismissProfileCompleteCelebration();
        }, PROFILE_COMPLETE_CELEBRATION_MS);

        return () => window.clearTimeout(timer);
    }, [open]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const canvas = canvasRef.current;
        if (!canvas) {
            return;
        }

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            return;
        }

        let raf = 0;
        let particles: Particle[] = [];
        let startedAt = 0;
        let lastTs = 0;

        const resize = () => {
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const w = window.innerWidth;
            const h = window.innerHeight;
            canvas.width = Math.floor(w * dpr);
            canvas.height = Math.floor(h * dpr);
            canvas.style.width = `${w}px`;
            canvas.style.height = `${h}px`;
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        };

        const tick = (ts: number) => {
            if (!startedAt) {
                startedAt = ts;
                lastTs = ts;
                particles = [
                    ...spawnBurst(window.innerWidth, window.innerHeight, 90),
                    ...spawnBurst(window.innerWidth, window.innerHeight, 55),
                ];
            }

            const dt = Math.min(32, ts - lastTs) / 16.67;
            lastTs = ts;
            const elapsed = ts - startedAt;
            const fadeStart = PROFILE_COMPLETE_CELEBRATION_MS - 900;

            ctx.clearRect(0, 0, window.innerWidth, window.innerHeight);

            for (const p of particles) {
                p.vx *= p.drag;
                p.vy = p.vy * p.drag + p.gravity * dt;
                p.x += p.vx * dt;
                p.y += p.vy * dt;
                p.rot += p.vr * dt;

                if (elapsed > fadeStart) {
                    p.opacity = Math.max(0, 1 - (elapsed - fadeStart) / 900);
                }

                drawParticle(ctx, p);
            }

            if (elapsed < PROFILE_COMPLETE_CELEBRATION_MS) {
                raf = window.requestAnimationFrame(tick);
            }
        };

        resize();
        raf = window.requestAnimationFrame(tick);
        window.addEventListener('resize', resize);

        return () => {
            window.cancelAnimationFrame(raf);
            window.removeEventListener('resize', resize);
            ctx.clearRect(0, 0, window.innerWidth, window.innerHeight);
        };
    }, [open]);

    if (!open) {
        return null;
    }

    return (
        <div
            className="pc-celebrate"
            role="status"
            aria-live="polite"
            aria-labelledby="pc-celebrate-title"
            dir="rtl"
        >
            <canvas ref={canvasRef} className="pc-celebrate__canvas" aria-hidden="true" />
            <div className="pc-celebrate__card">
                <h2 id="pc-celebrate-title" className="pc-celebrate__title">
                    پروفایلت کامل شد!
                </h2>
                <p className="pc-celebrate__desc">
                    از این به بعد تو دیسکاوری اولویت بیشتری داری.
                </p>
            </div>
        </div>
    );
}
