import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Plus, RotateCcw, Save, Sparkles, Trash2 } from 'lucide-react';
import { adminAiOnboardingApi, type UpdateStepPayload } from '@/api/admin/aiOnboarding';
import { adminSettingsApi } from '@/api/admin/settings';
import { LocaleTemplateField } from '@/components/admin/ai-onboarding/LocaleTemplateField';
import { PlaceholderGuideButton } from '@/components/admin/ai-onboarding/PlaceholderGuideModal';
import { PromptTemplateEditor } from '@/components/admin/ai-onboarding/PromptTemplateEditor';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader } from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { useToast } from '@/components/ui/toast';
import {
    buildAiOnboardingExport,
    downloadAiOnboardingExport,
} from '@/lib/ai-onboarding-export';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import {
    stepDisplayTitle,
    stepHasCustomCopy,
    stepUsesAi,
    SYSTEM_PROMPT_TYPES,
} from '@/lib/ai-onboarding-admin';
import type {
    AiOnboardingHardcodedMessage,
    AiOnboardingPlaceholderGuide,
    AiOnboardingPreviewResponse,
    AiOnboardingStep,
    AiOnboardingStepKind,
    AiOnboardingSystemPromptType,
    TagAssignmentType,
    TagType,
} from '@/types/admin';

type Tab = 'steps' | 'systemPrompts' | 'settings';

const TAG_TYPES: TagType[] = ['Appearance', 'Personality', 'Habits', 'Lifestyle', 'Interests', 'Values', 'Behavior'];

function defaultPreviewField(kind: AiOnboardingStepKind): string {
    switch (kind) {
        case 'match_preview':
            return 'estimate';
        case 'photo':
        case 'own_tag_appearance':
            return 'intro';
        case 'behavior_synthesis':
            return 'wrap_up';
        case 'confirm':
            return 'followup';
        case 'tag_collection':
            return 'ask';
        default:
            return 'ask';
    }
}

