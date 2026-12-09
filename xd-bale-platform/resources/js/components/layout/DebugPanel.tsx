import type { DebugPayload } from '@/platform/api/types';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

function escapeHtml(value: string): string {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function renderDebugSections(debug: DebugPayload, message: string): string {
    const parts: string[] = [];

    if (message) {
        parts.push(
            `<section class="debug-section"><h3 class="debug-section-title">پیام</h3><pre class="debug-pre">${escapeHtml(message)}</pre></section>`,
        );
    }

    if (debug.exception || debug.file || debug.line) {
        parts.push(
            `<section class="debug-section debug-section-error"><h3 class="debug-section-title">محل خطا</h3>`
            + `<div class="debug-kv"><span>Exception</span><code>${escapeHtml(debug.exception || '—')}</code></div>`
            + `<div class="debug-kv"><span>File</span><code dir="ltr">${escapeHtml(debug.file || '—')}</code></div>`
            + `<div class="debug-kv"><span>Line</span><code>${escapeHtml(String(debug.line ?? '—'))}</code></div>`
            + '</section>',
        );
    }

    if (Array.isArray(debug.trace) && debug.trace.length > 0) {
        const traceLines = debug.trace.map((frame, index) => {
            const where = [frame.file, frame.line ? `:${frame.line}` : ''].join('');
            const call = [frame.class, frame.type, frame.function, '()'].join('');
            return `${index + 1}. ${where || 'unknown'}\n   ${call || 'closure'}`;
        }).join('\n');

        parts.push(
            `<section class="debug-section"><h3 class="debug-section-title">Stack trace</h3>`
            + `<pre class="debug-pre debug-pre-trace" dir="ltr">${escapeHtml(traceLines)}</pre></section>`,
        );
    }

    if (Array.isArray(debug.dumps) && debug.dumps.length > 0) {
        debug.dumps.forEach((dump, index) => {
            parts.push(
                `<section class="debug-section debug-section-dump"><h3 class="debug-section-title">${escapeHtml(dump.label || `dump #${index + 1}`)}</h3>`
                + `<div class="debug-dump-type">${escapeHtml(dump.type || 'mixed')}</div>`
                + `<pre class="debug-pre debug-pre-dump" dir="ltr">${escapeHtml(dump.text || '')}</pre></section>`,
            );
        });
    }

    return parts.join('');
}

export function DebugPanel() {
    const open = useStrangerStore((s) => s.debugOpen);
    const debug = useStrangerStore((s) => s.debugPayload);
    const message = useStrangerStore((s) => s.debugMessage);
    const hideDebugPanel = useStrangerStore((s) => s.hideDebugPanel);

    if (!open || !debug) {
        return null;
    }

    return (
        <div id="debug-panel" className="debug-panel open" aria-live="polite">
            <div className="debug-panel-header">
                <div>
                    <strong className="debug-panel-title">Debug</strong>
                    <span className="debug-panel-subtitle">APP_DEBUG فعال است</span>
                </div>
                <button type="button" className="debug-panel-close" aria-label="بستن" onClick={hideDebugPanel}>✕</button>
            </div>
            <div
                className="debug-panel-body"
                id="debug-panel-body"
                dangerouslySetInnerHTML={{ __html: renderDebugSections(debug, message) }}
            />
        </div>
    );
}
