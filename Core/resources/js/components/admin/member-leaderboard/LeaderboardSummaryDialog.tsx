import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { ExternalLink } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { UserDisplayName } from '@/components/ui/verified-badge';
import type { AdminMemberLeaderboardEntry, AdminMemberLeaderboardMetrics } from '@/types/admin';

interface LeaderboardSummaryDialogProps {
    entry: AdminMemberLeaderboardEntry | null;
    weights: AdminMemberLeaderboardMetrics | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

const METRIC_KEYS: (keyof AdminMemberLeaderboardMetrics)[] = [
    'messages_sent',
    'messages_received',
    'likes_given',
    'likes_received',
    'matches',
];

export function LeaderboardSummaryDialog({
    entry,
    weights,
    open,
    onOpenChange,
}: LeaderboardSummaryDialogProps) {
    const { t } = useTranslation();
    const navigate = useNavigate();

    if (!entry) {
        return null;
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-lg">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <span className="inline-flex h-7 w-7 items-center justify-center rounded-full bg-muted text-sm font-bold">
                            #{entry.rank}
                        </span>
                        {entry.member.avatar_url ? (
                            <img
                                src={entry.member.avatar_url}
                                alt=""
                                className="h-9 w-9 rounded-full object-cover"
                            />
                        ) : null}
                        <span className="flex items-center gap-1">
                            <UserDisplayName verified={entry.member.is_verified}>
                                {entry.member.display_name ?? `#${entry.member.id}`}
                            </UserDisplayName>
                        </span>
                    </DialogTitle>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="rounded-lg border border-border bg-muted/30 px-4 py-3">
                        <p className="text-xs text-muted-foreground">
                            {t('admin.memberLeaderboard.score')}
                        </p>
                        <p className="text-2xl font-bold tracking-tight">
                            {entry.score.toLocaleString()}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {t('admin.memberLeaderboard.primarySignal')}:{' '}
                            {t(`admin.memberLeaderboard.signals.${entry.primary_signal}`)}
                        </p>
                    </div>

                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        {METRIC_KEYS.map((key) => (
                            <div
                                key={key}
                                className="rounded-lg border border-border px-3 py-2"
                            >
                                <p className="text-xs text-muted-foreground">
                                    {t(`admin.memberLeaderboard.metrics.${key}`)}
                                </p>
                                <p className="text-lg font-semibold">
                                    {entry.metrics[key].toLocaleString()}
                                </p>
                            </div>
                        ))}
                    </div>

                    <div>
                        <p className="mb-2 text-sm font-medium">
                            {t('admin.memberLeaderboard.breakdown')}
                        </p>
                        <ul className="space-y-1.5 text-sm">
                            {METRIC_KEYS.map((key) => (
                                <li
                                    key={key}
                                    className="flex items-center justify-between gap-2 text-muted-foreground"
                                >
                                    <span>
                                        {t(`admin.memberLeaderboard.metrics.${key}`)}
                                        {weights ? (
                                            <span className="ms-1 text-xs">
                                                (×{weights[key]})
                                            </span>
                                        ) : null}
                                    </span>
                                    <span className="font-medium text-foreground">
                                        {entry.score_breakdown[key].toLocaleString()}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)}>
                        {t('common.close')}
                    </Button>
                    <Button
                        onClick={() => {
                            onOpenChange(false);
                            navigate(`/admin/members/${entry.member.id}`);
                        }}
                    >
                        <ExternalLink className="me-2 h-4 w-4" />
                        {t('admin.memberLeaderboard.open360')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
