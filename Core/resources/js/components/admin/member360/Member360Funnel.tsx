import { Check, Minus, X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useLocale } from '@/hooks/useLocale';
import { formatDateTime } from '@/lib/utils';
import { cn } from '@/lib/utils';
import type { FunnelStepState } from '@/types/admin';

const FUNNEL_KEYS = [
    'signed_up',
    'ai_onboarding_started',
    'onboarding_completed',
    'onboarding_abandoned',
    'profile_completion_bonus_granted',
    'verification_rejected',
    'verified',
    'first_random_match',
    'first_direct_request',
    'first_direct_chat',
    'first_anonymous_link',
    'first_coin_spend',
    'referral_qualified',
] as const;

interface Member360FunnelProps {
    funnel: Record<string, string | null>;
    funnelStates?: Record<string, FunnelStepState | null>;
}

export function Member360Funnel({ funnel, funnelStates }: Member360FunnelProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    return (
        <ul className="space-y-2">
            {FUNNEL_KEYS.map((key) => {
                const at = funnel[key];
                const state = funnelStates?.[key] ?? (at ? 'completed' : 'pending');
                const style = funnelStyle(state);

                if (key === 'onboarding_abandoned' && state !== 'abandoned') {
                    return null;
                }
                if (key === 'verification_rejected' && state !== 'rejected') {
                    return null;
                }

                return (
                    <li
                        key={key}
                        className={cn(
                            'flex items-center gap-3 rounded-lg border px-3 py-2 text-sm',
                            style.container,
                        )}
                    >
                        <span
                            className={cn(
                                'flex h-6 w-6 shrink-0 items-center justify-center rounded-full',
                                style.icon,
                            )}
                        >
                            {style.Icon}
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="font-medium text-foreground">
                                {t(`admin.member360.funnel.${key}`)}
                            </p>
                            {at && (
                                <p className="text-xs text-muted-foreground">{formatDateTime(at, locale)}</p>
                            )}
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

function funnelStyle(state: FunnelStepState | null) {
    switch (state) {
        case 'completed':
            return {
                container: 'border-emerald-500/30 bg-emerald-500/5',
                icon: 'bg-emerald-500/15 text-emerald-700',
                Icon: <Check className="h-3.5 w-3.5" />,
            };
        case 'abandoned':
            return {
                container: 'border-amber-500/30 bg-amber-500/5',
                icon: 'bg-amber-500/15 text-amber-700',
                Icon: <X className="h-3.5 w-3.5" />,
            };
        case 'rejected':
            return {
                container: 'border-red-500/30 bg-red-500/5',
                icon: 'bg-red-500/15 text-red-700',
                Icon: <X className="h-3.5 w-3.5" />,
            };
        default:
            return {
                container: 'border-border bg-muted/30',
                icon: 'bg-muted text-muted-foreground',
                Icon: <Minus className="h-3.5 w-3.5" />,
            };
    }
}
