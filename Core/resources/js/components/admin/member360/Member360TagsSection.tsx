import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import type { AdminMemberTag, TagType } from '@/types/admin';

const TAG_TYPES: TagType[] = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
];

interface Member360TagsSectionProps {
    tags: {
        self: AdminMemberTag[];
        desired: AdminMemberTag[];
        behavior?: AdminMemberTag[];
    };
    ownTags?: Array<{ id: number; name: string; category: string }>;
}

export function Member360TagsSection({ tags, ownTags = [] }: Member360TagsSectionProps) {
    const { t } = useTranslation();
    const behaviorTags = tags.behavior ?? [];

    return (
        <Card>
            <CardHeader>
                <h3 className="font-semibold">{t('admin.member360.tags.title')}</h3>
            </CardHeader>
            <CardContent className="space-y-6">
                {ownTags.length > 0 && (
                    <div>
                        <h4 className="mb-3 text-sm font-semibold">{t('admin.member360.tags.ownTags')}</h4>
                        <div className="flex flex-wrap gap-1.5">
                            {ownTags.map((tag) => (
                                <Badge key={tag.id} variant="secondary" className="gap-1 font-normal">
                                    {tag.name}
                                    <span className="text-[10px] opacity-70">({tag.category})</span>
                                </Badge>
                            ))}
                        </div>
                    </div>
                )}
                <div className="grid gap-6 lg:grid-cols-2">
                    <TagColumn
                        title={t('admin.member360.tags.self')}
                        items={tags.self}
                        t={t}
                    />
                    <TagColumn
                        title={t('admin.member360.tags.desired')}
                        items={tags.desired}
                        t={t}
                    />
                </div>
                <div>
                    <h4 className="mb-3 text-sm font-semibold">{t('admin.member360.coverage.behavior')}</h4>
                    {behaviorTags.length === 0 ? (
                        <Badge variant="outline" className="font-normal text-muted-foreground">
                            {t('admin.member360.coverage.none')}
                        </Badge>
                    ) : (
                        <div className="flex flex-wrap gap-1.5">
                            {behaviorTags.map((tag) => (
                                <Badge key={tag.id} variant="secondary" className="gap-1 font-normal">
                                    {tag.name}
                                    {tag.source && (
                                        <span className="text-[10px] opacity-70">
                                            ({t(`admin.member360.tags.source.${tag.source}`)})
                                        </span>
                                    )}
                                </Badge>
                            ))}
                        </div>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}

function TagColumn({
    title,
    items,
    t,
}: {
    title: string;
    items: AdminMemberTag[];
    t: (key: string) => string;
}) {
    const grouped = TAG_TYPES.map((type) => ({
        type,
        tags: items.filter((tag) => tag.type === type),
    }));

    return (
        <div>
            <h4 className="mb-3 text-sm font-semibold">{title}</h4>
            <div className="space-y-3">
                {grouped.map((group) => (
                    <div key={group.type}>
                        <p className="mb-1.5 text-xs font-medium text-muted-foreground">
                            {t(`admin.member360.tags.types.${group.type}`)}
                        </p>
                        {group.tags.length === 0 ? (
                            <Badge variant="outline" className="font-normal text-muted-foreground">
                                {t('admin.member360.coverage.none')}
                            </Badge>
                        ) : (
                            <div className="flex flex-wrap gap-1.5">
                                {group.tags.map((tag) => (
                                    <Badge key={tag.id} variant="secondary" className="gap-1 font-normal">
                                        {tag.name}
                                        {tag.source && (
                                            <span className="text-[10px] opacity-70">
                                                ({t(`admin.member360.tags.source.${tag.source}`)})
                                            </span>
                                        )}
                                    </Badge>
                                ))}
                            </div>
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}
