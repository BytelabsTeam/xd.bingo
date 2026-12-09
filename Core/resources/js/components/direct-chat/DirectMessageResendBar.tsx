import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';

interface DirectMessageResendBarProps {
    onClick: () => void;
    disabled?: boolean;
    className?: string;
}

export function DirectMessageResendBar({
    onClick,
    disabled = false,
    className,
}: DirectMessageResendBarProps) {
    const { t } = useTranslation();

    return (
        <div className={cn('shrink-0 px-3 pb-3 pt-1 safe-bottom', className)}>
            <button
                type="button"
                onClick={onClick}
                disabled={disabled}
                className={cn(
                    'dm-resend-cta relative w-full overflow-hidden rounded-full px-5 py-3.5',
                    'text-center text-[15px] font-semibold tracking-wide text-white',
                    'disabled:cursor-not-allowed disabled:opacity-60',
                )}
            >
                <span className="relative z-10">{t('directChat.resendCta')}</span>
            </button>
        </div>
    );
}
