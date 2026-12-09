import { useEffect, useState } from 'react';
import {
    OnboardingXdFace,
    type OnboardingHeaderMode,
} from '@/features/onboarding/components/OnboardingXdFace';
import { xdLoadingLineAt } from '@/platform/xdLoadingCopy';

const MODE_SWITCH_MS = 3000;

interface XdLoaderProps {
    className?: string;
    /** Optional fixed label. When omitted, cycles loading copy with the face. */
    label?: string;
}

export function XdLoader({ className = '', label }: XdLoaderProps) {
    const [mode, setMode] = useState<OnboardingHeaderMode>('thinking');
    const [lineIndex, setLineIndex] = useState(0);

    useEffect(() => {
        const id = window.setInterval(() => {
            setMode((current) => (current === 'thinking' ? 'understand' : 'thinking'));
            setLineIndex((i) => i + 1);
        }, MODE_SWITCH_MS);
        return () => window.clearInterval(id);
    }, []);

    const status = label ?? xdLoadingLineAt(lineIndex);

    return (
        <div className={`xd-loader${className ? ` ${className}` : ''}`} role="status" aria-label={status}>
            <div className="ai-ob-header__emoji-ring xd-loader__ring" aria-hidden="true">
                <OnboardingXdFace mode={mode} loopUnderstand />
            </div>
            <p className="xd-loader__label">{status}</p>
        </div>
    );
}
