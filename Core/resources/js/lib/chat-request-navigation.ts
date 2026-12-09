import type { ChatRequest } from '@/types/api';

/** Direct-chat session to open after a request is accepted (not the request row id). */
export function resolveChatRequestDestinationSessionId(request: ChatRequest): number | null {
    if (request.status !== 'Accepted') {
        return null;
    }

    if (request.chat_session_id != null && request.chat_session_id > 0) {
        return request.chat_session_id;
    }

    return null;
}

export function chatRequestDestinationPath(request: ChatRequest): string | null {
    const sessionId = resolveChatRequestDestinationSessionId(request);

    return sessionId != null ? `/chat/${sessionId}` : null;
}
