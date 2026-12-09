/** Tracks which chat session channels are currently subscribed (open thread). */
const openSessionIds = new Set<number>();

export function markSessionChannelOpen(sessionId: number): void {
    openSessionIds.add(sessionId);
}

export function markSessionChannelClosed(sessionId: number): void {
    openSessionIds.delete(sessionId);
}

export function clearSessionChannels(): void {
    openSessionIds.clear();
}

export function hasOpenSessionChannel(sessionId: number): boolean {
    return openSessionIds.has(sessionId);
}
