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
import type { ProductFeatureCode } from '@/types/admin';

const FEATURE_ORDER: ProductFeatureCode[] = [
    'random_match',
    'discovery',
    'member_search',
    'direct_chat',
    'ai_match',
    'tag_pair_match',
    'likes',
    'profile_views',
    'anonymous_link',
    'chat_ai_suggest',
    'games',
    'support',
];

export function AdminFeaturesPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [form, setForm] = useState<Record<ProductFeatureCode, boolean> | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const { data, isLoading, refetch } = useQuery({
        queryKey: ['admin-features'],
        queryFn: adminFeatureFlagsApi.getFeatures,
    });

    useEffect(() => {
        if (data?.features) {
            setForm(data.features);
        }
    }, [data]);

    const features = form ?? data?.features;

    const updateFeature = (key: ProductFeatureCode, enabled: boolean) => {
        if (!features) return;
        setForm({ ...features, [key]: enabled });
    };

    const handleSave = async () => {
        if (!features) return;
        setSubmitting(true);
        try {
            await adminFeatureFlagsApi.updateFeatures({ features });
            toast({ title: t('admin.features.saved') });
            setForm(null);
            void queryClient.invalidateQueries({ queryKey: ['admin-features'] });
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
                title={t('admin.features.title')}
                description={t('admin.features.description')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void refetch()}>
                        {t('common.refresh')}
                    </Button>
                }
            />

            <Card>
                <CardHeader>
                    <h2 className="text-base font-semibold">{t('admin.features.cardTitle')}</h2>
                    <p className="text-sm text-muted-foreground">{t('admin.features.cardHint')}</p>
                </CardHeader>
                <CardContent className="space-y-4">
                    {isLoading || !features ? (
                        <div className="space-y-3">
                            <Skeleton className="h-12 w-full" />
                            <Skeleton className="h-12 w-full" />
                            <Skeleton className="h-12 w-full" />
                        </div>
                    ) : (
                        FEATURE_ORDER.map((key) => (
                            <div
                                key={key}
                                className="flex items-center justify-between gap-4 rounded-xl border border-border px-4 py-3"
                            >
                                <div className="min-w-0">
                                    <p className="text-sm font-medium text-foreground">
                                        {t(`admin.features.items.${key}.label`)}
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {t(`admin.features.items.${key}.hint`)}
                                    </p>
                                </div>
                                <Switch
                                    checked={features[key]}
                                    onCheckedChange={(checked) => updateFeature(key, checked)}
                                />
                            </div>
                        ))
                    )}

                    <div className="flex justify-end pt-2">
                        <Button onClick={() => void handleSave()} disabled={submitting || !features}>
                            {submitting ? t('common.saving') : t('common.save')}
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
