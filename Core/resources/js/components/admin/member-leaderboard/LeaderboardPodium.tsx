import { Trophy } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { cn } from '@/lib/utils';
import type { AdminMemberLeaderboardEntry } from '@/types/admin';

interface LeaderboardPodiumProps {
    entries: AdminMemberLeaderboardEntry[];
    onSelect: (entry: AdminMemberLeaderboardEntry) => void;
}

const PODIUM_ORDER = [1, 0, 2] as const; // visual: silver, gold, bronze

const PODIUM_STYLES = [
    {
        ring: 'ring-amber-400/80',
        badge: 'bg-amber-500 text-white',
        height: 'min-h-[9.5rem]',
        order: 'order-2 md:order-2',
    },
    {
        ring: 'ring-slate-400/80',
        badge: 'bg-slate-400 text-white',
        height: 'min-h-[8rem]',
        order: 'order-1 md:order-1',
    },
    {
        ring: 'ring-orange-700/70',
        badge: 'bg-orange-700 text-white',
        height: 'min-h-[7rem]',
        order: 'order-3 md:order-3',
    },
] as const;

export function LeaderboardPodium({ entries, onSelect }: LeaderboardPodiumProps) {
    const { t } = useTranslation();
    const top3 = entries.slice(0, 3);

    if (top3.length === 0) {
        return null;
    }

    return (
        <div className="grid grid-cols-1 gap-3 md:grid-cols-3 md:items-end">
            {PODIUM_ORDER.map((index) => {
                const entry = top3[index];
                if (!entry) {
                    return <div key={index} className="hidden md:block" />;
                }
                const style = PODIUM_STYLES[entry.rank - 1] ?? PODIUM_STYLES[2];

                return (
                    <button
                        key={entry.member.id}
                        type="button"
                        onClick={() => onSelect(entry)}
                        className={cn(
                            'flex flex-col items-center justify-end gap-2 rounded-xl border border-border bg-card p-4 text-center shadow-sm ring-2 transition-colors hover:bg-muted/40',
                            style.ring,
                            style.height,
                            style.order,
                        )}
                    >
                        <span
                            className={cn(
                                'inline-flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold',
                                style.badge,
                            )}
                        >
                            {entry.rank === 1 ? <Trophy className="h-4 w-4" /> : entry.rank}
                        </span>
                        {entry.member.avatar_url ? (
                            <img
                                src={entry.member.avatar_url}
                                alt=""
                                className="h-14 w-14 rounded-full object-cover"
                            />
                        ) : (
                            <div className="flex h-14 w-14 items-center justify-center rounded-full bg-muted text-lg font-semibold text-muted-foreground">
                                {(entry.member.display_name ?? '?').slice(0, 1)}
                            </div>
                        )}
                        <div className="flex max-w-full items-center justify-center gap-1 px-1">
                            <UserDisplayName
                                verified={entry.member.is_verified}
                                className="font-semibold"
                            >
                                {entry.member.display_name ?? `#${entry.member.id}`}
                            </UserDisplayName>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {t('admin.memberLeaderboard.score')}:{' '}
                            <span className="font-semibold text-foreground">
                                {entry.score.toLocaleString()}
                            </span>
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {t(`admin.memberLeaderboard.signals.${entry.primary_signal}`)}
                        </p>
                    </button>
                );
            })}
        </div>
    );
}
