import { Bell, ChevronRight, Eye, Heart, Pencil, Settings, ShieldCheck, Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { profileApi } from '@/api/profile';
import { useAuth } from '@/hooks/useAuth';
import { useLocale } from '@/hooks/useLocale';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { ProfileTagRestartSection } from '@/components/profile/ProfileTagRestartSection';

const menuItems = [
    { to: '/profile-views', icon: Eye, labelKey: 'nav.profileViews' },
    { to: '/profile/desired-tags', icon: Heart, labelKey: 'profile.desiredTagsMenu' },
    { to: '/plans', icon: Sparkles, labelKey: 'nav.plans' },
    { to: '/verification', icon: ShieldCheck, labelKey: 'profile.verify', showWhenUnverified: true },
    { to: '/notifications', icon: Bell, labelKey: 'notifications.title' },
    { to: '/settings', icon: Settings, labelKey: 'settings.title' },
] as const;

export function ProfilePage() {
    const { t } = useTranslation();
    const { member } = useAuth();
    const { locale } = useLocale();
    const { data: profile, isLoading } = useQuery({
        queryKey: ['profile'],
        queryFn: profileApi.get,
    });

    const initials = profile?.display_name?.slice(0, 2).toUpperCase() ?? '?';
    const isVerified = isVerifiedMember(profile?.verification_status);
    const avatarUrl = profile?.avatar_path ? `/storage/${profile.avatar_path}` : null;

    return (
        <PageTransition>
            <TopBar
                title={t('profile.title')}
                trailing={
                    <Button variant="ghost" size="sm" asChild>
                        <Link to="/profile/edit">
                            <Pencil className="h-4 w-4" />
                            {t('profile.edit')}
                        </Link>
                    </Button>
                }
            />

            <PageScroll className="flex flex-col gap-6 p-6">
                {isLoading ? (
                    <div className="space-y-4">
                        <Skeleton className="mx-auto h-20 w-20 rounded-full" />
                        <Skeleton className="h-6 w-40 mx-auto" />
                        <Skeleton className="h-24 w-full" />
                    </div>
                ) : (
                    <>
                        <div className="flex flex-col items-center text-center">
                            <Avatar className="h-20 w-20">
                                {avatarUrl && <AvatarImage src={avatarUrl} alt="" />}
                                <AvatarFallback className="text-lg">{initials}</AvatarFallback>
                            </Avatar>
                            <UserDisplayName
                                verified={isVerified}
                                as="h2"
                                className="mt-4 justify-center text-xl font-semibold"
                            >
                                {profile?.display_name}
                            </UserDisplayName>
                            <p className="mt-1 text-sm text-muted-foreground">{t('profile.planHint')}</p>
                        </div>

                        <Card>
                            <CardContent className="space-y-4 p-5">
                                <div>
                                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                        {t('profile.bio')}
                                    </p>
                                    <p className="mt-1 text-sm">{profile?.bio ?? t('profile.noBio')}</p>
                                </div>
                                {(profile?.self_text || profile?.desired_text) && (
                                    <>
                                        {profile.self_text && (
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    {t('profile.selfText')}
                                                </p>
                                                <p className="mt-1 text-sm leading-relaxed">{profile.self_text}</p>
                                            </div>
                                        )}
                                        {profile.desired_text && (
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    {t('profile.desiredText')}
                                                </p>
                                                <p className="mt-1 text-sm leading-relaxed">{profile.desired_text}</p>
                                            </div>
                                        )}
                                    </>
                                )}
                                <div>
                                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                        {t('profile.location')}
                                    </p>
                                    <p className="mt-1 text-sm">
                                        {profile?.province && profile?.city
                                            ? `${profile.province.name}، ${profile.city.name}`
                                            : t('profile.noLocation')}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        <ProfileTagRestartSection member={member} profile={profile} />

                        <div className="flex flex-col gap-3">
                            {menuItems.map(({ to, icon: Icon, labelKey, ...rest }) => {
                                if ('showWhenUnverified' in rest && rest.showWhenUnverified && isVerified) {
                                    return null;
                                }
                                return (
                                    <Link key={to} to={to}>
                                        <Card className="transition-shadow hover:shadow-md">
                                            <CardContent className="flex items-center gap-4 p-4">
                                                <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-muted">
                                                    <Icon className="h-5 w-5 text-foreground" />
                                                </div>
                                                <span className="flex-1 font-medium">{t(labelKey)}</span>
                                                <ChevronRight className="h-5 w-5 text-muted-foreground rtl:rotate-180" />
                                            </CardContent>
                                        </Card>
                                    </Link>
                                );
                            })}
                        </div>

                        {member?.is_admin && (
                            <Card className="border-violet-500/20 bg-violet-500/5">
                                <CardContent className="flex items-center gap-4 p-5">
                                    <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-violet-500/15">
                                        <ShieldCheck className="h-6 w-6 text-violet-600 dark:text-violet-400" />
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold text-foreground">{t('profile.adminPanel')}</p>
                                        <p className="text-sm text-muted-foreground">{t('profile.adminPanelDesc')}</p>
                                    </div>
                                    <Button variant="default" size="sm" asChild>
                                        <Link to="/admin">{t('profile.adminPanelOpen')}</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}
            </PageScroll>
        </PageTransition>
    );
}
