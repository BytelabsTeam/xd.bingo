import { useEffect, useMemo, useState } from 'react';
import { Loader2, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import {
    accountDeletionApi,
    type AccountDeletionAnswerPayload,
    type AccountDeletionQuestion,
} from '@/api/accountDeletion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';

type AnswerState = Record<
    number,
    { option_ids: number[]; free_text: string; scale_value: number | null }
>;

function emptyAnswers(questions: AccountDeletionQuestion[]): AnswerState {
    const state: AnswerState = {};
    for (const q of questions) {
        state[q.id] = { option_ids: [], free_text: '', scale_value: null };
    }
    return state;
}

function isQuestionComplete(q: AccountDeletionQuestion, answer: AnswerState[number]): boolean {
    switch (q.type) {
        case 'SingleChoice':
            return answer.option_ids.length === 1;
        case 'MultiChoice':
            return answer.option_ids.length >= 1;
        case 'FreeText':
            return answer.free_text.trim().length > 0;
        case 'Scale':
            return answer.scale_value !== null;
        default:
            return false;
    }
}

export function DeleteAccountSection() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const { logout } = useAuth();
    const [open, setOpen] = useState(false);
    const [confirmation, setConfirmation] = useState('');
    const [answers, setAnswers] = useState<AnswerState>({});
    const [submitting, setSubmitting] = useState(false);

    const { data, isLoading, refetch, isFetching, isError, error } = useQuery({
        queryKey: ['account-deletion-survey'],
        queryFn: accountDeletionApi.survey,
        enabled: open,
        retry: 1,
    });

    useEffect(() => {
        if (data?.questions) {
            setAnswers(emptyAnswers(data.questions));
            setConfirmation('');
        }
    }, [data]);

    const phrase = data?.confirmation_phrase ?? 'حذف';
    const questions = data?.questions ?? [];

    const surveyComplete = useMemo(() => {
        if (questions.length === 0) return false;
        return questions.every((q) => isQuestionComplete(q, answers[q.id] ?? emptyAnswers([q])[q.id]));
    }, [questions, answers]);

    const confirmationOk = confirmation.trim() === phrase;
    const canSubmit = surveyComplete && confirmationOk && !submitting;

    const toggleOption = (question: AccountDeletionQuestion, optionId: number) => {
        setAnswers((current) => {
            const prev = current[question.id] ?? { option_ids: [], free_text: '', scale_value: null };
            if (question.type === 'SingleChoice') {
                return {
                    ...current,
                    [question.id]: { ...prev, option_ids: [optionId] },
                };
            }
            const exists = prev.option_ids.includes(optionId);
            return {
                ...current,
                [question.id]: {
                    ...prev,
                    option_ids: exists
                        ? prev.option_ids.filter((id) => id !== optionId)
                        : [...prev.option_ids, optionId],
                },
            };
        });
    };

    const handleSubmit = async () => {
        if (!canSubmit) return;
        setSubmitting(true);
        try {
            const payloadAnswers: AccountDeletionAnswerPayload[] = questions.map((q) => {
                const a = answers[q.id];
                if (q.type === 'FreeText') {
                    return { question_id: q.id, free_text: a.free_text.trim() };
                }
                if (q.type === 'Scale') {
                    return { question_id: q.id, scale_value: a.scale_value };
                }
                return { question_id: q.id, option_ids: a.option_ids };
            });

            await accountDeletionApi.delete({
                confirmation: confirmation.trim(),
                answers: payloadAnswers,
            });

            toast({ title: t('settings.deleteAccount.deleted') });
            await logout();
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <section className="space-y-3 border-t border-destructive/20 pt-8">
            <h2 className="flex items-center gap-2 font-semibold text-destructive">
                <Trash2 className="h-4 w-4" />
                {t('settings.deleteAccount.title')}
            </h2>
            <p className="text-sm text-muted-foreground">{t('settings.deleteAccount.hint')}</p>

            {!open ? (
                <Button variant="destructive" onClick={() => setOpen(true)}>
                    {t('settings.deleteAccount.start')}
                </Button>
            ) : (
                <div className="space-y-6">
                    {isLoading || isFetching ? (
                        <Skeleton className="h-40 w-full" />
                    ) : isError ? (
                        <div className="space-y-2">
                            <p className="text-sm text-destructive">
                                {resolveApiErrorMessage(error, t)}
                            </p>
                            <Button variant="outline" size="sm" onClick={() => void refetch()}>
                                {t('common.retry')}
                            </Button>
                        </div>
                    ) : questions.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('settings.deleteAccount.noQuestions')}
                        </p>
                    ) : (
                        questions.map((q) => {
                            const answer = answers[q.id] ?? {
                                option_ids: [],
                                free_text: '',
                                scale_value: null,
                            };
                            const min = q.scale_min ?? 1;
                            const max = q.scale_max ?? 5;

                            return (
                                <div key={q.id} className="space-y-2">
                                    <p className="text-sm font-medium">{q.prompt_fa}</p>

                                    {(q.type === 'SingleChoice' || q.type === 'MultiChoice') && (
                                        <div className="flex flex-col gap-2">
                                            {q.options.map((option) => {
                                                const selected = answer.option_ids.includes(option.id);
                                                return (
                                                    <button
                                                        key={option.id}
                                                        type="button"
                                                        onClick={() => toggleOption(q, option.id)}
                                                        className={cn(
                                                            'rounded-lg border px-3 py-2 text-start text-sm transition-colors',
                                                            selected
                                                                ? 'border-destructive bg-destructive/10'
                                                                : 'border-border hover:bg-muted/50',
                                                        )}
                                                    >
                                                        {option.label_fa}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    )}

                                    {q.type === 'FreeText' && (
                                        <textarea
                                            className="min-h-24 w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                            value={answer.free_text}
                                            onChange={(e) =>
                                                setAnswers((current) => ({
                                                    ...current,
                                                    [q.id]: {
                                                        ...answer,
                                                        free_text: e.target.value,
                                                    },
                                                }))
                                            }
                                            placeholder={t('settings.deleteAccount.freeTextPlaceholder')}
                                            maxLength={1000}
                                        />
                                    )}

                                    {q.type === 'Scale' && (
                                        <div className="flex flex-wrap gap-2">
                                            {Array.from({ length: max - min + 1 }, (_, i) => min + i).map(
                                                (value) => (
                                                    <Button
                                                        key={value}
                                                        type="button"
                                                        size="sm"
                                                        variant={
                                                            answer.scale_value === value
                                                                ? 'default'
                                                                : 'outline'
                                                        }
                                                        onClick={() =>
                                                            setAnswers((current) => ({
                                                                ...current,
                                                                [q.id]: {
                                                                    ...answer,
                                                                    scale_value: value,
                                                                },
                                                            }))
                                                        }
                                                    >
                                                        {value}
                                                    </Button>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </div>
                            );
                        })
                    )}

                    <div className="space-y-2">
                        <p className="text-sm font-medium">
                            {t('settings.deleteAccount.confirmLabel', { phrase })}
                        </p>
                        <Input
                            value={confirmation}
                            onChange={(e) => setConfirmation(e.target.value)}
                            placeholder={phrase}
                            autoComplete="off"
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            onClick={() => {
                                setOpen(false);
                                setConfirmation('');
                            }}
                            disabled={submitting}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={!canSubmit}
                            onClick={() => void handleSubmit()}
                        >
                            {submitting ? (
                                <Loader2 className="h-4 w-4 animate-spin" />
                            ) : (
                                t('settings.deleteAccount.confirm')
                            )}
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => void refetch()}
                            disabled={submitting}
                        >
                            {t('common.retry')}
                        </Button>
                    </div>
                </div>
            )}
        </section>
    );
}
