import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';

interface VariableInsertChipsProps {
    variables: string[];
    onInsert: (token: string) => void;
}

export function VariableInsertChips({ variables, onInsert }: VariableInsertChipsProps) {
    const { t } = useTranslation();

    if (variables.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-1.5">
            <span className="text-xs text-muted-foreground">{t('admin.aiOnboarding.insertVariable')}:</span>
            {variables.map((key) => (
                <button
                    key={key}
                    type="button"
                    className="inline-flex"
                    onClick={() => onInsert(`{{${key}}}`)}
                >
                    <Badge variant="outline" className="cursor-pointer font-mono text-xs hover:bg-muted">
                        {`{{${key}}}`}
                    </Badge>
                </button>
            ))}
        </div>
    );
}
