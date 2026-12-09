import { useEffect, useState } from 'react';
import { Loader2, Palette, ShieldBan, Shield } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { settingsApi } from '@/api/settings';
import { notificationsApi } from '@/api/notifications';
import { safetyApi } from '@/api/safety';
import { referralApi } from '@/api/referral';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { NotificationPreferencesForm } from '@/components/settings/NotificationPreferencesForm';
import { ChatWallpaperSettings } from '@/components/settings/ChatWallpaperSettings';
import { ThemePickerSheet } from '@/components/theme/ThemePickerSheet';
import { DeleteAccountSection } from '@/components/settings/DeleteAccountSection';
import { LocaleToggle } from '@/components/layout/LocaleToggle';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { NotificationPreferences, OnlineStatusVisibility } from '@/types/api';
import { formatDateTime } from '@/lib/utils';
import { useLocale } from '@/hooks/useLocale';

const DEFAULT_PREFERENCES: NotificationPreferences = {
    delivery_mode: 'ActivePlatformOnly',
    online_status_visibility: 'Everybody',
    events: {
        MatchFound: true,
        ChatMessageReceived: true,
        ChatEnded: true,
        ChatRequestReceived: true,
        ChatRequestUpdated: true,
        LikedYou: true,
        LikesMatched: true,
        AnonymousMessageReceived: true,
        DiscoveryListRefreshed: true,
        ProfileRevealed: true,
        ReferralQualified: true,
        ReferralMilestoneReached: true,
        AiMatchDailyReady: true,
        OnboardingIncompleteReminder: true,
        GameStarted: true,
        GameEnded: true,
        TruthOrDareMatchFound: true,
        SupportUserMessageReceived: true,
        SupportAgentActivity: true,
    },
};

