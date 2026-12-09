import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Trash2 } from 'lucide-react';
import { adminTruthOrDareApi } from '@/api/admin/truthOrDare';
import {
    AdminDataTable,
    AdminEmptyState,
    AdminTableBody,
    AdminTableCell,
    AdminTableHead,
    AdminTableHeaderCell,
    AdminTableRow,
} from '@/components/admin/AdminDataTable';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminPagination } from '@/components/admin/AdminPagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { AdminTruthOrDareQuestion } from '@/types/admin';

export function AdminTruthOrDareQuestionsPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();

    const [page, setPage] = useState(1);
    const [categoryId, setCategoryId] = useState<string>('all');
    const [search, setSearch] = useState('');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<AdminTruthOrDareQuestion | null>(null);
    const [formCategoryId, setFormCategoryId] = useState('');
    const [contentEn, setContentEn] = useState('');
    const [contentFa, setContentFa] = useState('');
    const [isActive, setIsActive] = useState(true);
    const [submitting, setSubmitting] = useState(false);

    const { data: categories = [], isLoading: categoriesLoading } = useQuery({
        queryKey: ['admin-truth-or-dare-categories'],
        queryFn: adminTruthOrDareApi.categories,
    });

    const { data, isLoading, refetch } = useQuery({
        queryKey: ['admin-truth-or-dare-questions', page, categoryId, search],
        queryFn: () =>
            adminTruthOrDareApi.questions({
                page,
                ...(categoryId !== 'all' ? { category_id: Number(categoryId) } : {}),
                ...(search ? { search } : {}),
            }),
    });

    const categoryLabel = useMemo(() => {
        const map = new Map(categories.map((category) => [String(category.id), category]));
        return (id: number) => {
            const row = map.get(String(id));
            return row ? `${row.name_en} / ${row.name_fa}` : String(id);
        };
    }, [categories]);

    const openCreate = () => {
        setEditing(null);
        setFormCategoryId(categories[0] ? String(categories[0].id) : '');
        setContentEn('');
        setContentFa('');
        setIsActive(true);
        setDialogOpen(true);
    };

    const openEdit = (question: AdminTruthOrDareQuestion) => {
        setEditing(question);
        setFormCategoryId(String(question.category_id));
        setContentEn(question.content_en);
        setContentFa(question.content_fa);
        setIsActive(question.is_active);
        setDialogOpen(true);
    };

    const saveMutation = useMutation({
        mutationFn: async () => {
            const body = {
                category_id: Number(formCategoryId),
                content_en: contentEn.trim(),
                content_fa: contentFa.trim(),
                is_active: isActive,
            };
            if (editing) {
                return adminTruthOrDareApi.updateQuestion(editing.id, body);
            }
            return adminTruthOrDareApi.createQuestion(body);
        },
        onSuccess: async () => {
            toast({ title: t('admin.truthOrDare.saved') });
            setDialogOpen(false);
            await queryClient.invalidateQueries({ queryKey: ['admin-truth-or-dare-questions'] });
        },
        onError: (err) => {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        },
    });

    const deleteMutation = useMutation({
        mutationFn: (id: number) => adminTruthOrDareApi.deleteQuestion(id),
        onSuccess: async () => {
            toast({ title: t('admin.truthOrDare.deleted') });
            await queryClient.invalidateQueries({ queryKey: ['admin-truth-or-dare-questions'] });
        },
        onError: (err) => {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        },
    });

    const handleSubmit = async () => {
        setSubmitting(true);
        try {
            await saveMutation.mutateAsync();
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.truthOrDare.title')}
                description={t('admin.truthOrDare.description')}
                actions={
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" onClick={() => void refetch()}>
                            {t('common.refresh')}
                        </Button>
                        <Button size="sm" onClick={openCreate} disabled={categoriesLoading}>
                            <Plus className="me-1.5 h-4 w-4" />
                            {t('admin.truthOrDare.add')}
                        </Button>
                    </div>
                }
            />

            <div className="mb-4 grid gap-3 sm:grid-cols-[220px_1fr]">
                <Select value={categoryId} onValueChange={(value) => { setCategoryId(value); setPage(1); }}>
                    <SelectTrigger>
                        <SelectValue placeholder={t('admin.truthOrDare.allCategories')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.truthOrDare.allCategories')}</SelectItem>
                        {categories.map((category) => (
                            <SelectItem key={category.id} value={String(category.id)}>
                                {category.name_en}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Input
                    value={search}
                    placeholder={t('admin.truthOrDare.search')}
                    onChange={(e) => {
                        setSearch(e.target.value);
                        setPage(1);
                    }}
                />
            </div>

            {isLoading ? (
                <Skeleton className="h-72 w-full rounded-xl" />
            ) : !data?.data.length ? (
                <AdminEmptyState message={t('admin.truthOrDare.noResults')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.truthOrDare.colCategory')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.truthOrDare.colEnglish')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.truthOrDare.colFarsi')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.truthOrDare.colStatus')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('common.actions')}</AdminTableHeaderCell>
                        </AdminTableHead>
                        <AdminTableBody>
                            {data.data.map((question: AdminTruthOrDareQuestion) => (
                                <AdminTableRow key={question.id}>
                                    <AdminTableCell>{categoryLabel(question.category_id)}</AdminTableCell>
                                    <AdminTableCell className="max-w-xs truncate">
                                        {question.content_en}
                                    </AdminTableCell>
                                    <AdminTableCell className="max-w-xs truncate">
                                        {question.content_fa}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <Badge variant={question.is_active ? 'default' : 'secondary'}>
                                            {question.is_active
                                                ? t('admin.truthOrDare.active')
                                                : t('admin.truthOrDare.inactive')}
                                        </Badge>
                                    </AdminTableCell>
                                    <AdminTableCell className="text-end">
                                        <div className="flex justify-end gap-2">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => openEdit(question)}
                                            >
                                                {t('common.edit')}
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => deleteMutation.mutate(question.id)}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    </AdminTableCell>
                                </AdminTableRow>
                            ))}
                        </AdminTableBody>
                    </AdminDataTable>

                    {data.meta ? (
                        <AdminPagination meta={data.meta} onPageChange={setPage} />
                    ) : null}
                </>
            )}

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? t('admin.truthOrDare.editTitle') : t('admin.truthOrDare.createTitle')}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <Select value={formCategoryId} onValueChange={setFormCategoryId}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('admin.truthOrDare.colCategory')} />
                            </SelectTrigger>
                            <SelectContent>
                                {categories.map((category) => (
                                    <SelectItem key={category.id} value={String(category.id)}>
                                        {category.name_en}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Input
                            value={contentEn}
                            placeholder={t('admin.truthOrDare.contentEn')}
                            onChange={(e) => setContentEn(e.target.value)}
                        />
                        <Input
                            value={contentFa}
                            placeholder={t('admin.truthOrDare.contentFa')}
                            onChange={(e) => setContentFa(e.target.value)}
                        />
                        <div className="flex items-center justify-between rounded-lg border border-border px-3 py-2">
                            <span className="text-sm">{t('admin.truthOrDare.active')}</span>
                            <Switch checked={isActive} onCheckedChange={setIsActive} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDialogOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button onClick={() => void handleSubmit()} disabled={submitting}>
                            {submitting ? t('common.loading') : t('common.save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
