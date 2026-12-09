import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { BookOpen } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { AiOnboardingPlaceholderMeta } from '@/types/admin';

interface PlaceholderGuideModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    placeholders: AiOnboardingPlaceholderMeta[];
    title?: string;
}

function formatExample(value: unknown): string {
    if (value === null || value === undefined) {
        return '—';
    }
    if (typeof value === 'string') {
        return value;
    }
    return JSON.stringify(value, null, 2);
}

export function PlaceholderGuideModal({
    open,
    onOpenChange,
    placeholders,
    title,
}: PlaceholderGuideModalProps) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (q === '') {
            return placeholders;
        }
        return placeholders.filter((item) => item.key.toLowerCase().includes(q));
    }, [placeholders, query]);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[85vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <h2 className="flex items-center gap-2 text-lg font-semibold">
                        <BookOpen className="h-5 w-5" />
                        {title ?? t('admin.aiOnboarding.variableGuideTitle')}
                    </h2>
                    <p className="text-sm text-muted-foreground">{t('admin.aiOnboarding.variableGuideHelp')}</p>
                </DialogHeader>
                <Input
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder={t('admin.aiOnboarding.variableGuideSearch')}
                />
                <div className="overflow-x-auto rounded-md border border-border">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-border bg-muted/40 text-left text-xs text-muted-foreground">
                                <th className="px-3 py-2 font-medium">{t('admin.aiOnboarding.variableGuideColumnKey')}</th>
                                <th className="px-3 py-2 font-medium">{t('admin.aiOnboarding.variableGuideColumnDesc')}</th>
                                <th className="px-3 py-2 font-medium">{t('admin.aiOnboarding.variableGuideColumnExample')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.map((item) => (
                                <tr key={item.key} className="border-b border-border align-top last:border-0">
                                    <td className="px-3 py-2 font-mono text-xs whitespace-nowrap">{`{{${item.key}}}`}</td>
                                    <td className="px-3 py-2 text-muted-foreground">
                                        {t(`admin.aiOnboarding.variables.${item.key}`, { defaultValue: item.key })}
                                    </td>
                                    <td className="px-3 py-2">
                                        <pre className="max-w-xs overflow-x-auto rounded bg-muted/50 p-2 font-mono text-xs whitespace-pre-wrap">
                                            {formatExample(item.example)}
                                        </pre>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {filtered.length === 0 && (
                        <p className="p-4 text-center text-sm text-muted-foreground">
                            {t('admin.aiOnboarding.variableGuideEmpty')}
                        </p>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}

interface PlaceholderGuideButtonProps {
    placeholders: AiOnboardingPlaceholderMeta[];
    title?: string;
}

export function PlaceholderGuideButton({ placeholders, title }: PlaceholderGuideButtonProps) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);

    if (placeholders.length === 0) {
        return null;
    }

    return (
        <>
            <Button type="button" variant="outline" size="sm" onClick={() => setOpen(true)}>
                <BookOpen className="h-4 w-4" />
                {t('admin.aiOnboarding.variableGuide')}
            </Button>
            <PlaceholderGuideModal
                open={open}
                onOpenChange={setOpen}
                placeholders={placeholders}
                title={title}
            />
        </>
    );
}
