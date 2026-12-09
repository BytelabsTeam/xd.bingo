import { Fragment, type ReactNode } from 'react';

/**
 * Inline emoji renderer using Apple / iOS emoji assets (emoji-datasource-apple).
 * Same split pipeline as before; only the glyph pack changed from Twemoji.
 */

// Emoji sequences: emoji presentation + optional ZWJ / skin tones / VS16.
const EMOJI_RE =
    /(?:\p{Extended_Pictographic}(?:\uFE0F|\uFE0E)?(?:\u200D\p{Extended_Pictographic}(?:\uFE0F|\uFE0E)?)*)|(?:\p{Regional_Indicator}{2})/gu;

const APPLE_EMOJI_BASE =
    'https://cdn.jsdelivr.net/npm/emoji-datasource-apple@15.1.2/img/apple/64';

function toCodePoint(emoji: string, keepEmojiPresentation = true): string {
    const pts: string[] = [];
    for (const ch of emoji) {
        const cp = ch.codePointAt(0);
        if (cp === undefined) {
            continue;
        }
        // Text presentation selector is never in Apple filenames.
        if (cp === 0xfe0e) {
            continue;
        }
        // Apple sheets keep U+FE0F for text-default emoji (❤, ☺, …).
        if (cp === 0xfe0f && !keepEmojiPresentation) {
            continue;
        }
        pts.push(cp.toString(16));
    }
    return pts.join('-');
}

function appleEmojiUrl(emoji: string, keepEmojiPresentation = true): string {
    return `${APPLE_EMOJI_BASE}/${toCodePoint(emoji, keepEmojiPresentation)}.png`;
}

/** Insert -fe0f after the first codepoint when the sheet expects emoji presentation. */
function appleEmojiUrlWithInjectedFe0f(emoji: string): string | null {
    const base = toCodePoint(emoji, false);
    if (!base || base.includes('fe0f')) {
        return null;
    }
    const parts = base.split('-');
    return `${APPLE_EMOJI_BASE}/${[parts[0], 'fe0f', ...parts.slice(1)].join('-')}.png`;
}

export function renderTwemojiText(text: string | null | undefined): ReactNode {
    if (!text) {
        return null;
    }

    const nodes: ReactNode[] = [];
    let last = 0;
    let match: RegExpExecArray | null;
    const re = new RegExp(EMOJI_RE.source, EMOJI_RE.flags);

    while ((match = re.exec(text)) !== null) {
        if (match.index > last) {
            nodes.push(text.slice(last, match.index));
        }
        const emoji = match[0];
        nodes.push(
            <img
                key={`${match.index}-${emoji}`}
                className="chat-twemoji"
                src={appleEmojiUrl(emoji, true)}
                alt={emoji}
                draggable={false}
                loading="lazy"
                onError={(e) => {
                    const img = e.currentTarget;
                    const step = Number(img.dataset.emojiRetry ?? '0');
                    if (step === 0) {
                        img.dataset.emojiRetry = '1';
                        img.src = appleEmojiUrl(emoji, false);
                        return;
                    }
                    if (step === 1) {
                        const injected = appleEmojiUrlWithInjectedFe0f(emoji);
                        if (injected && injected !== img.src) {
                            img.dataset.emojiRetry = '2';
                            img.src = injected;
                            return;
                        }
                    }
                    img.replaceWith(document.createTextNode(emoji));
                }}
            />,
        );
        last = match.index + emoji.length;
    }

    if (last < text.length) {
        nodes.push(text.slice(last));
    }

    if (nodes.length === 0) {
        return text;
    }

    return nodes.map((n, i) => <Fragment key={i}>{n}</Fragment>);
}
