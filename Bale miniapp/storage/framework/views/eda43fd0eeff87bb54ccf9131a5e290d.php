<div id="xd-splash" class="xd-splash" role="status" aria-live="polite" aria-label="XD داره اطلاعات رو می‌گیره…">
    <div class="xd-splash__panel">
        <p class="xd-splash__brand" aria-hidden="true">XD</p>

        <div id="xd-splash-face" class="xd-splash__face">
            <div class="xd-splash__ring xd-splash__ring-placeholder" aria-hidden="true"></div>
            <p class="xd-splash__status" id="xd-splash-status">XD داره اطلاعات رو می‌گیره…</p>
        </div>

        <div class="xd-splash__progress" aria-hidden="true">
            <div class="xd-splash__track" dir="ltr">
                <div id="xd-splash-bar" class="xd-splash__bar" style="width: 8%"></div>
            </div>
        </div>
    </div>
</div>
<style>
    @font-face {
        font-family: 'Vazirmatn';
        font-style: normal;
        font-display: swap;
        font-weight: 400;
        src: url('<?php echo e(asset('fonts/vazirmatn-arabic-400-normal.woff')); ?>') format('woff');
        unicode-range: U+0600-06FF, U+0750-077F, U+0870-088E, U+0890-0891, U+0897-08E1, U+08E3-08FF, U+200C-200E, U+2010-2011, U+204F, U+2E41, U+FB50-FDFF, U+FE70-FE74, U+FE76-FEFC;
    }
    @font-face {
        font-family: 'Vazirmatn';
        font-style: normal;
        font-display: swap;
        font-weight: 700;
        src: url('<?php echo e(asset('fonts/vazirmatn-arabic-700-normal.woff')); ?>') format('woff');
        unicode-range: U+0600-06FF, U+0750-077F, U+0870-088E, U+0890-0891, U+0897-08E1, U+08E3-08FF, U+200C-200E, U+2010-2011, U+204F, U+2E41, U+FB50-FDFF, U+FE70-FE74, U+FE76-FEFC;
    }
    @font-face {
        font-family: 'Vazirmatn';
        font-style: normal;
        font-display: swap;
        font-weight: 400;
        src: url('<?php echo e(asset('fonts/vazirmatn-latin-400-normal.woff')); ?>') format('woff');
        unicode-range: U+0000-00FF, U+2000-206F, U+2074, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
    }
    @font-face {
        font-family: 'Vazirmatn';
        font-style: normal;
        font-display: swap;
        font-weight: 700;
        src: url('<?php echo e(asset('fonts/vazirmatn-latin-700-normal.woff')); ?>') format('woff');
        unicode-range: U+0000-00FF, U+2000-206F, U+2074, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
    }

    .xd-splash {
        --xd-ink: #111111;
        --xd-lime: #E1F8A6;
        --xd-panel: #ffffff;
        --xd-face: #F0F0FF;
        --xd-chip: #FFF4BD;
        position: fixed;
        inset: 0;
        z-index: 10000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px;
        box-sizing: border-box;
        background:
            repeating-linear-gradient(
                -12deg,
                transparent,
                transparent 18px,
                rgba(17, 17, 17, 0.035) 18px,
                rgba(17, 17, 17, 0.035) 19px
            ),
            var(--xd-lime);
        color: var(--xd-ink);
        font-family: Vazirmatn, Tahoma, sans-serif;
        transition: opacity 0.28s ease;
    }

    .xd-splash--hide {
        opacity: 0;
        pointer-events: none;
    }

    .xd-splash__panel {
        width: min(100%, 340px);
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 22px;
        padding: 28px 22px 24px;
        background: var(--xd-panel);
        border: 3px solid var(--xd-ink);
        border-radius: 28px;
        box-shadow: 7px 7px 0 var(--xd-ink);
        box-sizing: border-box;
    }

    .xd-splash__brand {
        margin: 0;
        font-size: clamp(2.4rem, 10vw, 3.1rem);
        font-weight: 700;
        line-height: 0.9;
        letter-spacing: -0.06em;
        color: var(--xd-ink);
        text-align: center;
        user-select: none;
    }

    .xd-splash__face {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 14px;
        width: 100%;
        min-height: 168px;
    }

    .xd-splash__face-live {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 14px;
        width: 100%;
    }

    .xd-splash__ring,
    .xd-splash .ai-ob-header__emoji-ring,
    .xd-splash .xd-loader__ring {
        width: 128px;
        height: 128px;
        border-radius: 50%;
        border: 3px solid var(--xd-ink);
        background: var(--xd-face);
        box-shadow: 4px 4px 0 var(--xd-ink);
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        box-sizing: border-box;
        flex-shrink: 0;
    }

    .xd-splash .ai-ob-xd-face {
        --ai-ob-xd-scale: 220ms;
        width: 108px;
        height: 108px;
        display: grid;
        place-items: center;
        transform: scale(1);
        transition: transform var(--ai-ob-xd-scale) cubic-bezier(0.4, 0, 0.2, 1);
        will-change: transform;
    }
    .xd-splash .ai-ob-xd-face.is-shrunk { transform: scale(0); }
    .xd-splash .ai-ob-xd-face.is-expanded { transform: scale(1); }

    .xd-splash .ai-ob-xd-face__lottie,
    .xd-splash .xd-splash-lottie {
        grid-area: 1 / 1;
        width: 100%;
        height: 100%;
        display: none;
    }
    .xd-splash .ai-ob-xd-face__lottie.is-shown,
    .xd-splash .xd-splash-lottie.is-shown { display: block; }
    .xd-splash .ai-ob-xd-face__lottie svg,
    .xd-splash .xd-splash-lottie svg {
        display: block;
        width: 100% !important;
        height: 100% !important;
    }

    .xd-splash .xd-loader {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 14px;
        width: 100%;
        padding: 0;
    }

    .xd-splash__status,
    .xd-splash .xd-loader__label {
        margin: 0;
        max-width: 100%;
        padding: 8px 14px;
        border: 2.5px solid var(--xd-ink);
        border-radius: 999px;
        background: var(--xd-chip);
        box-shadow: 3px 3px 0 var(--xd-ink);
        font-family: Vazirmatn, Tahoma, sans-serif;
        font-size: 0.95rem;
        font-weight: 700;
        line-height: 1.2;
        color: var(--xd-ink);
        text-align: center;
        direction: rtl;
        letter-spacing: -0.02em;
        box-sizing: border-box;
    }

    .xd-splash__progress {
        width: 100%;
        display: flex;
        flex-direction: column;
        gap: 0;
    }

    .xd-splash__track {
        width: 100%;
        height: 18px;
        border-radius: 12px;
        border: 2.5px solid var(--xd-ink);
        background: #E8E8E8;
        overflow: hidden;
        direction: ltr;
        box-sizing: border-box;
        box-shadow: 3px 3px 0 var(--xd-ink);
    }

    .xd-splash__bar {
        height: 100%;
        border-radius: 0;
        background: #ffffff;
        border-inline-end: 2.5px solid var(--xd-ink);
        box-sizing: border-box;
        transform-origin: left center;
        min-width: 0;
    }

    .xd-splash__bar[style*="width: 100%"],
    .xd-splash__bar[style*="width:100%"] {
        border-inline-end: none;
    }
</style>
<?php /**PATH /home/mohamadreza/project/anonBalePlatform/resources/views/partials/xd-splash.blade.php ENDPATH**/ ?>