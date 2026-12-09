import { useMemo, useState } from 'react';
import { ArrowDown, ArrowUp, Pencil, Plus, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
    adminAccountDeletionApi,
    type AdminAccountDeletionOption,
    type AdminAccountDeletionQuestion,
    type AdminAccountDeletionQuestionPayload,
} from '@/api/admin/accountDeletion';
import type { AccountDeletionQuestionType } from '@/api/accountDeletion';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { ConfirmSheet } from '@/components/ui/confirm-sheet';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

interface FormState {
    prompt_fa: string;
    type: AccountDeletionQuestionType;
    sort_order: string;
    is_active: boolean;
    scale_min: string;
    scale_max: string;
    options: AdminAccountDeletionOption[];
}

const emptyForm = (): FormState => ({
    prompt_fa: '',
    type: 'SingleChoice',
    sort_order: '0',
    is_active: true,
    scale_min: '1',
    scale_max: '5',
    options: [
        { label_fa: '', sort_order: 0, is_active: true },
        { label_fa: '', sort_order: 1, is_active: true },
    ],
});

const TYPES: AccountDeletionQuestionType[] = [
    'SingleChoice',
    'MultiChoice',
    'FreeText',
    'Scale',
];

export function AdminAccountDeletionQuestionsPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [editing, setEditing] = useState<AdminAccountDeletionQuestion | null>(null);
    const [form, setForm] = useState<FormState>(emptyForm);
    const [submitting, setSubmitting] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<AdminAccountDeletionQuestion | null>(null);
    const [deleting, setDeleting] = useState(false);

    const { data, isLoading } = useQuery({
        queryKey: ['admin-account-deletion-questions'],
        queryFn: adminAccountDeletionApi.listQuestions,
    });

    const questions = useMemo(() => data?.data ?? [], [data]);

    const resetForm = () => {
        setEditing(null);
        setForm(emptyForm());
    };

    const startEdit = (question: AdminAccountDeletionQuestion) => {
        setEditing(question);
        setForm({
            prompt_fa: question.prompt_fa,
            type: question.type,
            sort_order: String(question.sort_order),
            is_active: question.is_active,
            scale_min: String(question.scale_min ?? 1),
            scale_max: String(question.scale_max ?? 5),
            options:
                question.options.length > 0
                    ? question.options.map((o) => ({ ...o }))
                    : emptyForm().options,
        });
    };

    const requiresOptions = form.type === 'SingleChoice' || form.type === 'MultiChoice';

    const buildPayload = (): AdminAccountDeletionQuestionPayload => {
        const payload: AdminAccountDeletionQuestionPayload = {
            prompt_fa: form.prompt_fa.trim(),
            type: form.type,
            sort_order: Number(form.sort_order) || 0,
            is_active: form.is_active,
        };
        if (form.type === 'Scale') {
            payload.scale_min = Number(form.scale_min) || 1;
            payload.scale_max = Number(form.scale_max) || 5;
        }
        if (requiresOptions) {
            payload.options = form.options
                .filter((o) => o.label_fa.trim() !== '')
                .map((o, index) => ({
                    id: o.id,
                    label_fa: o.label_fa.trim(),
                    sort_order: o.sort_order ?? index,
                    is_active: o.is_active,
                }));
        }
        return payload;
    };

    const handleSubmit = async () => {
        setSubmitting(true);
        try {
            const payload = buildPayload();
            if (editing) {
                await adminAccountDeletionApi.updateQuestion(editing.id, payload);
                toast({ title: t('admin.accountDeletion.saved') });
            } else {
                await adminAccountDeletionApi.createQuestion(payload);
                toast({ title: t('admin.accountDeletion.created') });
            }
            resetForm();
            void queryClient.invalidateQueries({ queryKey: ['admin-account-deletion-questions'] });
        } catch (err) {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        } finally {
            setSubmitting(false);
        }
    };

    const handleDelete = async () => {
        if (!deleteTarget) return;
        setDeleting(true);
        try {
            await adminAccountDeletionApi.deleteQuestion(deleteTarget.id);
            toast({ title: t('admin.accountDeletion.deleted') });
            if (editing?.id === deleteTarget.id) resetForm();
            setDeleteTarget(null);
            void queryClient.invalidateQueries({ queryKey: ['admin-account-deletion-questions'] });
        } catch (err) {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        } finally {
            setDeleting(false);
        }
    };

    const move = async (question: AdminAccountDeletionQuestion, direction: -1 | 1) => {
        const index = questions.findIndex((q) => q.id === question.id);
        const swapIndex = index + direction;
        if (index < 0 || swapIndex < 0 || swapIndex >= questions.length) return;

        const next = [...questions];
        const tmp = next[index];
        next[index] = next[swapIndex];
        next[swapIndex] = tmp;

        try {
            await adminAccountDeletionApi.reorderQuestions(
                next.map((q, i) => ({ id: q.id, sort_order: i })),
            );
            void queryClient.invalidateQueries({ queryKey: ['admin-account-deletion-questions'] });
        } catch (err) {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        }
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.accountDeletion.questionsTitle')}
                description={t('admin.accountDeletion.questionsDescription')}
            />

            <Card className="mb-6">
                <CardHeader>
                    <h3 className="font-semibold">
                        {editing
                            ? t('admin.accountDeletion.editQuestion')
                            : t('admin.accountDeletion.createQuestion')}
                    </h3>
                </CardHeader>
                <CardContent className="space-y-3">
                    <Input
                        value={form.prompt_fa}
                        onChange={(e) => setForm((f) => ({ ...f, prompt_fa: e.target.value }))}
                        placeholder={t('admin.accountDeletion.promptPlaceholder')}
                    />
                    <div className="grid gap-3 sm:grid-cols-3">
                        <select
                            className="rounded-md border px-3 py-2 text-sm"
                            value={form.type}
                            onChange={(e) =>
                                setForm((f) => ({
                                    ...f,
                                    type: e.target.value as AccountDeletionQuestionType,
                                }))
                            }
                        >
                            {TYPES.map((type) => (
                                <option key={type} value={type}>
                                    {t(`admin.accountDeletion.types.${type}`)}
                                </option>
                            ))}
                        </select>
                        <Input
                            type="number"
                            value={form.sort_order}
                            onChange={(e) => setForm((f) => ({ ...f, sort_order: e.target.value }))}
                            placeholder={t('admin.accountDeletion.sortOrder')}
                        />
                        <div className="flex items-center gap-2">
                            <Switch
                                checked={form.is_active}
                                onCheckedChange={(checked) =>
                                    setForm((f) => ({ ...f, is_active: checked }))
                                }
                            />
                            <span className="text-sm">{t('admin.accountDeletion.active')}</span>
                        </div>
                    </div>

                    {form.type === 'Scale' && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Input
                                type="number"
                                value={form.scale_min}
                                onChange={(e) => setForm((f) => ({ ...f, scale_min: e.target.value }))}
                                placeholder="min"
                            />
                            <Input
                                type="number"
                                value={form.scale_max}
                                onChange={(e) => setForm((f) => ({ ...f, scale_max: e.target.value }))}
                                placeholder="max"
                            />
                        </div>
                    )}

                    {requiresOptions && (
                        <div className="space-y-2">
                            <p className="text-sm font-medium">{t('admin.accountDeletion.options')}</p>
                            {form.options.map((option, index) => (
                                <div key={index} className="flex gap-2">
                                    <Input
                                        value={option.label_fa}
                                        onChange={(e) =>
                                            setForm((f) => {
                                                const options = [...f.options];
                                                options[index] = {
                                                    ...options[index],
                                                    label_fa: e.target.value,
                                                };
                                                return { ...f, options };
                                            })
                                        }
                                        placeholder={t('admin.accountDeletion.optionPlaceholder')}
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        onClick={() =>
                                            setForm((f) => ({
                                                ...f,
                                                options: f.options.filter((_, i) => i !== index),
                                            }))
                                        }
                                        disabled={form.options.length <= 2}
                                    >
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </div>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setForm((f) => ({
                                        ...f,
                                        options: [
                                            ...f.options,
                                            {
                                                label_fa: '',
                                                sort_order: f.options.length,
                                                is_active: true,
                                            },
                                        ],
                                    }))
                                }
                            >
                                <Plus className="h-4 w-4" />
                                {t('admin.accountDeletion.addOption')}
                            </Button>
                        </div>
                    )}

                    <div className="flex gap-2">
                        <Button onClick={() => void handleSubmit()} disabled={submitting}>
                            {editing ? t('common.save') : t('admin.accountDeletion.create')}
                        </Button>
                        {editing && (
                            <Button variant="outline" onClick={resetForm}>
                                {t('common.cancel')}
                            </Button>
                        )}
                    </div>
                </CardContent>
            </Card>

            {isLoading ? (
                <Skeleton className="h-40 w-full" />
            ) : questions.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('admin.accountDeletion.empty')}</p>
            ) : (
                <div className="space-y-3">
                    {questions.map((question, index) => (
                        <Card key={question.id}>
                            <CardContent className="flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-medium">{question.prompt_fa}</p>
                                        <Badge variant="outline">
                                            {t(`admin.accountDeletion.types.${question.type}`)}
                                        </Badge>
                                        {!question.is_active && (
                                            <Badge variant="secondary">
                                                {t('admin.accountDeletion.inactive')}
                                            </Badge>
                                        )}
                                    </div>
                                    {question.options.length > 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            {question.options.map((o) => o.label_fa).join(' · ')}
                                        </p>
                                    )}
                                    {question.type === 'Scale' && (
                                        <p className="text-xs text-muted-foreground">
                                            {question.scale_min}–{question.scale_max}
                                        </p>
                                    )}
                                </div>
                                <div className="flex gap-1">
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        disabled={index === 0}
                                        onClick={() => void move(question, -1)}
                                    >
                                        <ArrowUp className="h-4 w-4" />
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        disabled={index === questions.length - 1}
                                        onClick={() => void move(question, 1)}
                                    >
                                        <ArrowDown className="h-4 w-4" />
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        onClick={() => startEdit(question)}
                                    >
                                        <Pencil className="h-4 w-4" />
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        onClick={() => setDeleteTarget(question)}
                                    >
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}

            <ConfirmSheet
                open={!!deleteTarget}
                onOpenChange={(open) => {
                    if (!open) setDeleteTarget(null);
                }}
                title={t('admin.accountDeletion.confirmDeleteTitle')}
                description={t('admin.accountDeletion.confirmDeleteDescription')}
                confirmLabel={t('common.delete')}
                cancelLabel={t('common.cancel')}
                confirming={deleting}
                destructive
                onConfirm={() => void handleDelete()}
            />
        </div>
    );
}
