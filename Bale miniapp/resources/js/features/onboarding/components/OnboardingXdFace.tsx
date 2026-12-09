import { useEffect, useRef, useState } from 'react';
import { Lottie, type LottieHandle } from 'lottie-react';

export type OnboardingHeaderMode = 'thinking' | 'understand';

interface OnboardingXdFaceProps {
    mode: OnboardingHeaderMode;
    /** Keep the “understand” face looping (e.g. loading screens). */
    loopUnderstand?: boolean;
}

/** Public URLs — preloaded on splash so React hits cache instead of embedding 230KB JSON. */
function xdLottieSrc(kind: 'thinking' | 'understand'): string {
    const fromWindow = window.__XD_LOTTIE__?.[kind];
    if (fromWindow) {
        return fromWindow;
    }
    return kind === 'thinking' ? '/lottie/xd-thinking.json' : '/lottie/xd-understand.json';
}

/** Shrink → swap → grow. Transform scale only — no fade, no blur. */
const SCALE_MS = 220;

function FaceLottie({
    shown,
    src,
    loop,
    freezeOnComplete,
}: {
    shown: boolean;
    src: string;
    loop: boolean;
    freezeOnComplete?: boolean;
}) {
    const lottieRef = useRef<LottieHandle>(null);
    const wasShownRef = useRef(false);

    useEffect(() => {
        const anim = lottieRef.current;
        if (!anim) {
            return;
        }

        if (shown && !wasShownRef.current) {
            wasShownRef.current = true;
            anim.seek(0);
            anim.play();
            return;
        }

        if (!shown && wasShownRef.current) {
            wasShownRef.current = false;
            anim.pause();
        }
    }, [shown]);

    return (
        <Lottie
            lottieRef={lottieRef}
            src={src}
            loop={loop}
            autoplay={false}
            className={`ai-ob-xd-face__lottie${shown ? ' is-shown' : ''}`}
            aria-hidden={!shown}
            subscriptions={{
                ...(freezeOnComplete
                    ? {
                        complete: () => {
                            const anim = lottieRef.current;
                            if (!anim) {
                                return;
                            }
                            const last = Math.max(0, (anim.animationItem?.totalFrames ?? 1) - 1);
                            anim.seek(last);
                            anim.pause();
                        },
                    }
                    : {}),
                ...(loop
                    ? {
                        complete: () => {
                            const anim = lottieRef.current;
                            if (!anim) {
                                return;
                            }
                            anim.seek(0);
                            anim.play();
                        },
                    }
                    : {}),
            }}
        />
    );
}

export function OnboardingXdFace({ mode, loopUnderstand = false }: OnboardingXdFaceProps) {
    const targetThinking = mode === 'thinking';
    const [visibleThinking, setVisibleThinking] = useState(targetThinking);
    const [expanded, setExpanded] = useState(true);
    const timersRef = useRef<number[]>([]);
    const visibleRef = useRef(visibleThinking);
    visibleRef.current = visibleThinking;

    useEffect(() => {
        timersRef.current.forEach((id) => window.clearTimeout(id));
        timersRef.current = [];

        if (targetThinking === visibleRef.current) {
            setExpanded(true);
            return undefined;
        }

        setExpanded(false);
        const t1 = window.setTimeout(() => {
            setVisibleThinking(targetThinking);
            const t2 = window.setTimeout(() => {
                setExpanded(true);
            }, 16);
            timersRef.current.push(t2);
        }, SCALE_MS);
        timersRef.current.push(t1);

        return () => {
            timersRef.current.forEach((id) => window.clearTimeout(id));
            timersRef.current = [];
        };
    }, [targetThinking]);

    return (
        <div
            className={`ai-ob-xd-face${expanded ? ' is-expanded' : ' is-shrunk'}`}
            aria-hidden="true"
            style={{ ['--ai-ob-xd-scale' as string]: `${SCALE_MS}ms` }}
        >
            <FaceLottie shown={visibleThinking} src={xdLottieSrc('thinking')} loop />
            <FaceLottie
                shown={!visibleThinking}
                src={xdLottieSrc('understand')}
                loop={loopUnderstand}
                freezeOnComplete={!loopUnderstand}
            />
        </div>
    );
}
