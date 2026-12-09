import { useTranslation } from 'react-i18next';
import type { RegistrationQuickReplyId } from '@/lib/welcome-chat';
import { cn } from '@/lib/utils';

const REPLY_LABELS: Record<RegistrationQuickReplyId, string> = {
    yes: 'auth.chat.quickReplyYes',
    no: 'auth.chat.quickReplyNo',
    male: 'auth.chat.quickReplyMale',
    female: 'auth.chat.quickReplyFemale',
    ok: 'auth.chat.quickReplyOk',
};

interface RegistrationChatQuickRepliesProps {
    replies: RegistrationQuickReplyId[];
    disabled?: boolean;
    onSelect: (replyId: RegistrationQuickReplyId) => void;
}

export function RegistrationChatQuickReplies({
    replies,
    disabled = false,
    onSelect,
}: RegistrationChatQuickRepliesProps) {
    const { t } = useTranslation();

    if (replies.length === 0) {
        return null;
    }

    return (
        <div className="z-10 shrink-0 px-3 pb-2">
            <div className="flex flex-wrap justify-end gap-2">
                {replies.map((replyId) => (
                    <button
                        key={replyId}
                        type="button"
                        disabled={disabled}
                        onClick={() => onSelect(replyId)}
                        className={cn(
                            'chat-glass-surface rounded-full px-4 py-2 text-sm font-medium text-foreground ring-1 ring-white/25 transition-all',
                            'hover:bg-card/90 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50 dark:ring-white/10',
                            replyId === 'yes' && 'bg-brand/10 text-brand ring-brand/20',
                        )}
                    >
                        {t(REPLY_LABELS[replyId])}
                    </button>
                ))}
            </div>
        </div>
    );
}