export function AdminAiOnboardingPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();

    const [tab, setTab] = useState<Tab>('steps');
    const [editingStep, setEditingStep] = useState<AiOnboardingStep | null>(null);

    const { data: steps = [], isLoading } = useQuery({
        queryKey: ['admin-ai-onboarding-steps'],
        queryFn: adminAiOnboardingApi.listSteps,
    });

    const { data: defaults } = useQuery({
        queryKey: ['admin-ai-onboarding-defaults'],
        queryFn: adminAiOnboardingApi.getDefaults,
        staleTime: 60_000,
    });

    const placeholderGuide = defaults?.placeholder_guide;

    const invalidateSteps = () =>
        queryClient.invalidateQueries({ queryKey: ['admin-ai-onboarding-steps'] });

    const exportMutation = useMutation({
        mutationFn: async () => {
            const [freshSteps, systemPrompts, settings] = await Promise.all([
                adminAiOnboardingApi.listSteps(),
                adminAiOnboardingApi.getSystemPrompts(),
                adminSettingsApi.get(),
            ]);
            return buildAiOnboardingExport({ steps: freshSteps, systemPrompts, settings });
        },
        onSuccess: (payload) => {
            downloadAiOnboardingExport(payload);
            toast({
                title: t('admin.aiOnboarding.exportDone', { count: payload.steps.length }),
            });
        },
        onError: (err) => showError(err),
    });

    function showError(err: unknown) {
        toast({
            title: resolveApiErrorMessage(err, t),
            variant: 'destructive',
        });
    }

    return (
        <div className="space-y-6 p-4 lg:p-6">
            <AdminPageHeader
                title={t('admin.aiOnboarding.title')}
                description={t('admin.aiOnboarding.subtitle')}
            />

            <div className="flex flex-wrap items-center gap-2">
                <Button variant={tab === 'steps' ? 'default' : 'outline'} onClick={() => setTab('steps')}>
                    {t('admin.aiOnboarding.tabs.steps')}
                </Button>
                <Button
                    variant={tab === 'systemPrompts' ? 'default' : 'outline'}
                    onClick={() => setTab('systemPrompts')}
                >
                    {t('admin.aiOnboarding.tabs.systemPrompts')}
                </Button>
                <Button variant={tab === 'settings' ? 'default' : 'outline'} onClick={() => setTab('settings')}>
                    {t('admin.aiOnboarding.tabs.settings')}
                </Button>
            </div>

            {tab === 'steps' && (
                <>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            onClick={() => exportMutation.mutate()}
                            disabled={exportMutation.isPending || isLoading}
                        >
                            <Download className="h-4 w-4" />{' '}
                            {exportMutation.isPending
                                ? t('common.loading')
                                : t('admin.aiOnboarding.exportJson')}
                        </Button>
                    </div>

                    <Card>
                        <CardHeader>
                            <p className="text-sm text-muted-foreground">{t('admin.aiOnboarding.stepsHelp')}</p>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {isLoading && <Skeleton className="h-32 w-full" />}
                            {!isLoading &&
                                steps.map((step) => (
                                    <StepRow
                                        key={step.id}
                                        step={step}
                                        onEdit={() => setEditingStep(step)}
                                    />
                                ))}
                        </CardContent>
                    </Card>
                </>
            )}

            {tab === 'systemPrompts' && (
                <SystemPromptsSection showError={showError} placeholderGuide={placeholderGuide} />
            )}

            {tab === 'settings' && <OnboardingSettingsSection showError={showError} />}

            {editingStep !== null && (
                <StepEditorDialog
                    step={editingStep}
                    placeholderGuide={placeholderGuide}
                    onClose={() => setEditingStep(null)}
                    onSaved={(savedStep) => {
                        setEditingStep(null);
                        queryClient.setQueryData<AiOnboardingStep[]>(
                            ['admin-ai-onboarding-steps'],
                            (current) => {
                                if (!current) {
                                    return current;
                                }
                                return current.map((item) =>
                                    item.id === savedStep.id ? savedStep : item,
                                );
                            },
                        );
                        void invalidateSteps();
                    }}
                    onError={showError}
                />
            )}
        </div>
    );
}

interface StepRowProps {
    step: AiOnboardingStep;
    onEdit: () => void;
}

function StepRow({ step, onEdit }: StepRowProps) {
    const { t, i18n } = useTranslation();
    const usesAi = stepUsesAi(step.kind);
    const isTagCollection = step.kind === 'tag_collection';
    const displayTitle = stepDisplayTitle(step, i18n.language);

    return (
        <div className="flex flex-wrap items-center gap-3 rounded-lg border border-border bg-card p-3">
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm font-medium">{displayTitle}</span>
                    <span className="font-mono text-xs text-muted-foreground">{step.key}</span>
                    <Badge variant={step.enabled ? 'default' : 'secondary'}>{step.kind}</Badge>
                    {usesAi && (
                        <Badge variant="outline" title={t('admin.aiOnboarding.aiBadgeHelp')}>
                            {t('admin.aiOnboarding.aiBadge')}
                        </Badge>
                    )}
                    {isTagCollection && step.tag_types && step.tag_types.length > 0 && (
                        <Badge variant="outline">[{step.tag_types.join(', ')}]</Badge>
                    )}
                    {isTagCollection && step.assignment_type !== null && (
                        <Badge variant="outline">{step.assignment_type}</Badge>
                    )}
                    {!step.enabled && <Badge variant="destructive">{t('admin.aiOnboarding.disabled')}</Badge>}
                    {stepHasCustomCopy(step) && (
                        <Badge variant="outline">{t('admin.aiOnboarding.customCopyBadge')}</Badge>
                    )}
                </div>
                {step.hardcoded_messages && step.hardcoded_messages.length > 0 && (
                    <p className="mt-1 text-xs text-muted-foreground">
                        {t('admin.aiOnboarding.hardcodedMessages', { count: step.hardcoded_messages.length })}
                    </p>
                )}
            </div>
            <div className="flex flex-wrap gap-2">
                <Button variant="outline" size="sm" onClick={onEdit}>
                    {t('common.edit')}
                </Button>
            </div>
        </div>
    );
}

