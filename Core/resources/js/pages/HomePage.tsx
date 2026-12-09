import { Compass, Eye, Headphones, Heart, Link2, LifeBuoy, MessageCircle, Palette, Pencil, Share2, Sparkles, ThumbsUp } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { likesApi } from '@/api/likes';
import { plansApi } from '@/api/plans';
import { profileViewsApi } from '@/api/profileViews';
import { supportApi } from '@/api/support';
import { useAuth } from '@/hooks/useAuth';
import { useRecentSessionPolling } from '@/hooks/useMatchPolling';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Card, CardContent } from '@/components/ui/card';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { Button } from '@/components/ui/button';
import { hasSeenThemeIntro } from '@/lib/theme';
import { ThemePickerSheet } from '@/components/theme/ThemePickerSheet';

function formatBadgeCount(count: number): string {
    return count > 9 ? '9+' : String(count);
}

export function HomePage() {
    const { t } = useTranslation();
    const { member } = useAuth();
    const navigate = useNavigate();
    const { data: activeSession } = useRecentSessionPolling(true);
    const { data: likesMeta } = useQuery({
        queryKey: ['likes-meta'],
        queryFn: likesApi.meta,
        staleTime: 30_000,
        retry: false,
    });
    const { data: profileViewsMeta } = useQuery({
        queryKey: ['profile-views-meta'],
        queryFn: profileViewsApi.meta,
        staleTime: 30_000,
        retry: false,
    });
    const { data: planSnapshot } = useQuery({
        queryKey: ['plans-me'],
        queryFn: plansApi.me,
        staleTime: 30_000,
    });
    const [themeSheetOpen, setThemeSheetOpen] = useState(false);
    const likesBadgeCount = likesMeta?.received_locked_count ?? 0;
    const profileViewsBadgeCount = profileViewsMeta?.received_locked_count ?? 0;

    const openSupport = async () => {
        try {
            const session = await supportApi.session();
            navigate(`/chat/${session.id}`);
        } catch {
            // errors surfaced by global handler / toast on navigation flows
        }
    };

    useEffect(() => {
        if (!hasSeenThemeIntro()) {
            setThemeSheetOpen(true);
        }
    }, []);

    const name = member?.display_name ?? t('home.greetingDefault');
    const isVerified = isVerifiedMember(member?.verification_status);

    return (
        <PageTransition>
            <TopBar />

            <PageScroll className="flex flex-col gap-6 p-6">
                <div>
                    <h1 className="flex flex-wrap items-center gap-2 text-2xl font-bold">
                        <span>{t('home.greetingPrefix')}</span>
                        <UserDisplayName verified={isVerified} className="gap-1.5">
                            {name}
                        </UserDisplayName>
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">{t('home.subtitle')}</p>
                </div>

                <div className="grid gap-4">
                    <button type="button" onClick={() => navigate('/tag-match')} className="text-start">
                        <Card className="transition-shadow hover:shadow-md">
                            <CardContent className="flex items-center gap-4 p-5">
                                <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-orange-500/10">
                                    <Heart className="h-6 w-6 text-orange-600 dark:text-orange-400" />
                                </div>
                                <div className="flex-1">
                                    <p className="font-semibold">{t('home.tagPairMatch')}</p>
                                    <p className="text-sm text-muted-foreground">{t('home.tagPairMatchDesc')}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </button>

                    <button type="button" onClick={() => navigate('/discover')} className="text-start">
                        <Card className="transition-shadow hover:shadow-md">
                            <CardContent className="flex items-center gap-4 p-5">
                                <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-500/10">
                                    <Compass className="h-6 w-6 text-emerald-600" />
                                </div>
                                <div className="flex-1">
                                    <p className="font-semibold">{t('home.discoverMembers')}</p>
                                    <p className="text-sm text-muted-foreground">{t('home.discoverMembersDesc')}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </button>

                    <button type="button" onClick={() => navigate('/chat/random')} className="text-start">
                        <Card className="transition-shadow hover:shadow-md">
                            <CardContent className="flex items-center gap-4 p-5">
                                <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-brand/10">
                                    <Sparkles className="h-6 w-6 text-brand" />
                                </div>
                                <div className="flex-1">
                                    <p className="font-semibold">{t('home.startMatch')}</p>
                                    <p className="text-sm text-muted-foreground">{t('home.startMatchDesc')}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </button>

                    <button type="button" onClick={() => navigate('/likes')} className="text-start">
                        <Card className="transition-shadow hover:shadow-md">
                            <CardContent className="flex items-center gap-4 p-5">
                                <div className="relative flex h-12 w-12 items-center justify-center rounded-xl bg-rose-500/10">
                                    <ThumbsUp className="h-6 w-6 text-rose-600 dark:text-rose-400" />
                                    {likesBadgeCount > 0 && (
                                        <span className="absolute -end-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-bold text-brand-foreground">
                                            {formatBadgeCount(likesBadgeCount)}
                                        </span>
                                    )}
                                </div>
                                <div className="flex-1">
                                    <p className="font-semibold">{t('home.likes')}</p>
                                    <p className="text-sm text-muted-foreground">{t('home.likesDesc')}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </button>

                    <button type="button" onClick={() => navigate('/profile-views')} className="text-start">
                        <Card className="transition-shadow hover:shadow-md">
                            <CardContent className="flex items-center gap-4 p-5">
                                <div className="relative flex h-12 w-12 items-center justify-center rounded-xl bg-violet-500/10">
                                    <Eye className="h-6 w-6 text-violet-600 dark:text-violet-400" />
                                    {profileViewsBadgeCount > 0 && (
                                        <span className="absolute -end-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-bold text-brand-foreground">
                                            {formatBadgeCount(profileViewsBadgeCount)}
                                        </span>
                                    )}
                                </div>
                                <div className="flex-1">
                                    <p className="font-semibold">{t('home.profileViews')}</p>
                                    <p className="text-sm text-muted-foreground">{t('home.profileViewsDesc')}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </button>

                    <button type="button" onClick={() => navigate('/anonymous-link')} className="text-start">
                        <Card className="transition-shadow hover:shadow-md">
                            <CardContent className="flex items-center gap-4 p-5">
                                <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-sky-500/10">
                                    <Link2 className="h-6 w-6 text-sky-600 dark:text-sky-400" />
                                </div>
                                <div className="flex-1">
                                    <p className="font-semibold">{t('home.anonymousLink')}</p>
                                    <p className="text-sm text-muted-foreground">{t('home.anonymousLinkDesc')}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </button>

                    <button type="button" onClick={() => navigate('/referral')} className="text-start">
                        <Card className="transition-shadow hover:shadow-md">
                            <CardContent className="flex items-center gap-4 p-5">
                                <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-amber-500/10">
                                    <Share2 className="h-6 w-6 text-amber-600 dark:text-amber-400" />
                                </div>
                                <div className="flex-1">
                                    <p className="font-semibold">{t('home.referral')}</p>
                                    <p className="text-sm text-muted-foreground">{t('home.referralDesc')}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </button>

                    {member?.is_support && (
                        <button type="button" onClick={() => navigate('/support/inbox')} className="text-start">
                            <Card className="transition-shadow hover:shadow-md">
                                <CardContent className="flex items-center gap-4 p-5">
                                    <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-sky-500/10">
                                        <Headphones className="h-6 w-6 text-sky-600" />
                                    </div>
                                    <div className="flex-1">
                                        <p className="font-semibold">{t('support.agentInboxTitle')}</p>
                                        <p className="text-sm text-muted-foreground">{t('support.agentInboxDesc')}</p>
                                    </div>
                                </CardContent>
                            </Card>
                        </button>
                    )}

                    <button type="button" onClick={() => void openSupport()} className="text-start">
                        <Card className="transition-shadow hover:shadow-md">
                            <CardContent className="flex items-center gap-4 p-5">
                                <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-sky-500/10">
                                    <LifeBuoy className="h-6 w-6 text-sky-600" />
                                </div>
                                <div className="flex-1">
                                    <p className="font-semibold">{t('support.contactTitle')}</p>
                                    <p className="text-sm text-muted-foreground">{t('support.contactDesc')}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </button>

                    {activeSession && (
                        <button
                            type="button"
                            onClick={() => navigate(`/chat/${activeSession.id}`)}
                            className="text-start"
                        >
                            <Card className="border-brand/30 bg-brand/5 transition-shadow hover:shadow-md">
                                <CardContent className="flex items-center gap-4 p-5">
                                    <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-brand/15">
                                        <MessageCircle className="h-6 w-6 text-brand" />
                                    </div>
                                    <div className="flex-1">
                                        <p className="font-semibold">{t('home.continueChat')}</p>
                                        <p className="text-sm text-muted-foreground">{t('home.continueChatDesc')}</p>
                                    </div>
                                </CardContent>
                            </Card>
                        </button>
                    )}
                </div>

                <div className="mt-auto grid gap-3">
                    <Link to="/plans">
                        <Card>
                            <CardContent className="flex items-center justify-between p-4">
                                <div className="flex items-center gap-3">
                                    <Sparkles className="h-5 w-5 text-amber-600" />
                                    <span className="text-sm font-medium">{t('home.yourPlan')}</span>
                                </div>
                                <span className="font-semibold text-amber-700 dark:text-amber-400">
                                    {planSnapshot?.subscription.plan.name ?? t('nav.plans')}
                                </span>
                            </CardContent>
                        </Card>
                    </Link>

                    <Button variant="outline" onClick={() => setThemeSheetOpen(true)}>
                        <Palette className="h-4 w-4" />
                        {t('home.theme')}
                    </Button>

                    <Button variant="outline" asChild>
                        <Link to="/profile/edit">
                            <Pencil className="h-4 w-4" />
                            {t('home.editProfile')}
                        </Link>
                    </Button>
                </div>
            </PageScroll>

            <ThemePickerSheet open={themeSheetOpen} onOpenChange={setThemeSheetOpen} />
        </PageTransition>
    );
}
