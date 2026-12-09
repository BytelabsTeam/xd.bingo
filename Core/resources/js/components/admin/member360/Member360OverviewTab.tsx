import { useTranslation } from 'react-i18next';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useLocale } from '@/hooks/useLocale';
import { formatCoins, formatDateTime } from '@/lib/utils';
import type { AdminMemberDetail, AdminMemberOverview } from '@/types/admin';
import { Activity, MessageSquare, MessagesSquare, Sparkles } from 'lucide-react';
import { Member360Funnel } from './Member360Funnel';
import { Member360OnboardingPanel } from './Member360OnboardingPanel';
import { Member360PhotosGallery } from './Member360PhotosGallery';
import { Member360ProfileHeader } from './Member360ProfileHeader';
import { Member360TagCoverageCard } from './Member360TagCoverageCard';
import { Member360TagsSection } from './Member360TagsSection';

interface Member360OverviewTabProps {
    detail: AdminMemberDetail;
    overview: AdminMemberOverview;
    onRefresh: () => void;
}

export function Member360OverviewTab({ detail, overview, onRefresh }: Member360OverviewTabProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { member } = overview;
    const { engagement } = overview;

    return (
        <div className="space-y-6">
            <Member360ProfileHeader member={member} />

            {member.photos && member.photos.length > 0 && (
                <Member360PhotosGallery photos={member.photos} />
            )}

            {member.tag_coverage && (
                <Member360TagCoverageCard
                    memberId={member.id}
                    coverage={member.tag_coverage}
                    onboardingCompleted={member.onboarding_completed}
                    hasCity={member.city != null}
                    onRefresh={onRefresh}
                />
            )}

            {member.tags && (
                <Member360TagsSection tags={member.tags} ownTags={member.own_tags} />
            )}

            <Member360OnboardingPanel
                memberId={member.id}
                onboarding={overview.onboarding}
                onRefresh={onRefresh}
            />

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <AdminStatCard
                    title={t('admin.member360.stats.plan')}
                    value={overview.subscription?.plan?.name ?? 'Free'}
                    subtitle={overview.subscription?.status ?? undefined}
                    icon={Sparkles}
                    iconClassName="text-amber-600 bg-amber-500/15"
                />
                <AdminStatCard
                    title={t('admin.member360.stats.sessions')}
                    value={formatCoins(engagement.total_sessions, locale)}
                    subtitle={t('admin.member360.stats.activeCount', { count: engagement.active_sessions })}
                    icon={Activity}
                    iconClassName="text-violet-600 bg-violet-50"
                />
                <AdminStatCard
                    title={t('admin.member360.stats.messagesSent')}
                    value={formatCoins(engagement.messages_sent, locale)}
                    icon={MessageSquare}
                    iconClassName="text-blue-600 bg-blue-50"
                />
                <AdminStatCard
                    title={t('admin.member360.stats.lastActive')}
                    value={
                        member.last_active_at
                            ? formatDateTime(member.last_active_at, locale)
                            : t('admin.member360.never')
                    }
                    icon={MessagesSquare}
                    iconClassName="text-emerald-600 bg-emerald-500/15"
                />
            </div>

            <div className="grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <h3 className="font-semibold">{t('admin.member360.funnelTitle')}</h3>
                    </CardHeader>
                    <CardContent>
                        <Member360Funnel
                            funnel={overview.funnel}
                            funnelStates={overview.funnel_states}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <h3 className="font-semibold">{t('admin.member360.identity')}</h3>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <Row label={t('admin.member360.fields.phone')} value={member.phone ?? '—'} />
                        <Row label={t('admin.member360.fields.email')} value={member.email ?? '—'} />
                        <Row label={t('admin.member360.fields.location')} value={locationLabel(member)} />
                        <Row
                            label={t('admin.member360.fields.deviceGeo')}
                            value={deviceGeoLabel(member, t, locale)}
                        />
                        <Row label={t('admin.member360.fields.joined')} value={member.created_at ? formatDateTime(member.created_at, locale) : '—'} />
                        <Row label={t('admin.memberDetail.referralCode')} value={member.referral_code} mono />
                        <Row
                            label={t('admin.member360.fields.anonymousLink')}
                            value={member.anonymous_link_slug ?? '—'}
                            mono
                        />
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <h3 className="font-semibold">{t('admin.memberDetail.platforms')}</h3>
                </CardHeader>
                <CardContent>
                    {detail.platforms.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('admin.memberDetail.noPlatforms')}</p>
                    ) : (
                        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {detail.platforms.map((p) => (
                                <li key={`${p.platform}-${p.external_user_id}`} className="rounded-lg bg-muted px-3 py-2 text-sm">
                                    <p className="font-medium">{p.platform}</p>
                                    {p.platform_display_name && (
                                        <p className="text-muted-foreground">{p.platform_display_name}</p>
                                    )}
                                    {p.telegram_username ? (
                                        <p className="font-mono text-xs text-muted-foreground">{p.telegram_username}</p>
                                    ) : null}
                                    <p className="font-mono text-xs text-muted-foreground">{p.external_user_id}</p>
                                    {p.last_seen_at && (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {formatDateTime(p.last_seen_at, locale)}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

function locationLabel(member: AdminMemberOverview['member']): string {
    const parts = [member.province?.name, member.city?.name].filter(Boolean);
    return parts.length > 0 ? parts.join(' · ') : '—';
}

function deviceGeoLabel(
    member: AdminMemberOverview['member'],
    t: (key: string, options?: Record<string, unknown>) => string,
    locale: string,
): string {
    if (!member.has_geo) {
        return t('admin.member360.fields.deviceGeoMissing');
    }

    const parts = [t('admin.member360.fields.deviceGeoActive')];
    if (member.geo?.source) {
        parts.push(member.geo.source);
    }
    if (member.geo?.updated_at) {
        parts.push(formatDateTime(member.geo.updated_at, locale));
    }
    if (member.geo?.stale) {
        parts.push(t('admin.member360.fields.deviceGeoStale'));
    }

    return parts.join(' · ');
}

function Row({
    label,
    value,
    mono,
}: {
    label: string;
    value: string;
    mono?: boolean;
}) {
    return (
        <div className="flex justify-between gap-4">
            <span className="text-muted-foreground">{label}</span>
            <span className={mono ? 'font-mono text-end' : 'text-end font-medium'}>{value}</span>
        </div>
    );
}
