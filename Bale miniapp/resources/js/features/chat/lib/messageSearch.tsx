import type { ReactNode } from 'react';

/** Case-insensitive highlight of all query matches in plain text. */
export function highlightSearchText(text: string, query: string): ReactNode {
    const q = query.trim();
    if (!q || !text) {
        return text;
    }

    const lower = text.toLowerCase();
    const qLower = q.toLowerCase();
    const parts: ReactNode[] = [];
    let cursor = 0;
    let key = 0;

    while (cursor < text.length) {
        const idx = lower.indexOf(qLower, cursor);
        if (idx === -1) {
            parts.push(text.slice(cursor));
            break;
        }
        if (idx > cursor) {
            parts.push(text.slice(cursor, idx));
        }
        parts.push(
            <mark key={`h${key++}`} className="chat-search-mark">
                {text.slice(idx, idx + q.length)}
            </mark>,
        );
        cursor = idx + q.length;
    }

    return parts.length === 1 ? parts[0] : parts;
}

/** Message ids (server) whose body contains the query, in list order (oldest → newest). */
export function findMessageSearchMatches(
    messages: Array<{ id?: number | null; body?: string | null; content_type?: string }>,
    query: string,
): number[] {
    const q = query.trim().toLowerCase();
    if (!q) {
        return [];
    }

    const ids: number[] = [];
    for (const message of messages) {
        if (message.id == null || message.id <= 0) {
            continue;
        }
        if (message.content_type === 'System') {
            continue;
        }
        if (String(message.body ?? '').toLowerCase().includes(q)) {
            ids.push(message.id);
        }
    }
    return ids;
}
