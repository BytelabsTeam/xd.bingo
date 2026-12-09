import type { AiOnboardingChatMessage, AiOnboardingStatus } from '@/types/api';

function isAssistantMessage(entry: AiOnboardingChatMessage): boolean {
    return entry.role !== 'user';
}

function assistantContent(entry: AiOnboardingChatMessage): string {
    return entry.content?.trim() ?? '';
}

/** Non-empty pending_replies from a status payload. */
export function extractPendingAssistantReplies(status: AiOnboardingStatus): string[] {
    return (status.pending_replies ?? []).filter((s) => s.trim() !== '');
}

/**
 * Match pending_replies to the trailing assistant messages in the transcript.
 * Returns how many trailing assistant rows should be held back for typing animation.
 */
export function countPendingTailMessages(
    messages: AiOnboardingChatMessage[],
    pendingReplies: string[],
): number {
    if (pendingReplies.length === 0) {
        return 0;
    }

    let pendingIndex = pendingReplies.length - 1;
    let matched = 0;

    for (let i = messages.length - 1; i >= 0 && pendingIndex >= 0; i--) {
        const entry = messages[i]!;
        if (!isAssistantMessage(entry)) {
            break;
        }

        const content = assistantContent(entry);
        if (content === '' || content !== pendingReplies[pendingIndex]!.trim()) {
            break;
        }

        matched++;
        pendingIndex--;
    }

    if (matched === pendingReplies.length) {
        return matched;
    }

    // Fallback: assume pending items map to the last N messages only when all are assistant.
    const tailCount = pendingReplies.length;
    if (messages.length >= tailCount) {
        const tail = messages.slice(-tailCount);
        if (tail.every(isAssistantMessage)) {
            return tailCount;
        }
    }

    return 0;
}

/** Transcript rows to show immediately (pending assistant tail excluded). */
export function buildDisplayMessages(
    messages: AiOnboardingChatMessage[],
    pendingReplies: string[],
): AiOnboardingChatMessage[] {
    const tailCount = countPendingTailMessages(messages, pendingReplies);
    if (tailCount === 0) {
        return messages;
    }

    return messages.slice(0, messages.length - tailCount);
}

/** Assistant texts appended since the previous transcript snapshot. */
export function findNewAssistantTexts(
    previousMessages: AiOnboardingChatMessage[],
    nextMessages: AiOnboardingChatMessage[],
): string[] {
    if (nextMessages.length <= previousMessages.length) {
        return [];
    }

    const added = nextMessages.slice(previousMessages.length);
    return added
        .filter(isAssistantMessage)
        .map((entry) => assistantContent(entry))
        .filter((s) => s !== '');
}

export function statusHasAssistantTurn(
    status: AiOnboardingStatus,
    previousMessages: AiOnboardingChatMessage[] = [],
): boolean {
    const pending = extractPendingAssistantReplies(status);
    if (pending.length > 0) {
        return true;
    }

    const lastReply = status.last_reply?.trim() ?? '';
    if (lastReply !== '') {
        return true;
    }

    return findNewAssistantTexts(previousMessages, status.messages).length > 0;
}

/** True when phase/session moved but no assistant content was surfaced. */
export function shouldRecoverEmptyTurn(
    previous: AiOnboardingStatus | null,
    next: AiOnboardingStatus,
): boolean {
    if (previous === null) {
        return false;
    }

    if (statusHasAssistantTurn(next, previous.messages)) {
        return false;
    }

    if (next.onboarding_completed || next.completed) {
        return false;
    }

    const phaseChanged =
        (previous.conversation_phase ?? null) !== (next.conversation_phase ?? null);
    const locationCleared =
        (previous.awaiting_location_confirmation === true
            || previous.pending_location != null)
        && next.awaiting_location_confirmation !== true
        && next.pending_location == null;
    const messagesGrew = next.messages.length > previous.messages.length;

    return phaseChanged || locationCleared || messagesGrew;
}
