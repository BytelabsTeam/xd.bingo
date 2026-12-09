import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { adminFeatureFlagsApi } from '@/api/admin/featureFlags';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { ProductGameCode } from '@/types/admin';

const GAME_ORDER: ProductGameCode[] = ['truth_or_dare', 'truth_or_dare_ai_ask', 'quiz_battle'];

export function AdminGamesFlagsPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [form, setForm] = useState<Record<ProductGameCode, boolean> | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const { data, isLoading, refetch } = useQuery({
        queryKey: ['admin-games-flags'],
        queryFn: adminFeatureFlagsApi.getGames,
    });

    useEffect(() => {
        if (data?.games) {
            setForm(data.games);
        }
    }, [data]);

    const games = form ?? data?.games;

    const updateGame = (key: ProductGameCode, enabled: boolean) => {
        if (!games) return;
        setForm({ ...games, [key]: enabled });
    };

    const handleSave = async () => {
        if (!games) return;
        setSubmitting(true);
        try {
            await adminFeatureFlagsApi.updateGames({ games });
            toast({ title: t('admin.gamesFlags.saved') });
            setForm(null);
            void queryClient.invalidateQueries({ queryKey: ['admin-games-flags'] });
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.gamesFlags.title')}
                description={t('admin.gamesFlags.description')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void refetch()}>
                        {t('common.refresh')}
                    </Button>
                }
            />

            <Card>
                <CardHeader>
                    <h2 className="text-base font-semibold">{t('admin.gamesFlags.cardTitle')}</h2>
                    <p className="text-sm text-muted-foreground">{t('admin.gamesFlags.cardHint')}</p>
                </CardHeader>
                <CardContent className="space-y-4">
                    {isLoading || !games ? (
                        <div className="space-y-3">
                            <Skeleton className="h-12 w-full" />
                            <Skeleton className="h-12 w-full" />
                        </div>
                    ) : (
                        GAME_ORDER.map((key) => (
                            <div
                                key={key}
                                className="flex items-center justify-between gap-4 rounded-xl border border-border px-4 py-3"
                            >
                                <div className="min-w-0">
                                    <p className="text-sm font-medium text-foreground">
                                        {t(`admin.gamesFlags.items.${key}.label`)}
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {t(`admin.gamesFlags.items.${key}.hint`)}
                                    </p>
                                </div>
                                <Switch
                                    checked={games[key]}
                                    onCheckedChange={(checked) => updateGame(key, checked)}
                                />
                            </div>
                        ))
                    )}

                    <div className="flex justify-end pt-2">
                        <Button onClick={() => void handleSave()} disabled={submitting || !games}>
                            {submitting ? t('common.saving') : t('common.save')}
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
