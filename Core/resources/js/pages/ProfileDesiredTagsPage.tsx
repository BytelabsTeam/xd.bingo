import { useEffect, useRef, useState } from 'react';
import { Heart, Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ownTagsApi } from '@/api/ownTags';
import { profileApi } from '@/api/profile';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { cn } from '@/lib/utils';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { OwnTag, OwnTagGroup, TagType } from '@/types/api';

const OWN_TAG_CATEGORIES: Exclude<TagType, 'Behavior'>[] = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
];

function chipClass(selected: boolean): string {
    return cn(
        'rounded-full border px-3 py-1.5 text-sm',
        selected ? 'border-brand bg-brand/10 text-brand' : 'border-border bg-card text-foreground',
    );
}

export function ProfileDesiredTagsPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { toast } = useToast();
    const [loading, setLoading] = useState(false);
    const seeded = useRef(false);

    const { data: catalog, isLoading: catalogLoading } = useQuery({
        queryKey: ['own-tags', 'desired'],
        queryFn: () => ownTagsApi.list(undefined, { assignment: 'desired' }),
    });

    const { data: desiredPayload, isLoading: desiredLoading } = useQuery({
        queryKey: ['profile', 'desired-tags'],
        queryFn: profileApi.getDesiredTags,
    });

    const [selectedIds, setSelectedIds] = useState<number[]>([]);

    const catalogTags = catalog?.data ?? [];
    const catalogById = new Map(catalogTags.map((tag) => [tag.id, tag]));
    const partnerGender = catalog?.partner_gender ?? desiredPayload?.partner_gender ?? null;

    // Desired Appearance is always optional multi-select (long + short hair, etc.).
    // Never inherit Self single-select group rules on this page.
    const appearanceGroups = (catalog?.groups ?? [])
        .filter((group) => {
            if (group.category !== 'Appearance') return false;
            if (!group.visible_to_gender) return true;
            return partnerGender != null && group.visible_to_gender === partnerGender;
        })
        .map((group) => {
            const optionCount = (group.tags ?? []).length;
            return {
                ...group,
                selection_mode: 'multi' as const,
                min_selections: 0,
                max_selections: Math.max(optionCount, group.max_selections || 0, 1),
                is_required: false,
            };
        });

    useEffect(() => {
        if (!catalog || seeded.current) return;
        const activeIds = new Set(catalog.data.map((tag) => tag.id));
        const fromDedicated = desiredPayload?.desired_own_tag_ids
            ?? desiredPayload?.desired_tags?.map((tag) => tag.id)
            ?? [];
        if (desiredPayload == null && fromDedicated.length === 0) {
            return;
        }
        setSelectedIds(fromDedicated.filter((id) => activeIds.has(id)));
        seeded.current = true;
    }, [desiredPayload, catalog]);

    const toggleGrouped = (tag: OwnTag, group: OwnTagGroup) => {
        const groupTagIds = new Set((group.tags ?? []).map((item) => item.id));
        const max = Math.max((group.tags ?? []).length, group.max_selections || 0, 1);
        setSelectedIds((prev) => {
            if (prev.includes(tag.id)) {
                return prev.filter((id) => id !== tag.id);
            }
            const selectedInGroup = prev.filter((id) => groupTagIds.has(id));
            if (selectedInGroup.length >= max) {
                toast({
                    title: t('profile.ownTagsGroupMax', {
                        group: group.name,
                        max,
                    }),
                    variant: 'destructive',
                });
                return prev;
            }
            return [...prev, tag.id];
        });
    };

    const toggleUngrouped = (id: number) => {
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id],
        );
    };

    const handleSave = async () => {
        setLoading(true);
        try {
            const visibleGroupIds = new Set(appearanceGroups.map((group) => group.id));
            const payloadIds = selectedIds.filter((id) => {
                const tag = catalogById.get(id);
                if (!tag) return false;
                if (tag.category !== 'Appearance') return true;
                return tag.group_id != null && visibleGroupIds.has(tag.group_id);
            });
            await profileApi.updateDesiredTags({ desired_own_tag_ids: payloadIds });
            await queryClient.invalidateQueries({ queryKey: ['profile', 'desired-tags'] });
            toast({ title: t('profile.desiredTagsSaved') });
            navigate('/profile');
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setLoading(false);
        }
    };

    const renderTagChip = (tag: OwnTag, onToggle: () => void) => {
        const selected = selectedIds.includes(tag.id);
        return (
            <button key={tag.id} type="button" onClick={onToggle} className={chipClass(selected)}>
                {tag.name}
            </button>
        );
    };

    const isLoading = catalogLoading || desiredLoading;

    return (
        <PageTransition>
            <TopBar title={t('profile.desiredTagsTitle')} />

            <PageScroll className="flex flex-col gap-5 p-6">
                <div className="flex items-start gap-3 rounded-2xl border border-border bg-card p-4">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand/10">
                        <Heart className="h-5 w-5 text-brand" />
                    </div>
                    <div className="min-w-0 space-y-1">
                        <p className="text-sm font-medium text-foreground">
                            {t('profile.desiredTags')}
                        </p>
                        <p className="text-xs text-muted-foreground leading-relaxed">
                            {t('profile.desiredTagsHint', { count: selectedIds.length })}
                        </p>
                        {partnerGender && (
                            <p className="text-xs text-muted-foreground">
                                {t('profile.desiredTagsPartnerGender', {
                                    gender: t(
                                        `onboarding.${
                                            partnerGender === 'Male'
                                                ? 'male'
                                                : partnerGender === 'Female'
                                                  ? 'female'
                                                  : 'other'
                                        }`,
                                    ),
                                })}
                            </p>
                        )}
                    </div>
                </div>

                {isLoading ? (
                    <div className="space-y-3">
                        <Skeleton className="h-6 w-32" />
                        <Skeleton className="h-24 w-full" />
                        <Skeleton className="h-24 w-full" />
                    </div>
                ) : catalogTags.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('profile.desiredTagsEmpty')}</p>
                ) : (
                    OWN_TAG_CATEGORIES.map((category) => {
                        if (category === 'Appearance') {
                            if (appearanceGroups.length === 0) return null;
                            return (
                                <div key={category} className="space-y-3">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {t(`admin.member360.tags.types.${category}`)}
                                    </p>
                                    {appearanceGroups.map((group) => {
                                        const tags = group.tags ?? [];
                                        if (tags.length === 0) return null;
                                        return (
                                            <div key={group.id} className="space-y-2">
                                                <p className="text-xs text-muted-foreground">
                                                    {group.name}
                                                    {t('profile.desiredTagsGroupHint', {
                                                        max: Math.max(
                                                            (group.tags ?? []).length,
                                                            group.max_selections,
                                                            1,
                                                        ),
                                                    })}
                                                </p>
                                                <div className="flex flex-wrap gap-2">
                                                    {tags.map((tag) =>
                                                        renderTagChip(tag, () =>
                                                            toggleGrouped(tag, group),
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            );
                        }

                        const tags = catalogTags.filter(
                            (tag) => tag.category === category && !tag.group_id,
                        );
                        if (tags.length === 0) return null;
                        return (
                            <div key={category} className="space-y-2">
                                <p className="text-xs font-medium text-muted-foreground">
                                    {t(`admin.member360.tags.types.${category}`)}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {tags.map((tag) =>
                                        renderTagChip(tag, () => toggleUngrouped(tag.id)),
                                    )}
                                </div>
                            </div>
                        );
                    })
                )}

                <div className="mt-auto flex gap-3">
                    <Button variant="outline" className="flex-1" onClick={() => navigate('/profile')}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        className="flex-1"
                        onClick={() => void handleSave()}
                        disabled={loading || isLoading}
                    >
                        {loading ? <Loader2 className="h-4 w-4 animate-spin" /> : t('common.save')}
                    </Button>
                </div>
            </PageScroll>
        </PageTransition>
    );
}
