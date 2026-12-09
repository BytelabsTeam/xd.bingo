import type { ReactNode } from 'react';
import { createElement } from 'react';

export type LegalBlock =
    | { type: 'h1' | 'h2' | 'h3'; text: string }
    | { type: 'p'; text: string }
    | { type: 'ul'; items: string[] };

export function parseInline(text: string): ReactNode[] {
    const nodes: ReactNode[] = [];
    const re = /\*\*(.+?)\*\*/g;
    let last = 0;
    let match: RegExpExecArray | null;
    let key = 0;

    while ((match = re.exec(text)) !== null) {
        if (match.index > last) {
            nodes.push(text.slice(last, match.index));
        }
        nodes.push(createElement('strong', { key: `b-${key++}` }, match[1]));
        last = match.index + match[0].length;
    }

    if (last < text.length) {
        nodes.push(text.slice(last));
    }

    return nodes.length > 0 ? nodes : [text];
}

export function parseLegalBlocks(markdown: string): LegalBlock[] {
    const lines = markdown.replace(/\r\n/g, '\n').split('\n');
    const blocks: LegalBlock[] = [];
    let paragraph: string[] = [];
    let listItems: string[] | null = null;

    const flushParagraph = () => {
        if (paragraph.length === 0) {
            return;
        }
        blocks.push({ type: 'p', text: paragraph.join(' ').trim() });
        paragraph = [];
    };

    const flushList = () => {
        if (!listItems || listItems.length === 0) {
            listItems = null;
            return;
        }
        blocks.push({ type: 'ul', items: listItems });
        listItems = null;
    };

    for (const raw of lines) {
        const trimmed = raw.trim();

        if (trimmed === '') {
            flushParagraph();
            flushList();
            continue;
        }

        if (trimmed.startsWith('# ')) {
            flushParagraph();
            flushList();
            blocks.push({ type: 'h1', text: trimmed.slice(2).trim() });
            continue;
        }

        if (trimmed.startsWith('## ')) {
            flushParagraph();
            flushList();
            blocks.push({ type: 'h2', text: trimmed.slice(3).trim() });
            continue;
        }

        if (trimmed.startsWith('### ')) {
            flushParagraph();
            flushList();
            blocks.push({ type: 'h3', text: trimmed.slice(4).trim() });
            continue;
        }

        if (/^[-*]\s+/.test(trimmed)) {
            flushParagraph();
            if (!listItems) {
                listItems = [];
            }
            listItems.push(trimmed.replace(/^[-*]\s+/, '').trim());
            continue;
        }

        flushList();
        paragraph.push(trimmed);
    }

    flushParagraph();
    flushList();
    return blocks;
}

export function LegalMarkdown({ source, className }: { source: string; className?: string }) {
    const blocks = parseLegalBlocks(source);

    return createElement(
        'div',
        { className: className ?? 'legal-md' },
        blocks.map((block, i) => {
            if (block.type === 'ul') {
                return createElement(
                    'ul',
                    { key: i, className: 'legal-md__ul' },
                    block.items.map((item, j) =>
                        createElement('li', { key: j }, parseInline(item)),
                    ),
                );
            }

            const tag = block.type === 'p' ? 'p' : block.type;
            return createElement(
                tag,
                { key: i, className: `legal-md__${block.type}` },
                parseInline(block.text),
            );
        }),
    );
}
