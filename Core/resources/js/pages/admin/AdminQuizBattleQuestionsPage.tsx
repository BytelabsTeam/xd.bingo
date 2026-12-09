import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { adminQuizBattleApi, type AdminQuizBattleQuestion } from '@/api/admin/quizBattle';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

function unwrapList<T>(response: unknown): T[] {
    if (Array.isArray(response)) return response as T[];
    if (response && typeof response === 'object' && 'data' in response) {
        const data = (response as { data: unknown }).data;
        if (Array.isArray(data)) return data as T[];
        if (data && typeof data === 'object' && 'data' in (data as object)) {
            return ((data as { data: T[] }).data ?? []) as T[];
        }
    }
    return [];
}

export function AdminQuizBattleQuestionsPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [search, setSearch] = useState('');
    const [importText, setImportText] = useState('');
    const [categoryId, setCategoryId] = useState<number | ''>('');

    const { data: categoriesRaw, isLoading: catsLoading } = useQuery({
        queryKey: ['admin-quiz-battle-categories'],
        queryFn: adminQuizBattleApi.categories,
    });

    const { data: questionsRaw, isLoading: questionsLoading } = useQuery({
        queryKey: ['admin-quiz-battle-questions', categoryId, search],
        queryFn: () =>
            adminQuizBattleApi.questions({
                category_id: categoryId === '' ? undefined : categoryId,
                search: search || undefined,
            }),
    });

    const { data: feedbackRaw } = useQuery({
        queryKey: ['admin-quiz-battle-feedback'],
        queryFn: () => adminQuizBattleApi.feedback(),
    });

    const categories = unwrapList<{ id: number; title_fa: string; slug: string }>(categoriesRaw);
    const questions = unwrapList<AdminQuizBattleQuestion>(questionsRaw);
    const feedback = unwrapList<{ question_id: number; vote: string; votes_count: number }>(
        feedbackRaw,
    );

    const feedbackByQuestion = useMemo(() => {
        const map = new Map<number, string>();
        for (const row of feedback) {
            const prev = map.get(row.question_id) ?? '';
            map.set(row.question_id, `${prev}${row.vote}:${row.votes_count} `);
        }
        return map;
    }, [feedback]);

    const handleImport = async () => {
        try {
            const rows = JSON.parse(importText) as Record<string, unknown>[];
            const result = await adminQuizBattleApi.import(rows);
            toast({
                title: t('admin.quizBattle.imported', {
                    count: (result as { data?: { imported?: number } })?.data?.imported ?? 0,
                }),
            });
            void queryClient.invalidateQueries({ queryKey: ['admin-quiz-battle-questions'] });
        } catch (err) {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        }
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.quizBattle.title')}
                description={t('admin.quizBattle.description')}
            />

            <div className="mb-4 grid gap-3 sm:grid-cols-3">
                <Input
                    placeholder={t('admin.quizBattle.search')}
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <select
                    className="rounded-md border px-3 py-2 text-sm"
                    value={categoryId}
                    onChange={(e) =>
                        setCategoryId(e.target.value ? Number(e.target.value) : '')
                    }
                >
                    <option value="">{t('admin.quizBattle.allCategories')}</option>
                    {categories.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.title_fa}
                        </option>
                    ))}
                </select>
            </div>

            <Card className="mb-6">
                <CardHeader>
                    <h3 className="font-semibold">{t('admin.quizBattle.bulkImport')}</h3>
                </CardHeader>
                <CardContent className="space-y-3">
                    <textarea
                        className="min-h-28 w-full rounded-md border p-3 font-mono text-xs"
                        value={importText}
                        onChange={(e) => setImportText(e.target.value)}
                        placeholder='[{"category_slug":"geography","prompt_fa":"...","options":{"a":"...","b":"...","c":"...","d":"..."},"correct_option_key":"a"}]'
                    />
                    <Button onClick={() => void handleImport()}>{t('admin.quizBattle.import')}</Button>
                </CardContent>
            </Card>

            {catsLoading || questionsLoading ? (
                <Skeleton className="h-40 w-full" />
            ) : (
                <div className="space-y-3">
                    {questions.map((q) => (
                        <Card key={q.id}>
                            <CardContent className="space-y-1 p-4">
                                <p className="font-medium">{q.prompt_fa}</p>
                                <p className="text-xs text-muted-foreground">
                                    {q.category?.title_fa} · {q.correct_option_key}
                                </p>
                                {feedbackByQuestion.get(q.id) ? (
                                    <p className="text-xs text-brand">
                                        {t('admin.quizBattle.feedback')}: {feedbackByQuestion.get(q.id)}
                                    </p>
                                ) : null}
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}
        </div>
    );
}
