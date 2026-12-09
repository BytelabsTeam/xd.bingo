/**
 * Early splash face — loads independently of the React app so the XD emoji
 * appears as soon as this small chunk + JSON are ready (not after full bootstrap).
 */
import lottie, { type AnimationItem } from 'lottie-web';
import { xdLoadingLineAt } from '@/platform/xdLoadingCopy';

const MODE_SWITCH_MS = 3000;
const SCALE_MS = 220;

type FaceMode = 'thinking' | 'understand';

function lottieUrls(): { thinking: string; understand: string } {
    return {
        thinking: window.__XD_LOTTIE__?.thinking || '/lottie/xd-thinking.json',
        understand: window.__XD_LOTTIE__?.understand || '/lottie/xd-understand.json',
    };
}

async function bootSplashFace(): Promise<void> {
    const host = document.getElementById('xd-splash-face');
    const splash = document.getElementById('xd-splash');
    if (!host || !splash) {
        return;
    }

    const urls = lottieUrls();
    const [thinkingData, understandData] = await Promise.all([
        fetch(urls.thinking).then((r) => {
            if (!r.ok) throw new Error(`thinking lottie ${r.status}`);
            return r.json();
        }),
        fetch(urls.understand).then((r) => {
            if (!r.ok) throw new Error(`understand lottie ${r.status}`);
            return r.json();
        }),
    ]);

    let lineIndex = 0;
    const initialLine = xdLoadingLineAt(lineIndex);

    host.replaceChildren();
    host.insertAdjacentHTML(
        'beforeend',
        `<div class="xd-splash__face-live" role="status" aria-live="polite">
            <div class="xd-splash__ring" aria-hidden="true">
                <div class="ai-ob-xd-face is-expanded" id="xd-splash-face-swap">
                    <div class="xd-splash-lottie xd-splash-lottie--thinking is-shown" id="xd-splash-lottie-thinking"></div>
                    <div class="xd-splash-lottie xd-splash-lottie--understand" id="xd-splash-lottie-understand"></div>
                </div>
            </div>
            <p class="xd-splash__status" id="xd-splash-face-label">${initialLine}</p>
        </div>`,
    );

    const thinkingEl = document.getElementById('xd-splash-lottie-thinking');
    const understandEl = document.getElementById('xd-splash-lottie-understand');
    const swapEl = document.getElementById('xd-splash-face-swap');
    const labelEl = document.getElementById('xd-splash-face-label');
    if (!thinkingEl || !understandEl || !swapEl || !labelEl) {
        return;
    }

    const thinkingAnim: AnimationItem = lottie.loadAnimation({
        container: thinkingEl,
        renderer: 'svg',
        loop: true,
        autoplay: true,
        animationData: thinkingData,
    });
    const understandAnim: AnimationItem = lottie.loadAnimation({
        container: understandEl,
        renderer: 'svg',
        loop: true,
        autoplay: true,
        animationData: understandData,
    });
    understandAnim.pause();

    splash.classList.add('xd-splash--live');
    splash.setAttribute('aria-label', initialLine);

    let mode: FaceMode = 'thinking';
    let switching = false;

    const applyMode = (next: FaceMode) => {
        if (switching || next === mode) return;
        switching = true;
        swapEl.classList.remove('is-expanded');
        swapEl.classList.add('is-shrunk');

        window.setTimeout(() => {
            mode = next;
            lineIndex += 1;
            const line = xdLoadingLineAt(lineIndex);
            thinkingEl.classList.toggle('is-shown', mode === 'thinking');
            understandEl.classList.toggle('is-shown', mode === 'understand');
            labelEl.textContent = line;
            host.setAttribute('aria-label', line);
            splash.setAttribute('aria-label', line);

            if (mode === 'thinking') {
                understandAnim.pause();
                thinkingAnim.goToAndPlay(0, true);
            } else {
                thinkingAnim.pause();
                understandAnim.goToAndPlay(0, true);
            }

            window.setTimeout(() => {
                swapEl.classList.remove('is-shrunk');
                swapEl.classList.add('is-expanded');
                switching = false;
            }, 16);
        }, SCALE_MS);
    };

    const timer = window.setInterval(() => {
        if (document.getElementById('xd-splash') == null) {
            window.clearInterval(timer);
            thinkingAnim.destroy();
            understandAnim.destroy();
            return;
        }
        applyMode(mode === 'thinking' ? 'understand' : 'thinking');
    }, MODE_SWITCH_MS);
}

void bootSplashFace().catch(() => {
    // Keep the static ring placeholder if early face fails.
});
