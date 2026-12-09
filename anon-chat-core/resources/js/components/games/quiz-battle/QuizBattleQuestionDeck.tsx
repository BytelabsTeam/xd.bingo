import { useEffect, useState } from 'react';
import { Eraser, Eye, Sparkles } from 'lucide-react';
import { cn } from '@/lib/utils';

type OptionEntry = { key: string; label: string };

export function QuizBattleQuestionDeck({
    sealedLabel,
    categoryTitle,
    prompt,
    options,
    pending,
    awaitingFeedback,
    highlight,
    revealedKey,
    canReveal,
    canRemoveTwo,
    revealLabel,
    removeTwoLabel,
    revealedHint,
    onOpen,
    onAnswer,
    onReveal,
    onRemoveTwo,
}: {
    sealedLabel: string;
    categoryTitle?: string;
    prompt?: string;
    options: OptionEntry[];
    pending: boolean;
    awaitingFeedback: boolean;
    highlight: { key: string; correct: boolean } | null;
    revealedKey?: string | null;
    canReveal: boolean;
    canRemoveTwo: boolean;
    revealLabel: string;
    removeTwoLabel: string;
    revealedHint?: string;
    onOpen: () => void;
    onAnswer: (key: string) => void;
    onReveal: () => void;
    onRemoveTwo: () => void;
}) {
    const [opened, setOpened] = useState(false);

    useEffect(() => {
        setOpened(false);
    }, [prompt]);

    const open = () => {
        if (opened || !prompt) return;
        setOpened(true);
        onOpen();
    };

    return (
        <div className="qb-deck">
            {categoryTitle ? <p className="qb-deck__cat">{categoryTitle}</p> : null}

            <div className={cn('qb-deck__stage', opened && 'qb-deck__stage--open')}>
                <button
                    type="button"
                    className={cn('qb-deck__seal', opened && 'qb-deck__seal--away')}
                    onClick={open}
                    disabled={opened || !prompt}
                >
                    <span className="qb-deck__seal-shine" aria-hidden />
                    <span className="qb-deck__seal-title">{sealedLabel}</span>
                    <span className="qb-deck__seal-tap">TAP</span>
                </button>

                <div className={cn('qb-deck__card', opened && 'qb-deck__card--in')}>
                    <h2 className="qb-deck__prompt">{prompt}</h2>
                    <div className="qb-deck__options">
                        {options.map((opt, idx) => {
                            const hl = highlight?.key === opt.key;
                            return (
                                <button
                                    key={opt.key}
                                    type="button"
                                    disabled={pending || awaitingFeedback || !opened}
                                    className={cn(
                                        'qb-deck__option',
                                        hl && highlight?.correct && 'qb-deck__option--good',
                                        hl && !highlight?.correct && 'qb-deck__option--bad',
                                        revealedKey === opt.key && 'qb-deck__option--hint',
                                    )}
                                    style={{ animationDelay: `${120 + idx * 70}ms` }}
                                    onClick={() => onAnswer(opt.key)}
                                >
                                    <span className="qb-deck__opt-key">{opt.key.toUpperCase()}</span>
                                    <span>{opt.label}</span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="qb-deck__powers">
                        {canReveal ? (
                            <button
                                type="button"
                                className="qb-deck__power"
                                disabled={pending || !opened}
                                onClick={onReveal}
                            >
                                <Eye className="h-4 w-4" />
                                {revealLabel}
                            </button>
                        ) : null}
                        {canRemoveTwo ? (
                            <button
                                type="button"
                                className="qb-deck__power"
                                disabled={pending || !opened}
                                onClick={onRemoveTwo}
                            >
                                <Eraser className="h-4 w-4" />
                                {removeTwoLabel}
                            </button>
                        ) : null}
                    </div>

                    {revealedHint ? (
                        <p className="qb-deck__revealed">
                            <Sparkles className="h-4 w-4" />
                            {revealedHint}
                        </p>
                    ) : null}
                </div>
            </div>
        </div>
    );
}
