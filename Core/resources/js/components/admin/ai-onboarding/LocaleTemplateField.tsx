import { useState } from 'react';
import { PromptTemplateEditor } from '@/components/admin/ai-onboarding/PromptTemplateEditor';
import { PlaceholderGuideButton } from '@/components/admin/ai-onboarding/PlaceholderGuideModal';
import { VariableInsertChips } from '@/components/admin/ai-onboarding/VariableInsertChips';
import type { AiOnboardingPlaceholderMeta } from '@/types/admin';

export interface LocaleTemplateFieldProps {
    value: Record<'fa' | 'en', string>;
    onChange: (next: Record<'fa' | 'en', string>) => void;
    variables?: string[];
    placeholders?: AiOnboardingPlaceholderMeta[];
    guideTitle?: string;
    minHeight?: string;
    plain?: boolean;
}

export function LocaleTemplateField({
    value,
    onChange,
    variables = [],
    placeholders = [],
    guideTitle,
    minHeight = '10rem',
    plain = false,
}: LocaleTemplateFieldProps) {
    const [locale, setLocale] = useState<'fa' | 'en'>('fa');
    const effectiveVariables = plain ? [] : variables;

    const appendToken = (token: string) => {
        onChange({
            ...value,
            [locale]: `${value[locale] ?? ''}${token}`,
        });
    };

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex gap-1 rounded-md border border-border p-0.5">
                    {(['fa', 'en'] as const).map((loc) => (
                        <button
                            key={loc}
                            type="button"
                            className={`rounded px-3 py-1 text-xs font-medium ${
                                locale === loc
                                    ? 'bg-brand text-white'
                                    : 'text-muted-foreground hover:bg-muted'
                            }`}
                            onClick={() => setLocale(loc)}
                        >
                            {loc}
                        </button>
                    ))}
                </div>
                <PlaceholderGuideButton placeholders={placeholders} title={guideTitle} />
            </div>
            <PromptTemplateEditor
                key={locale}
                value={value[locale] ?? ''}
                onChange={(text) => onChange({ ...value, [locale]: text })}
                variables={effectiveVariables}
                dir={locale === 'fa' ? 'rtl' : 'ltr'}
                minHeight={minHeight}
                placeholder={locale}
            />
            <VariableInsertChips variables={effectiveVariables} onInsert={appendToken} />
        </div>
    );
}
