import { HelpCircle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

interface AdminFieldLabelProps {
    label: string;
    /** i18n key under admin.fieldTooltips */
    tooltipKey: string;
    className?: string;
}

export function AdminFieldLabel({ label, tooltipKey, className }: AdminFieldLabelProps) {
    const { t } = useTranslation();
    const tooltip = t(`admin.fieldTooltips.${tooltipKey}`);

    return (
        <div className={cn('mb-1 flex items-start gap-1.5', className)}>
            <label className="text-sm font-medium text-foreground">{label}</label>
            <Tooltip delayDuration={200}>
                <TooltipTrigger asChild>
                    <button
                        type="button"
                        className="mt-0.5 shrink-0 rounded-full text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        aria-label={tooltip}
                    >
                        <HelpCircle className="h-4 w-4" />
                    </button>
                </TooltipTrigger>
                <TooltipContent
                    side="top"
                    align="start"
                    className="max-w-sm whitespace-pre-wrap text-start leading-relaxed sm:max-w-md"
                >
                    {tooltip}
                </TooltipContent>
            </Tooltip>
        </div>
    );
}
