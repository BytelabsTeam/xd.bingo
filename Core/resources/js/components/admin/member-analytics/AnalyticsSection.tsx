import { useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

export type AnalyticsSectionHelpKey =
    | 'demographics'
    | 'onboarding'
    | 'profile'
    | 'engagement'
    | 'hourlyActivity'
    | 'retention'
    | 'social'
    | 'socialFunnel'
    | 'timeToValue'
    | 'marketHealth'
    | 'engagementTiers'
    | 'matching'
    | 'monetization'
    | 'referral'
    | 'trust';

interface AnalyticsSectionProps {
    title: string;
    description?: string;
    helpKey?: AnalyticsSectionHelpKey;
    children: ReactNode;
    className?: string;
    tone?: 'default' | 'warning';
}

export function AnalyticsSection({
    title,
    description,
    helpKey,
    children,
    className,
    tone = 'default',
}: AnalyticsSectionProps) {
    const { t } = useTranslation();
    const [helpOpen, setHelpOpen] = useState(false);

    const helpMetrics = helpKey
        ? (t(`admin.memberAnalytics.help.${helpKey}.metrics`, {
              returnObjects: true,
              defaultValue: [],
          }) as string[])
        : [];

    return (
        <>
            <Card
                className={cn(
                    'relative overflow-hidden border-border/60 shadow-sm',
                    tone === 'warning' && 'border-amber-500/30 bg-amber-500/5',
                    className,
                )}
            >
                <CardHeader className="pb-3">
                    <div className="flex items-start gap-3">
                        {helpKey && (
                            <button
                                type="button"
                                className="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-brand/10 text-[11px] font-semibold leading-none text-brand/80 transition-colors hover:bg-brand/15 hover:text-brand focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card"
                                aria-label={t('admin.memberAnalytics.help.open')}
                                onClick={() => setHelpOpen(true)}
                            >
                                <span aria-hidden className="mb-px">
                                    !
                                </span>
                            </button>
                        )}
                        <div className="min-w-0 flex-1">
                            <h2 className="text-lg font-semibold text-foreground">{title}</h2>
                            {description && (
                                <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="pt-0">{children}</CardContent>
            </Card>

            {helpKey && (
                <Dialog open={helpOpen} onOpenChange={setHelpOpen}>
                    <DialogContent className="max-w-md">
                        <DialogHeader>
                            <DialogTitle>
                                {t(`admin.memberAnalytics.help.${helpKey}.title`)}
                            </DialogTitle>
                            <DialogDescription>
                                {t(`admin.memberAnalytics.help.${helpKey}.intro`)}
                            </DialogDescription>
                        </DialogHeader>
                        {Array.isArray(helpMetrics) && helpMetrics.length > 0 && (
                            <ul className="space-y-2 text-sm text-foreground">
                                {helpMetrics.map((metric) => (
                                    <li key={metric} className="flex gap-2">
                                        <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-brand" />
                                        <span>{metric}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
