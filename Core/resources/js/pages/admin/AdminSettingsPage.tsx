import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { adminSettingsApi } from '@/api/admin/settings';
import { AdminFieldLabel } from '@/components/admin/AdminFieldLabel';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { cn } from '@/lib/utils';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { ProductSettings, ProductSettingsUpdate, ReferralAwardTrigger } from '@/types/admin';

type SettingsTab = 'onboarding' | 'referral' | 'discovery' | 'matching' | 'economy' | 'integration' | 'chat' | 'games' | 'ai';

const REFERRAL_PLATFORMS = ['Web', 'Telegram', 'Bale', 'Rubika'] as const;

const REFERRAL_AWARD_TRIGGERS: ReferralAwardTrigger[] = [
    'signup',
    'onboarding_started',
    'onboarding_completed',
];

const DEFAULT_REFERRAL_SHARE_URL_TEMPLATES: Record<string, string> = {
    Web: '{app_url}/invite/{code}',
    Telegram: '',
    Bale: '',
    Rubika: '',
};

const LLM_ENDPOINT_PRESETS = {
    openai: {
        openai_base_url: 'https://api.openai.com/v1',
        openai_model: 'gpt-4o',
        openai_vision_model: 'gpt-4o',
    },
    iranrouter: {
        openai_base_url: 'https://iranrouter.net/api/v1',
        openai_model: 'deepseek-flash',
        openai_vision_model: 'openai/gpt-4o',
    },
    deepseek: {
        openai_base_url: 'https://api.deepseek.com',
        openai_model: 'deepseek-chat',
        openai_vision_model: 'deepseek-chat',
    },
} as const;

type LlmEndpointPreset = keyof typeof LLM_ENDPOINT_PRESETS;

function referralShareUrlTemplates(
    templates: Record<string, string> | null | undefined,
): Record<string, string> {
    return { ...DEFAULT_REFERRAL_SHARE_URL_TEMPLATES, ...(templates ?? {}) };
}

