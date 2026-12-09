import { useTranslation } from 'react-i18next';
import type { AiOnboardingStatus } from '@/types/api';
import { cn } from '@/lib/utils';

interface RegistrationLocationConfirmCardProps {
    pendingLocation: NonNullable<AiOnboardingStatus['pending_location']>;
    disabled?: boolean;
    onConfirm: () => void;
    onReject: () => void;
}

function isIranCountry(country: string): boolean {
    const normalized = country.trim().toLowerCase();

    return normalized === 'ایران' || normalized === 'iran' || normalized === 'ir';
}

export function RegistrationLocationConfirmCard({
    pendingLocation,
    disabled = false,
    onConfirm,
    onReject,
}: RegistrationLocationConfirmCardProps) {
    const { t } = useTranslation();
    const { city_name: city, province_name: province, country_name: country } = pendingLocation;
    const iran = isIranCountry(country);

    const locationLabel = iran && province ? `${province}، ${city}` : iran ? city : `${country}، ${city}`;

    return (
        <div className="z-10 shrink-0 px-3 pt-2">
            <div className="chat-glass-surface rounded-2xl px-4 py-3 ring-1 ring-white/25 dark:ring-white/10">
                <p className="text-sm font-medium">{t('onboarding.locationConfirmTitle')}</p>
                <p className="mt-1 text-base font-semibold text-foreground">{locationLabel}</p>
                <div className="mt-3 flex gap-2">
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={onConfirm}
                        className={cn(
                            'flex-1 rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white',
                            'transition-all active:scale-[0.99] disabled:opacity-50',
                        )}
                    >
                        {t('auth.chat.quickReplyCorrect')}
                    </button>
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={onReject}
                        className={cn(
                            'flex-1 rounded-full border border-border px-4 py-2 text-sm font-medium',
                            'transition-all active:scale-[0.99] disabled:opacity-50',
                        )}
                    >
                        {t('auth.chat.quickReplyNo')}
                    </button>
                </div>
            </div>
        </div>
    );
}
