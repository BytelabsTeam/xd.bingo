import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import type { AdminMemberProfile } from '@/types/admin';
import { cn } from '@/lib/utils';

interface Member360ProfileHeaderProps {
    member: AdminMemberProfile;
}

export function Member360ProfileHeader({ member }: Member360ProfileHeaderProps) {
    const { t } = useTranslation();
    const avatarUrl =
        member.avatar_url ??
        (member.avatar_path ? `/storage/${member.avatar_path}` : null) ??
        member.photos?.find((p) => p.is_primary)?.url ??
        member.photos?.[0]?.url ??
        null;

    return (
        <Card>
            <CardContent className="flex flex-col gap-4 p-4 sm:flex-row sm:items-start">
                <div
                    className={cn(
                        'h-24 w-24 shrink-0 overflow-hidden rounded-2xl border bg-muted',
                        !avatarUrl && 'flex items-center justify-center text-2xl font-semibold text-muted-foreground',
                    )}
                >
                    {avatarUrl ? (
                        <img src={avatarUrl} alt="" className="h-full w-full object-cover" />
                    ) : (
                        (member.display_name?.[0] ?? '?').toUpperCase()
                    )}
                </div>
                <div className="min-w-0 flex-1 space-y-2">
                    <div className="flex flex-wrap gap-2">
                        {member.onboarding_completed ? (
                            <Badge variant="success">{t('admin.member360.profile.onboardingComplete')}</Badge>
                        ) : (
                            <Badge variant="secondary">{t('admin.member360.profile.onboardingIncomplete')}</Badge>
                        )}
                        {member.profile_hidden && (
                            <Badge variant="outline">{t('admin.member360.profile.hidden')}</Badge>
                        )}
                        {member.has_geo ? (
                            <Badge variant="success">{t('admin.member360.profile.geoRegistered')}</Badge>
                        ) : (
                            <Badge variant="secondary">{t('admin.member360.profile.geoMissing')}</Badge>
                        )}
                    </div>
                    <div className="grid gap-2 text-sm sm:grid-cols-2">
                        <Row label={t('admin.member360.profile.gender')} value={genderLabel(member.gender, t)} />
                        <Row label={t('admin.member360.profile.age')} value={ageLabel(member.birth_date)} />
                        <Row
                            label={t('admin.member360.profile.height')}
                            value={member.height != null ? `${member.height} cm` : '—'}
                        />
                        <Row
                            label={t('admin.member360.profile.bio')}
                            value={member.bio?.trim() || '—'}
                            className="sm:col-span-2"
                        />
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}

function Row({
    label,
    value,
    className,
}: {
    label: string;
    value: string;
    className?: string;
}) {
    return (
        <div className={className}>
            <p className="text-muted-foreground">{label}</p>
            <p className="font-medium">{value}</p>
        </div>
    );
}

function genderLabel(gender: AdminMemberProfile['gender'], t: (key: string) => string): string {
    if (!gender) return '—';
    return t(`onboarding.${gender.toLowerCase()}`);
}

function ageLabel(birthDate: string | null): string {
    if (!birthDate) return '—';
    const birth = new Date(birthDate);
    if (Number.isNaN(birth.getTime())) return '—';
    const age = Math.floor((Date.now() - birth.getTime()) / (365.25 * 24 * 60 * 60 * 1000));
    return String(age);
}