export function AdminSettingsPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();

    const [tab, setTab] = useState<SettingsTab>('onboarding');
    const [form, setForm] = useState<ProductSettings | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [testChatId, setTestChatId] = useState('');
    const [testingReminder, setTestingReminder] = useState(false);

    const { data, isLoading, refetch } = useQuery({
        queryKey: ['admin-settings'],
        queryFn: adminSettingsApi.get,
    });

    const settings = form ?? data;

    const updateField = (group: SettingsTab, key: string, value: string | number | boolean) => {
        if (!settings) return;
        setForm({
            ...settings,
            [group]: { ...settings[group], [key]: value },
        });
    };

    const applyLlmPreset = (preset: LlmEndpointPreset) => {
        if (!settings) return;
        setForm({
            ...settings,
            ai: {
                ...settings.ai,
                ...LLM_ENDPOINT_PRESETS[preset],
            },
        });
    };

    const updateReferralTemplate = (platform: string, value: string) => {
        if (!settings) return;
        const referral = settings.referral;
        setForm({
            ...settings,
            referral: {
                ...referral,
                referral_share_url_templates: {
                    ...referralShareUrlTemplates(referral.referral_share_url_templates),
                    [platform]: value,
                },
            },
        });
    };

    const handleSave = async () => {
        if (!settings) return;
        setSubmitting(true);
        try {
            const payload: ProductSettingsUpdate = { [tab]: settings[tab] };
            // Tag-pair compatibility prompt lives under ai.*, but is also edited from Matching.
            if (tab === 'matching') {
                payload.ai = {
                    ai_system_prompt_tag_pair_match_compatibility:
                        settings.ai.ai_system_prompt_tag_pair_match_compatibility,
                };
            }
            await adminSettingsApi.update(payload);
            toast({ title: t('admin.settings.saved') });
            setForm(null);
            void queryClient.invalidateQueries({ queryKey: ['admin-settings'] });
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSubmitting(false);
        }
    };

    const handleTestOnboardingReminder = async () => {
        const chatId = testChatId.trim();
        if (!chatId) {
            toast({
                title: t('admin.settings.onboardingIncompleteReminderTestChatIdRequired'),
                variant: 'destructive',
            });
            return;
        }

        setTestingReminder(true);
        try {
            const result = await adminSettingsApi.testOnboardingIncompleteReminder(chatId);
            toast({
                title: t('admin.settings.onboardingIncompleteReminderTestSent', {
                    userId: result.user_id,
                }),
            });
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setTestingReminder(false);
        }
    };

    const tabs: SettingsTab[] = ['onboarding', 'referral', 'discovery', 'matching', 'economy', 'integration', 'chat', 'games', 'ai'];

    const renderFields = () => {
        if (!settings) return null;

        const fields: {
            key: string;
            label: string;
            type?: 'number' | 'password' | 'boolean' | 'time' | 'textarea';
            group?: SettingsTab;
        }[] = [];

        if (tab === 'onboarding') {
            fields.push(
                { key: 'onboarding_incomplete_reminder_enabled',
                    label: t('admin.settings.onboardingIncompleteReminderEnabled'),
                    type: 'boolean',
                },
                {
                    key: 'onboarding_incomplete_reminder_delay_hours',
                    label: t('admin.settings.onboardingIncompleteReminderDelayHours'),
                },
                {
                    key: 'onboarding_incomplete_reminder_interval_hours',
                    label: t('admin.settings.onboardingIncompleteReminderIntervalHours'),
                },
                {
                    key: 'onboarding_incomplete_reminder_max_repeats',
                    label: t('admin.settings.onboardingIncompleteReminderMaxRepeats'),
                },
                {
                    key: 'onboarding_incomplete_reminder_message',
                    label: t('admin.settings.onboardingIncompleteReminderMessage'),
                    type: 'textarea',
                },
                {
                    key: 'onboarding_incomplete_reminder_button_text',
                    label: t('admin.settings.onboardingIncompleteReminderButtonText'),
                },
            );
        } else if (tab === 'referral') {
            // Milestone ladder (5/10/20 → pro/plus/ultra) is hardcoded in contract 10.0.0.
        } else if (tab === 'discovery') {
            // discovery_page_size stays in product settings for HTTP slice / infinite-scroll,
            // but is not admin-editable — total profiles per period is discovery_max_list_size only.
            fields.push(
                { key: 'discovery_exhausted_cooldown_minutes', label: t('admin.settings.discoveryExhaustedCooldown') },
                { key: 'discovery_impression_window_days', label: t('admin.settings.discoveryImpressionWindow') },
                { key: 'discovery_refresh_interval_minutes', label: t('admin.settings.discoveryRefresh') },
                { key: 'discovery_active_user_window_minutes', label: t('admin.settings.activeWindow') },
                { key: 'discovery_max_list_size', label: t('admin.settings.maxListSize') },
                { key: 'discovery_boost_duration_hours', label: t('admin.settings.discoveryBoostDurationHours') },
            );
        } else if (tab === 'matching') {
            fields.push(
                { key: 'match_cooldown_days', label: t('admin.settings.matchCooldown') },
                { key: 'random_match_tag_overlap_percent', label: t('admin.settings.tagOverlap') },
                { key: 'ai_match_list_size', label: t('admin.settings.aiMatchListSize') },
                { key: 'ai_match_cooldown_days', label: t('admin.settings.aiMatchCooldown') },
                { key: 'ai_match_daily_reminder_enabled', label: t('admin.settings.aiMatchDailyReminderEnabled'), type: 'boolean' },
                { key: 'ai_match_daily_reminder_time', label: t('admin.settings.aiMatchDailyReminderTime'), type: 'time' },
                { key: 'ai_match_reminder_interval_days', label: t('admin.settings.aiMatchReminderIntervalDays') },
                { key: 'tag_pair_match_free_uses', label: t('admin.settings.tagPairMatchFreeUses') },
                { key: 'tag_pair_match_reel_size', label: t('admin.settings.tagPairMatchReelSize') },
                {
                    key: 'ai_system_prompt_tag_pair_match_compatibility',
                    label: t('admin.settings.aiSystemPromptTagPairMatchCompatibility'),
                    type: 'textarea',
                    group: 'ai',
                },
            );
        } else if (tab === 'economy') {
            fields.push(
                { key: 'verification_reward_plan_days', label: t('admin.settings.verificationRewardPlanDays') },
                { key: 'signup_bonus_plan_days', label: t('admin.settings.signupBonusPlanDays') },
                { key: 'quiz_battle_winner_reward_plan_days', label: t('admin.settings.quizBattleWinnerRewardPlanDays') },
                { key: 'reward_plan_code', label: t('admin.settings.rewardPlanCode') },
            );
        } else if (tab === 'integration') {
            fields.push({
                key: 'realtime_bridge_token_ttl_hours',
                label: t('admin.settings.realtimeBridgeTokenTtl'),
            });
        } else if (tab === 'chat') {
            fields.push(
                {
                    key: 'chat_media_signed_url_expiry_enabled',
                    label: t('admin.settings.chatMediaSignedUrlExpiryEnabled'),
                    type: 'boolean',
                },
                {
                    key: 'chat_media_signed_url_ttl_hours',
                    label: t('admin.settings.chatMediaSignedUrlTtlHours'),
                },
                {
                    key: 'direct_request_max_pending_outgoing',
                    label: t('admin.settings.directRequestMaxPendingOutgoing'),
                },
                {
                    key: 'direct_request_ttl_hours',
                    label: t('admin.settings.directRequestTtlHours'),
                },
                {
                    key: 'unmatch_system_message_fa',
                    label: t('admin.settings.unmatchSystemMessageFa'),
                },
                {
                    key: 'unmatch_system_message_en',
                    label: t('admin.settings.unmatchSystemMessageEn'),
                },
            );
        } else if (tab === 'games') {
            fields.push(
                {
                    key: 'truth_or_dare_max_consecutive_picks',
                    label: t('admin.settings.truthOrDareMaxConsecutivePicks'),
                },
                {
                    key: 'truth_or_dare_asked_questions_ttl_days',
                    label: t('admin.settings.truthOrDareAskedQuestionsTtlDays'),
                },
                {
                    key: 'chat_ai_context_message_count',
                    label: t('admin.settings.chatAiContextMessageCount'),
                },
            );
        } else if (tab === 'ai') {
            fields.push(
                { key: 'openai_base_url', label: t('admin.settings.openaiBaseUrl') },
                {
                    key: 'openai_api_token',
                    label: t('admin.settings.openaiApiToken'),
                    type: 'password',
                },
                { key: 'openai_model', label: t('admin.settings.openaiModel') },
                { key: 'openai_vision_model', label: t('admin.settings.openaiVisionModel') },
                {
                    key: 'ai_system_prompt_chat_suggest',
                    label: t('admin.settings.aiSystemPromptChatSuggest'),
                    type: 'textarea',
                },
                {
                    key: 'ai_system_prompt_tod_question',
                    label: t('admin.settings.aiSystemPromptTodQuestion'),
                    type: 'textarea',
                },
                {
                    key: 'ai_system_prompt_tag_pair_match_compatibility',
                    label: t('admin.settings.aiSystemPromptTagPairMatchCompatibility'),
                    type: 'textarea',
                },
            );
        }

        const group = settings[tab] as Record<string, unknown>;
        const tokenConfigured =
            tab === 'ai' && Boolean((group as { openai_api_token_configured?: boolean }).openai_api_token_configured);

        const referralGroup = tab === 'referral' ? settings.referral : null;
        const referralTemplates = referralGroup
            ? referralShareUrlTemplates(referralGroup.referral_share_url_templates)
            : null;

        return (
            <div className="grid gap-4 sm:grid-cols-2">
                {tab === 'ai' && (
                    <div className="sm:col-span-2 space-y-2 rounded-md border border-border p-3">
                        <AdminFieldLabel
                            label={t('admin.settings.llmEndpointPreset')}
                            tooltipKey="llm_endpoint_preset"
                        />
                        <p className="text-xs text-muted-foreground">{t('admin.settings.llmEndpointPresetHint')}</p>
                        <div className="flex flex-wrap gap-2">
                            {(Object.keys(LLM_ENDPOINT_PRESETS) as LlmEndpointPreset[]).map((preset) => (
                                <Button
                                    key={preset}
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => applyLlmPreset(preset)}
                                >
                                    {t(`admin.settings.llmPreset.${preset}`)}
                                </Button>
                            ))}
                        </div>
                    </div>
                )}
                {fields.map(({ key, label, type, group: fieldGroup }) => {
                    const valueGroupKey = fieldGroup ?? tab;
                    const valueGroup = settings[valueGroupKey] as Record<string, unknown>;

                    return (
                    <div key={`${valueGroupKey}.${key}`} className={type === 'textarea' ? 'sm:col-span-2' : undefined}>
                        <AdminFieldLabel label={label} tooltipKey={key} />
                        {type === 'boolean' ? (
                            <Switch
                                checked={Boolean(valueGroup[key])}
                                onCheckedChange={(checked) => updateField(valueGroupKey, key, checked)}
                            />
                        ) : type === 'textarea' ? (
                            <textarea
                                className="flex min-h-[120px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                value={String(valueGroup[key] ?? '')}
                                onChange={(e) => updateField(valueGroupKey, key, e.target.value)}
                            />
                        ) : (
                            <>
                                {tokenConfigured && key === 'openai_api_token' && (
                                    <p className="mb-1 text-xs text-muted-foreground">
                                        {t('admin.settings.openaiTokenConfigured')}
                                    </p>
                                )}
                                <Input
                                    type={type === 'password' ? 'password' : type === 'number' ? 'number' : 'text'}
                                    step={type === 'number' ? 'any' : undefined}
                                    value={String(valueGroup[key] ?? '')}
                                    disabled={
                                        tab === 'chat' &&
                                        key === 'chat_media_signed_url_ttl_hours' &&
                                        !group.chat_media_signed_url_expiry_enabled
                                    }
                                    placeholder={
                                        key === 'openai_api_token' && tokenConfigured
                                            ? t('admin.settings.openaiTokenPlaceholder')
                                            : type === 'time'
                                              ? '09:00'
                                              : undefined
                                    }
                                    onChange={(e) =>
                                        updateField(
                                            valueGroupKey,
                                            key,
                                            type === 'number' ? Number(e.target.value) : e.target.value,
                                        )
                                    }
                                />
                            </>
                        )}
                    </div>
                    );
                })}
                {referralGroup && (
                    <>
                        <div className="sm:col-span-2">
                            <AdminFieldLabel
                                label={t('admin.settings.referralAwardTrigger')}
                                tooltipKey="referral_award_trigger"
                            />
                            <Select
                                value={referralGroup.referral_award_trigger ?? 'onboarding_completed'}
                                onValueChange={(value) =>
                                    updateField('referral', 'referral_award_trigger', value)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {REFERRAL_AWARD_TRIGGERS.map((trigger) => (
                                        <SelectItem key={trigger} value={trigger}>
                                            {t(`admin.settings.referralAwardTriggerOptions.${trigger}`)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="sm:col-span-2">
                            <h4 className="mb-3 text-sm font-semibold">
                                {t('admin.settings.referralShareUrlTemplates')}
                            </h4>
                            <div className="grid gap-4 sm:grid-cols-2">
                                {REFERRAL_PLATFORMS.map((platform) => (
                                    <div key={platform}>
                                        <AdminFieldLabel
                                            label={platform}
                                            tooltipKey="referral_share_url_templates"
                                        />
                                        <Input
                                            value={referralTemplates?.[platform] ?? ''}
                                            placeholder="{app_url}/invite/{code}"
                                            onChange={(e) =>
                                                updateReferralTemplate(platform, e.target.value)
                                            }
                                        />
                                    </div>
                                ))}
                            </div>
                        </div>
                    </>
                )}
            </div>
        );
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.settings.title')}
                description={t('admin.settings.description')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void refetch()}>
                        {t('common.refresh')}
                    </Button>
                }
            />

            <div className="mb-6 flex flex-wrap gap-2">
                {tabs.map((item) => (
                    <Button
                        key={item}
                        type="button"
                        variant={tab === item ? 'default' : 'outline'}
                        size="sm"
                        onClick={() => setTab(item)}
                        className={cn(tab === item && 'bg-brand')}
                    >
                        {t(`admin.settings.tab.${item}`)}
                    </Button>
                ))}
            </div>

            {isLoading ? (
                <Skeleton className="h-64 w-full rounded-xl" />
            ) : (
                <Card>
                    <CardHeader>
                        <h3 className="font-semibold">{t(`admin.settings.tab.${tab}`)}</h3>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        {renderFields()}
                        {tab === 'onboarding' && (
                            <div className="space-y-3 rounded-xl border border-border p-4">
                                <h4 className="text-sm font-semibold">
                                    {t('admin.settings.onboardingIncompleteReminderTestTitle')}
                                </h4>
                                <p className="text-sm text-muted-foreground">
                                    {t('admin.settings.onboardingIncompleteReminderTestHint')}
                                </p>
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                                    <div className="min-w-0 flex-1 space-y-2">
                                        <label className="text-sm font-medium">
                                            {t('admin.settings.onboardingIncompleteReminderTestChatId')}
                                        </label>
                                        <Input
                                            value={testChatId}
                                            onChange={(e) => setTestChatId(e.target.value)}
                                            placeholder="123456789"
                                            inputMode="numeric"
                                        />
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={testingReminder}
                                        onClick={() => void handleTestOnboardingReminder()}
                                    >
                                        {testingReminder
                                            ? t('common.loading')
                                            : t('admin.settings.onboardingIncompleteReminderTestSend')}
                                    </Button>
                                </div>
                            </div>
                        )}
                        <Button onClick={() => void handleSave()} disabled={submitting}>
                            {submitting ? t('common.loading') : t('common.save')}
                        </Button>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
