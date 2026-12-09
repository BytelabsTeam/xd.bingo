import { useState } from 'react';
import { Wand2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { adminMembersApi } from '@/api/admin/members';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { AdminTagCoverage, TagType } from '@/types/admin';
import { cn } from '@/lib/utils';

const COLLECTABLE_TYPES: TagType[] = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
];

interface Member360TagCoverageCardProps {
    memberId: number;
    coverage: AdminTagCoverage;
    onboardingCompleted: boolean;
    hasCity: boolean;
    onRefresh: () => void;
}

export function Member360TagCoverageCard({
    memberId,
    coverage,
    onboardingCompleted,
    hasCity,
    onRefresh,
}: Member360TagCoverageCardProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const [repairing, setRepairing] = useState(false);
    const showIntegrityWarning = onboardingCompleted && !coverage.is_complete;
    const canRepair = !coverage.is_complete || !hasCity;

    const runRepair = async () => {
        setRepairing(true);
        try {
            await adminMembersApi.repairCollectableTags(memberId);
            toast({ title: t('admin.member360.coverage.repairSuccess') });
            onRefresh();
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setRepairing(false);
        }
    };

    return (
        <Card className={cn(showIntegrityWarning && 'border-amber-500/60')}>
            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 space-y-0">
                <h3 className="font-semibold">{t('admin.member360.coverage.title')}</h3>
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant={coverage.is_complete ? 'default' : 'secondary'}>
                        {coverage.is_complete
                            ? t('admin.member360.coverage.complete')
                            : t('admin.member360.coverage.incomplete')}
                    </Badge>
                    {canRepair && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="gap-2"
                            disabled={repairing}
                            onClick={() => void runRepair()}
                        >
                            <Wand2 className={cn('h-4 w-4', repairing && 'animate-pulse')} />
                            {repairing
                                ? t('admin.member360.coverage.repairing')
                                : t('admin.member360.coverage.repairMissing')}
                        </Button>
                    )}
                </div>
            </CardHeader>
            <CardContent className="space-y-4">
                {showIntegrityWarning && (
                    <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">
                        {t('admin.member360.coverage.integrityWarning')}
                    </p>
                )}

                {!hasCity && (
                    <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">
                        {t('admin.member360.coverage.missingCity')}
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <CoverageColumn
                        title={t('admin.member360.tags.self')}
                        counts={coverage.self}
                        t={t}
                    />
                    <CoverageColumn
                        title={t('admin.member360.tags.desired')}
                        counts={coverage.desired}
                        t={t}
                    />
                </div>

                <div className="flex items-center justify-between rounded-lg bg-muted/40 px-3 py-2 text-sm">
                    <span className="text-muted-foreground">{t('admin.member360.coverage.behavior')}</span>
                    <span className="font-medium">{coverage.behavior}</span>
                </div>

                {coverage.gaps.length > 0 && (
                    <div>
                        <p className="mb-2 text-xs font-medium text-muted-foreground">
                            {t('admin.member360.coverage.gaps')}
                        </p>
                        <div className="flex flex-wrap gap-1.5">
                            {coverage.gaps.map((gap) => (
                                <Badge key={gap} variant="outline" className="font-normal">
                                    {gap}
                                </Badge>
                            ))}
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function CoverageColumn({
    title,
    counts,
    t,
}: {
    title: string;
    counts: Record<string, number>;
    t: (key: string) => string;
}) {
    return (
        <div>
            <h4 className="mb-2 text-sm font-semibold">{title}</h4>
            <ul className="space-y-1.5 text-sm">
                {COLLECTABLE_TYPES.map((type) => {
                    const count = counts[type] ?? 0;
                    const met = count > 0;

                    return (
                        <li key={type} className="flex items-center justify-between gap-2">
                            <span className="text-muted-foreground">
                                {t(`admin.member360.tags.types.${type}`)}
                            </span>
                            <span
                                className={cn(
                                    'font-medium',
                                    met ? 'text-foreground' : 'text-muted-foreground',
                                )}
                            >
                                {met ? count : t('admin.member360.coverage.none')}
                            </span>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
