import { OnboardingXdFace, type OnboardingHeaderMode } from './OnboardingXdFace';

export type { OnboardingHeaderMode };

interface OnboardingHeaderProps {
    mode?: OnboardingHeaderMode;
    /** Override the default status line under the emoji. */
    statusLine?: string;
}

export function OnboardingHeader({ mode = 'understand', statusLine }: OnboardingHeaderProps) {
    const isThinking = mode === 'thinking';
    const line = statusLine
        ?? (isThinking ? 'XD در حال فکر...' : 'XD متوجه شد...');

    return (
        <header className="ai-ob-header ai-ob-header--brutal">
            <div className="ai-ob-header__brutal-center">
                <div className="ai-ob-header__emoji-ring" aria-hidden="true">
                    <OnboardingXdFace mode={mode} />
                </div>
                <p className="ai-ob-header__brutal-status">{line}</p>
            </div>
        </header>
    );
}
