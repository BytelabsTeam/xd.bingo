import { cn } from '@/lib/utils';

export function QuizBattleAvatar({
    name,
    avatarUrl,
    score,
    side,
    pulse,
}: {
    name: string;
    avatarUrl?: string | null;
    score: number | null | undefined;
    side: 'me' | 'opponent';
    pulse?: boolean;
}) {
    const initial = name.trim().charAt(0) || '?';

    return (
        <div className={cn('qb-fighter', side === 'me' ? 'qb-fighter--me' : 'qb-fighter--opp')}>
            <div className={cn('qb-fighter__ring', pulse && 'qb-fighter__ring--pulse')}>
                {avatarUrl ? (
                    <img src={avatarUrl} alt="" className="qb-fighter__photo" />
                ) : (
                    <span className="qb-fighter__fallback">{initial}</span>
                )}
            </div>
            <p className="qb-fighter__name" title={name}>
                {name}
            </p>
            <p className="qb-fighter__score">{score == null ? '—' : score}</p>
        </div>
    );
}