export function SettingsPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [themeOpen, setThemeOpen] = useState(false);
    const [referralCode, setReferralCode] = useState('');
    const [saving, setSaving] = useState(false);
    const [savingPrivacy, setSavingPrivacy] = useState(false);
    const [applyingReferral, setApplyingReferral] = useState(false);

    const { data, isLoading } = useQuery({
        queryKey: ['settings'],
        queryFn: settingsApi.get,
    });

    const { data: blocked = [], isLoading: blockedLoading } = useQuery({
        queryKey: ['blocked-members'],
        queryFn: safetyApi.list,
    });

    const [preferences, setPreferences] = useState<NotificationPreferences>(DEFAULT_PREFERENCES);

    useEffect(() => {
        if (data?.preferences) {
            setPreferences({
                ...DEFAULT_PREFERENCES,
                ...data.preferences,
                events: { ...DEFAULT_PREFERENCES.events, ...data.preferences.events },
            });
        }
    }, [data]);

    const handleSavePreferences = async () => {
        setSaving(true);
        try {
            await notificationsApi.updatePreferences(preferences);
            toast({ title: t('settings.saved') });
            void queryClient.invalidateQueries({ queryKey: ['settings'] });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSaving(false);
        }
    };

    const handleSavePrivacy = async (visibility: OnlineStatusVisibility) => {
        setSavingPrivacy(true);
        try {
            await settingsApi.update({ online_status_visibility: visibility });
            setPreferences((current) => ({
                ...current,
                online_status_visibility: visibility,
            }));
            toast({ title: t('settings.saved') });
            void queryClient.invalidateQueries({ queryKey: ['settings'] });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSavingPrivacy(false);
        }
    };

    const handleApplyReferral = async () => {
        if (!referralCode.trim()) return;
        setApplyingReferral(true);
        try {
            await referralApi.apply({ referral_code: referralCode.trim() });
            toast({ title: t('referral.applied') });
            setReferralCode('');
            void queryClient.invalidateQueries({ queryKey: ['referral-code'] });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setApplyingReferral(false);
        }
    };

    const handleUnblock = async (userId: number) => {
        try {
            await safetyApi.unblock(userId);
            toast({ title: t('safety.unblocked') });
            void queryClient.invalidateQueries({ queryKey: ['blocked-members'] });
            void queryClient.invalidateQueries({ queryKey: ['discovery-list'] });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        }
    };

    return (
        <PageTransition>
            <TopBar title={t('settings.title')} />

            <PageScroll className="flex flex-col gap-8 p-6">
                <section className="space-y-3">
                    <h2 className="font-semibold">{t('settings.appearance')}</h2>
                    <Button variant="outline" onClick={() => setThemeOpen(true)}>
                        <Palette className="h-4 w-4" />
                        {t('home.theme')}
                    </Button>
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">{t('settings.language')}</h2>
                    <p className="text-sm text-muted-foreground">{t('settings.languageHint')}</p>
                    <LocaleToggle />
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">{t('chat.wallpaper.title')}</h2>
                    <ChatWallpaperSettings />
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">{t('referral.applyTitle')}</h2>
                    <div className="flex gap-2">
                        <Input
                            value={referralCode}
                            onChange={(e) => setReferralCode(e.target.value)}
                            placeholder={t('referral.applyPlaceholder')}
                            className="flex-1"
                        />
                        <Button
                            onClick={() => void handleApplyReferral()}
                            disabled={applyingReferral || !referralCode.trim()}
                        >
                            {applyingReferral ? <Loader2 className="h-4 w-4 animate-spin" /> : t('referral.apply')}
                        </Button>
                    </div>
                </section>

                <section className="space-y-3">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <Shield className="h-4 w-4" />
                        {t('settings.privacy')}
                    </h2>
                    <p className="text-sm text-muted-foreground">{t('settings.onlineStatusHint')}</p>
                    {isLoading ? (
                        <Skeleton className="h-20 w-full" />
                    ) : (
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <Button
                                variant={
                                    preferences.online_status_visibility === 'Everybody'
                                        ? 'default'
                                        : 'outline'
                                }
                                disabled={savingPrivacy}
                                onClick={() => void handleSavePrivacy('Everybody')}
                            >
                                {t('settings.onlineStatusEverybody')}
                            </Button>
                            <Button
                                variant={
                                    preferences.online_status_visibility === 'Nobody'
                                        ? 'default'
                                        : 'outline'
                                }
                                disabled={savingPrivacy}
                                onClick={() => void handleSavePrivacy('Nobody')}
                            >
                                {t('settings.onlineStatusNobody')}
                            </Button>
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">{t('settings.notifications')}</h2>
                        <Button size="sm" onClick={() => void handleSavePreferences()} disabled={saving || isLoading}>
                            {saving ? <Loader2 className="h-4 w-4 animate-spin" /> : t('common.save')}
                        </Button>
                    </div>
                    {isLoading ? (
                        <Skeleton className="h-40 w-full" />
                    ) : (
                        <NotificationPreferencesForm
                            preferences={preferences}
                            onChange={setPreferences}
                            disabled={saving}
                        />
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <ShieldBan className="h-4 w-4" />
                        {t('settings.blockedMembers')}
                    </h2>
                    {blockedLoading ? (
                        <Skeleton className="h-20 w-full" />
                    ) : blocked.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('settings.noBlocked')}</p>
                    ) : (
                        <div className="space-y-2">
                            {blocked.map((member) => (
                                <Card key={member.user_id}>
                                    <CardContent className="flex items-center justify-between p-4">
                                        <div>
                                            <p className="font-medium">
                                                {member.display_name ?? t('discover.anonymousName')}
                                            </p>
                                            {member.blocked_at && (
                                                <p className="text-xs text-muted-foreground">
                                                    {formatDateTime(member.blocked_at, locale)}
                                                </p>
                                            )}
                                        </div>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => void handleUnblock(member.user_id)}
                                        >
                                            {t('safety.unblock')}
                                        </Button>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    )}
                </section>

                <DeleteAccountSection />
            </PageScroll>

            <ThemePickerSheet open={themeOpen} onOpenChange={setThemeOpen} />
        </PageTransition>
    );
}
