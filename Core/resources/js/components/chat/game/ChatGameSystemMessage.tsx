import { cn } from '@/lib/utils';
import { getGameMessageEventIcon, resolveGameMessageBody } from '@/lib/game-ui';
import { getCategoryPalette } from '@/lib/chat-game-theme';
import type { ChatMessageGameMetadata } from '@/types/api';

interface ChatGameSystemMessageProps {
    body: string | null;
    systemEvent: string | null;
    metadata?: ChatMessageGameMetadata | Record<string, unknown> | null;
    locale: string;
}

export function ChatGameSystemMessage({
    body,
    systemEvent,
    metadata,
    locale,
}: ChatGameSystemMessageProps) {
    const meta = (metadata ?? {}) as ChatMessageGameMetadata;
    const text = resolveGameMessageBody(metadata, body, locale);
    const event = meta.event ?? systemEvent?.replace(/^Tod/, '') ?? 'event';
    const palette = getCategoryPalette(meta.category_code ?? null);
    const isQuestion =
        event === 'QuestionPresented' ||
        event === 'AiQuestionAsked' ||
        event === 'QuestionReshuffled';
    const Icon = getGameMessageEventIcon(event, meta.ai_generated);

    return (
        <div className="flex justify-center px-3 py-2">
            <div
                className={cn(
                    'flex w-full max-w-[min(100%,24rem)] items-start gap-2.5 rounded-xl border bg-card/90 px-3.5 py-3',
                    isQuestion && 'py-3.5',
                )}
                style={{ borderColor: `${palette.accent}35` }}
            >
                <div
                    className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg"
                    style={{
                        backgroundColor: `${palette.accent}12`,
                        color: palette.accent,
                    }}
                >
                    <Icon className="h-3.5 w-3.5" strokeWidth={2.25} />
                </div>
                <p
                    className={cn(
                        'min-w-0 flex-1 text-start leading-relaxed text-foreground',
                        isQuestion ? 'text-[15px] font-medium' : 'text-sm',
                    )}
                >
                    {text}
                </p>
            </div>
        </div>
    );
}