interface StepEditorDialogProps {
    step: AiOnboardingStep;
    placeholderGuide?: AiOnboardingPlaceholderGuide;
    onClose: () => void;
    onSaved: (savedStep: AiOnboardingStep) => void;
    onError: (err: unknown) => void;
}

function StepEditorDialog({ step, placeholderGuide, onClose, onSaved, onError }: StepEditorDialogProps) {
    const { t } = useTranslation();
    const { toast } = useToast();

    const [title, setTitle] = useState<Record<'fa' | 'en', string>>({
        fa: step.title?.fa ?? '',
        en: step.title?.en ?? '',
    });
    const [tagTypes, setTagTypes] = useState<TagType[]>(step.tag_types ?? []);
    const [assignmentType, setAssignmentType] = useState<TagAssignmentType | ''>(step.assignment_type ?? '');
    const [prompts, setPrompts] = useState<Record<string, Record<'fa' | 'en', string>>>(
        step.prompts ?? {},
    );
    const [hardcodedMessages, setHardcodedMessages] = useState<AiOnboardingHardcodedMessage[]>(
        step.hardcoded_messages ?? [],
    );
    const [autoAdvance, setAutoAdvance] = useState(step.extraction_config?.auto_advance ?? false);
    const [okQuickReply, setOkQuickReply] = useState(
        () => (step.extraction_config?.quick_replies ?? []).includes('ok'),
    );
    const [previewLocale, setPreviewLocale] = useState<'fa' | 'en'>('fa');
    const [previewField, setPreviewField] = useState(() => defaultPreviewField(step.kind));
    const [previewOutput, setPreviewOutput] = useState<AiOnboardingPreviewResponse | null>(null);
    const [previewLoading, setPreviewLoading] = useState(false);

    const effectiveKind = step.kind;
    const isTagCollection = effectiveKind === 'tag_collection';
    const isHardcodedMessage = effectiveKind === 'hardcoded_message';
    const stepCopyPlaceholders = placeholderGuide?.step_copy ?? [];
    const promptFields = Object.keys(step.prompts ?? {});
    const showCopyPrompts =
        (!isTagCollection && !isHardcodedMessage && promptFields.length > 0) || isTagCollection;
    const tagPromptFields = isTagCollection ? ['ask'] : promptFields;

    const saveMutation = useMutation({
        mutationFn: async () => {
            const existingExtraction = step.extraction_config ?? {};
            const payload: UpdateStepPayload = {
                title: {
                    fa: title.fa.trim(),
                    en: title.en.trim(),
                },
                ...(isTagCollection
                    ? {
                          tag_types: tagTypes.length > 0 ? tagTypes : null,
                          assignment_type: assignmentType === '' ? null : assignmentType,
                          tag_type: null,
                      }
                    : {}),
                prompts:
                    isTagCollection
                        ? (prompts.ask ? { ask: prompts.ask } : { ask: { fa: '', en: '' } })
                        : Object.keys(prompts).length > 0
                          ? prompts
                          : null,
                hardcoded_messages: hardcodedMessages.length > 0 ? hardcodedMessages : null,
                extraction_config: {
                    auto_advance: isHardcodedMessage ? autoAdvance : existingExtraction.auto_advance,
                    quick_replies: isHardcodedMessage
                        ? okQuickReply && !autoAdvance
                            ? ['ok']
                            : []
                        : existingExtraction.quick_replies,
                    candidate_count: existingExtraction.candidate_count,
                    min_required: isTagCollection
                        ? (existingExtraction.min_required ?? 1)
                        : existingExtraction.min_required,
                },
            };
            return adminAiOnboardingApi.updateStep(step.id, payload);
        },
        onSuccess: (savedStep) => {
            toast({ title: t('admin.aiOnboarding.saved') });
            onSaved(savedStep);
        },
        onError,
    });

    const runPreview = async () => {
        setPreviewLoading(true);
        setPreviewOutput(null);
        try {
            const res = await adminAiOnboardingApi.preview({
                step_key: step.key,
                locale: previewLocale,
                field: isTagCollection ? 'ask' : previewField,
                sample_display_name: previewLocale === 'fa' ? 'سارا' : 'Sara',
                sample_estimate: 250,
            });
            setPreviewOutput(res);
        } catch (err) {
            onError(err);
        } finally {
            setPreviewLoading(false);
        }
    };

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <h2 className="text-lg font-semibold">{t('admin.aiOnboarding.editStep')}</h2>
                </DialogHeader>
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="font-mono font-medium">{step.key}</span>
                        <Badge variant="secondary">{step.kind}</Badge>
                        {stepUsesAi(step.kind) && (
                            <Badge variant="outline">{t('admin.aiOnboarding.aiBadge')}</Badge>
                        )}
                    </div>

                    <div className="space-y-2 rounded-lg border border-border p-3">
                        <h3 className="text-sm font-semibold">{t('admin.aiOnboarding.fields.title')}</h3>
                        <p className="text-xs text-muted-foreground">
                            {t('admin.aiOnboarding.titleHelp')}
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label={t('admin.aiOnboarding.fields.titleFa')}>
                                <input
                                    className="h-10 w-full rounded-md border border-border bg-card px-3 text-sm"
                                    dir="rtl"
                                    value={title.fa}
                                    onChange={(e) =>
                                        setTitle((prev) => ({ ...prev, fa: e.target.value }))
                                    }
                                    maxLength={120}
                                    placeholder={step.key}
                                />
                            </Field>
                            <Field label={t('admin.aiOnboarding.fields.titleEn')}>
                                <input
                                    className="h-10 w-full rounded-md border border-border bg-card px-3 text-sm"
                                    dir="ltr"
                                    value={title.en}
                                    onChange={(e) =>
                                        setTitle((prev) => ({ ...prev, en: e.target.value }))
                                    }
                                    maxLength={120}
                                    placeholder={step.key}
                                />
                            </Field>
                        </div>
                    </div>

                    {isTagCollection && (
                        <div className="space-y-3 rounded-lg border border-border p-3">
                            <div>
                                <h3 className="text-sm font-semibold">{t('admin.aiOnboarding.tagTypesHeader')}</h3>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {t('admin.aiOnboarding.tagTypesHelp')}
                                </p>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {TAG_TYPES.map((tt) => (
                                        <label
                                            key={tt}
                                            className="flex cursor-pointer items-center gap-1.5 rounded-md border border-border px-2 py-1 text-xs"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={tagTypes.includes(tt)}
                                                onChange={(e) =>
                                                    setTagTypes((prev) =>
                                                        e.target.checked
                                                            ? [...prev, tt]
                                                            : prev.filter((item) => item !== tt),
                                                    )
                                                }
                                            />
                                            {tt}
                                        </label>
                                    ))}
                                </div>
                            </div>
                            <Field label={t('admin.aiOnboarding.fields.assignmentType')}>
                                <select
                                    className="h-10 rounded-md border border-border bg-card px-2 text-sm"
                                    value={assignmentType}
                                    onChange={(e) =>
                                        setAssignmentType(e.target.value as TagAssignmentType | '')
                                    }
                                >
                                    <option value="">—</option>
                                    <option value="Self">Self</option>
                                    <option value="Desired">Desired</option>
                                </select>
                            </Field>
                        </div>
                    )}

                    {showCopyPrompts && (
                        <div className="space-y-3">
                            <h3 className="text-sm font-semibold">{t('admin.aiOnboarding.promptsHeader')}</h3>
                            {isTagCollection && (
                                <p className="text-xs text-muted-foreground">
                                    {t('admin.aiOnboarding.askPromptHelp')}
                                </p>
                            )}
                            {tagPromptFields.map((field) => (
                                <div key={field} className="space-y-2 rounded-lg border border-border p-3">
                                    <p className="font-mono text-xs">{field}</p>
                                    <LocaleTemplateField
                                        value={prompts[field] ?? { fa: '', en: '' }}
                                        onChange={(next) =>
                                            setPrompts((prev) => ({
                                                ...prev,
                                                [field]: next,
                                            }))
                                        }
                                        variables={stepCopyPlaceholders.map((p) => p.key)}
                                        placeholders={stepCopyPlaceholders}
                                        guideTitle={field}
                                        plain={isTagCollection}
                                        minHeight={isTagCollection ? '6rem' : undefined}
                                    />
                                </div>
                            ))}
                        </div>
                    )}

                    {isHardcodedMessage && (
                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold">{t('admin.aiOnboarding.hardcodedHeader')}</h3>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setHardcodedMessages((prev) => [
                                            ...prev,
                                            { content_fa: '', content_en: '' },
                                        ])
                                    }
                                >
                                    <Plus className="h-4 w-4" /> {t('common.add')}
                                </Button>
                            </div>
                            {hardcodedMessages.map((msg, i) => (
                                <div key={i} className="space-y-2 rounded-lg border border-border p-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs text-muted-foreground">#{i + 1}</span>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            onClick={() =>
                                                setHardcodedMessages((prev) =>
                                                    prev.filter((_, idx) => idx !== i),
                                                )
                                            }
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </div>
                                    <LocaleTemplateField
                                        value={{
                                            fa: msg.content_fa ?? '',
                                            en: msg.content_en ?? '',
                                        }}
                                        onChange={(next) => {
                                            setHardcodedMessages((prev) => {
                                                const copy = [...prev];
                                                copy[i] = {
                                                    ...copy[i],
                                                    content_fa: next.fa,
                                                    content_en: next.en,
                                                };
                                                return copy;
                                            });
                                        }}
                                        plain
                                        minHeight="5rem"
                                    />
                                </div>
                            ))}
                            <div className="space-y-2 rounded-lg border border-dashed border-border p-3">
                                <Field label={t('admin.aiOnboarding.fields.autoAdvance')}>
                                    <Switch checked={autoAdvance} onCheckedChange={setAutoAdvance} />
                                </Field>
                                <Field label={t('admin.aiOnboarding.fields.okQuickReply')}>
                                    <Switch
                                        checked={okQuickReply}
                                        onCheckedChange={setOkQuickReply}
                                        disabled={autoAdvance}
                                    />
                                </Field>
                            </div>
                        </div>
                    )}

                    {(showCopyPrompts || isTagCollection) && (
                        <div className="space-y-2 rounded-lg border border-dashed border-border p-3">
                            <h3 className="text-sm font-semibold">{t('admin.aiOnboarding.previewHeader')}</h3>
                            <p className="text-xs text-muted-foreground">
                                {t('admin.aiOnboarding.previewCopyHelp')}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <select
                                    className="h-10 rounded-md border border-border bg-card px-2 text-sm"
                                    value={previewLocale}
                                    onChange={(e) => setPreviewLocale(e.target.value as 'fa' | 'en')}
                                >
                                    <option value="fa">fa</option>
                                    <option value="en">en</option>
                                </select>
                                {!isTagCollection && showCopyPrompts && (
                                    <select
                                        className="h-10 rounded-md border border-border bg-card px-2 text-sm"
                                        value={previewField}
                                        onChange={(e) => setPreviewField(e.target.value)}
                                    >
                                        {promptFields.map((field) => (
                                            <option key={field} value={field}>
                                                {field}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                <Button
                                    variant="outline"
                                    onClick={() => void runPreview()}
                                    disabled={previewLoading}
                                >
                                    <Sparkles className="h-4 w-4" />{' '}
                                    {previewLoading ? t('common.loading') : t('admin.aiOnboarding.runPreview')}
                                </Button>
                            </div>
                            {previewOutput && (
                                <div className="rounded-md bg-muted p-3 text-sm" dir="auto">
                                    <p className="mb-1 text-xs font-medium text-muted-foreground">
                                        {t('admin.aiOnboarding.previewRenderedCopy')}
                                    </p>
                                    <p className="whitespace-pre-wrap">
                                        {previewOutput.rendered || t('admin.aiOnboarding.previewEmpty')}
                                    </p>
                                </div>
                            )}
                        </div>
                    )}
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button onClick={() => saveMutation.mutate()} disabled={saveMutation.isPending}>
                        <Save className="h-4 w-4" /> {t('common.save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

interface SystemPromptsSectionProps {
    showError: (err: unknown) => void;
    placeholderGuide?: AiOnboardingPlaceholderGuide;
}

function SystemPromptsSection({ showError, placeholderGuide }: SystemPromptsSectionProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [drafts, setDrafts] = useState<Partial<Record<AiOnboardingSystemPromptType, string>>>({});

    const { data, isLoading } = useQuery({
        queryKey: ['admin-ai-onboarding-system-prompts'],
        queryFn: adminAiOnboardingApi.getSystemPrompts,
    });

    const updateMutation = useMutation({
        mutationFn: adminAiOnboardingApi.updateSystemPrompts,
        onSuccess: () => {
            toast({ title: t('admin.aiOnboarding.systemPromptsSaved') });
            setDrafts({});
            void queryClient.invalidateQueries({ queryKey: ['admin-ai-onboarding-system-prompts'] });
        },
        onError: showError,
    });

    if (isLoading || !data) {
        return <Skeleton className="h-64 w-full" />;
    }

    return (
        <div className="space-y-4">
            <div className="flex justify-end">
                <PlaceholderGuideButton
                    placeholders={SYSTEM_PROMPT_TYPES.flatMap(
                        (type) => placeholderGuide?.system_prompts[type] ?? [],
                    )}
                    title={t('admin.aiOnboarding.tabs.systemPrompts')}
                />
            </div>
            {SYSTEM_PROMPT_TYPES.map((type) => {
                const entry = data[type];
                if (!entry) {
                    return null;
                }
                const draft = drafts[type];
                const value = draft ?? entry.value ?? entry.default ?? '';
                const variables = entry.placeholders.map((p) => p.key);
                return (
                    <Card key={type}>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="text-base font-semibold">
                                    {t(`admin.aiOnboarding.systemPromptTypes.${type}`, { defaultValue: type })}
                                </h3>
                                <Badge variant={entry.is_default ? 'secondary' : 'default'}>
                                    {entry.is_default
                                        ? t('admin.aiOnboarding.usingDefault')
                                        : t('admin.aiOnboarding.usingCustom')}
                                </Badge>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <PromptTemplateEditor
                                value={value}
                                onChange={(next) => setDrafts((prev) => ({ ...prev, [type]: next }))}
                                variables={variables}
                                minHeight="16rem"
                            />
                            <div className="flex flex-wrap gap-2">
                                <PlaceholderGuideButton placeholders={entry.placeholders} title={type} />
                                <Button
                                    onClick={() =>
                                        updateMutation.mutate({
                                            [type]: drafts[type] ?? entry.value ?? entry.default ?? null,
                                        })
                                    }
                                    disabled={updateMutation.isPending}
                                >
                                    <Save className="h-4 w-4" /> {t('common.save')}
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => updateMutation.mutate({ [type]: null })}
                                    disabled={updateMutation.isPending}
                                >
                                    <RotateCcw className="h-4 w-4" /> {t('common.reset')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                );
            })}
        </div>
    );
}

interface OnboardingSettingsSectionProps {
    showError: (err: unknown) => void;
}

function OnboardingSettingsSection({ showError }: OnboardingSettingsSectionProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();

    const { data: settings, isLoading } = useQuery({
        queryKey: ['admin-settings'],
        queryFn: adminSettingsApi.get,
    });

    const [photoSkippableDraft, setPhotoSkippableDraft] = useState<boolean | null>(null);
    const [photoAnalysisDraft, setPhotoAnalysisDraft] = useState<boolean | null>(null);
    const [geocodingEnabledDraft, setGeocodingEnabledDraft] = useState<boolean | null>(null);
    const [geocodingDebugDraft, setGeocodingDebugDraft] = useState<boolean | null>(null);

    const saveMutation = useMutation({
        mutationFn: (values: {
            photoSkippable: boolean;
            photoAnalysisEnabled: boolean;
            geocodingEnabled: boolean;
            geocodingDebug: boolean;
        }) =>
            adminSettingsApi.update({
                onboarding: {
                    ai_onboarding_photo_skippable: values.photoSkippable,
                    ai_onboarding_photo_analysis_enabled: values.photoAnalysisEnabled,
                    location_geocoding_enabled: values.geocodingEnabled,
                    location_geocoding_debug: values.geocodingDebug,
                },
            }),
        onSuccess: (updated) => {
            toast({ title: t('admin.aiOnboarding.settingsSaved') });
            setPhotoSkippableDraft(null);
            setPhotoAnalysisDraft(null);
            setGeocodingEnabledDraft(null);
            setGeocodingDebugDraft(null);
            queryClient.setQueryData(['admin-settings'], updated);
        },
        onError: showError,
    });

    if (isLoading || !settings) {
        return <Skeleton className="h-32 w-full" />;
    }

    const photoSkippable =
        photoSkippableDraft ?? settings.onboarding.ai_onboarding_photo_skippable === true;
    const photoAnalysisEnabled =
        photoAnalysisDraft ?? settings.onboarding.ai_onboarding_photo_analysis_enabled !== false;
    const geocodingEnabled =
        geocodingEnabledDraft ?? settings.onboarding.location_geocoding_enabled !== false;
    const geocodingDebug =
        geocodingDebugDraft ?? settings.onboarding.location_geocoding_debug === true;

    return (
        <Card>
            <CardHeader>
                <p className="text-sm text-muted-foreground">{t('admin.aiOnboarding.settingsHelp')}</p>
            </CardHeader>
            <CardContent className="space-y-4">
                <Field label={t('admin.aiOnboarding.photoSkippable')}>
                    <Switch checked={photoSkippable} onCheckedChange={setPhotoSkippableDraft} />
                </Field>
                <Field
                    label={t('admin.aiOnboarding.photoAnalysisEnabled')}
                    hint={t('admin.aiOnboarding.photoAnalysisEnabledHint')}
                >
                    <Switch checked={photoAnalysisEnabled} onCheckedChange={setPhotoAnalysisDraft} />
                </Field>
                <Field
                    label={t('admin.aiOnboarding.locationGeocodingEnabled')}
                    hint={t('admin.aiOnboarding.locationGeocodingEnabledHint')}
                >
                    <Switch checked={geocodingEnabled} onCheckedChange={setGeocodingEnabledDraft} />
                </Field>
                <Field
                    label={t('admin.aiOnboarding.locationGeocodingDebug')}
                    hint={t('admin.aiOnboarding.locationGeocodingDebugHint')}
                >
                    <Switch checked={geocodingDebug} onCheckedChange={setGeocodingDebugDraft} />
                </Field>
                <Button
                    onClick={() =>
                        saveMutation.mutate({
                            photoSkippable,
                            photoAnalysisEnabled,
                            geocodingEnabled,
                            geocodingDebug,
                        })
                    }
                    disabled={saveMutation.isPending}
                >
                    <Save className="h-4 w-4" /> {t('common.save')}
                </Button>
            </CardContent>
        </Card>
    );
}

function Field({ label, hint, children }: { label: string; hint?: string; children: React.ReactNode }) {
    return (
        <label className="flex flex-col gap-1 text-sm">
            <span className="text-xs font-medium text-muted-foreground">{label}</span>
            {hint !== undefined && hint !== '' && (
                <span className="text-xs text-muted-foreground">{hint}</span>
            )}
            {children}
        </label>
    );
}
