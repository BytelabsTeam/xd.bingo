export function activeGameQueryKey(sessionId: number) {
    return ['chat-game-session', sessionId] as const;
}
