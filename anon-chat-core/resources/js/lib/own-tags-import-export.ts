import type { AdminOwnTagPayload } from '@/api/admin/ownTags';
import type { OwnTag, TagType } from '@/types/api';

const CATEGORIES = new Set<string>([
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
]);

function splitCsvLine(line: string): string[] {
    const cells: string[] = [];
    let current = '';
    let inQuotes = false;

    for (let i = 0; i < line.length; i++) {
        const ch = line[i];
        if (ch === '"') {
            if (inQuotes && line[i + 1] === '"') {
                current += '"';
                i++;
            } else {
                inQuotes = !inQuotes;
            }
            continue;
        }
        if (ch === ',' && !inQuotes) {
            cells.push(current);
            current = '';
            continue;
        }
        current += ch;
    }
    cells.push(current);
    return cells;
}

function csvEscape(value: string): string {
    if (/[",\n\r]/.test(value)) {
        return `"${value.replace(/"/g, '""')}"`;
    }
    return value;
}

function parseBool(raw: unknown, fallback = true): boolean {
    if (typeof raw === 'boolean') return raw;
    if (typeof raw === 'number') return raw !== 0;
    if (typeof raw === 'string') {
        const v = raw.trim().toLowerCase();
        if (['1', 'true', 'yes', 'y'].includes(v)) return true;
        if (['0', 'false', 'no', 'n'].includes(v)) return false;
    }
    return fallback;
}

function toPayload(row: Record<string, unknown>): AdminOwnTagPayload | null {
    const name = String(row.name ?? '').trim();
    const category = String(row.category ?? '').trim();
    if (!name || !CATEGORIES.has(category)) {
        return null;
    }

    const groupRaw = row.group_slug;
    const group_slug =
        groupRaw === undefined || groupRaw === null || String(groupRaw).trim() === ''
            ? undefined
            : String(groupRaw).trim();

    return {
        name,
        category: category as Exclude<TagType, 'Behavior'>,
        ...(group_slug !== undefined ? { group_slug } : {}),
        is_active: parseBool(row.is_active, true),
        sort_order: Number(row.sort_order ?? 0) || 0,
    };
}

/** Client-side CSV → bulk JSON rows (no extra packages). */
export function parseOwnTagsCsv(text: string): AdminOwnTagPayload[] {
    const lines = text
        .replace(/^\uFEFF/, '')
        .split(/\r?\n/)
        .map((l) => l.trim())
        .filter(Boolean);

    if (lines.length < 2) {
        return [];
    }

    const headers = splitCsvLine(lines[0]).map((h) => h.trim().toLowerCase());
    const nameIdx = headers.indexOf('name');
    const categoryIdx = headers.indexOf('category');
    const activeIdx = headers.indexOf('is_active');
    const sortIdx = headers.indexOf('sort_order');
    const groupIdx = headers.indexOf('group_slug');

    if (nameIdx < 0 || categoryIdx < 0) {
        throw new Error('CSV must include name and category columns');
    }

    const rows: AdminOwnTagPayload[] = [];
    for (let i = 1; i < lines.length; i++) {
        const cells = splitCsvLine(lines[i]);
        const payload = toPayload({
            name: cells[nameIdx] ?? '',
            category: cells[categoryIdx] ?? '',
            is_active: activeIdx >= 0 ? cells[activeIdx] : true,
            sort_order: sortIdx >= 0 ? cells[sortIdx] : 0,
            ...(groupIdx >= 0 ? { group_slug: cells[groupIdx] ?? '' } : {}),
        });
        if (payload) {
            rows.push(payload);
        }
    }
    return rows;
}

/** Client-side JSON text → bulk rows. Accepts array or `{ rows: [...] }`. */
export function parseOwnTagsJson(text: string): AdminOwnTagPayload[] {
    const parsed: unknown = JSON.parse(text);
    const list = Array.isArray(parsed)
        ? parsed
        : parsed && typeof parsed === 'object' && Array.isArray((parsed as { rows?: unknown }).rows)
          ? (parsed as { rows: unknown[] }).rows
          : null;

    if (!list) {
        throw new Error('JSON must be an array of own tags or { "rows": [...] }');
    }

    const rows: AdminOwnTagPayload[] = [];
    for (const item of list) {
        if (!item || typeof item !== 'object') continue;
        const payload = toPayload(item as Record<string, unknown>);
        if (payload) {
            rows.push(payload);
        }
    }
    return rows;
}

export function ownTagsToCsv(tags: OwnTag[]): string {
    const header = 'name,category,group_slug,is_active,sort_order';
    const lines = tags.map((tag) =>
        [
            csvEscape(tag.name),
            csvEscape(tag.category),
            csvEscape(tag.group_slug ?? ''),
            tag.is_active ? '1' : '0',
            String(tag.sort_order),
        ].join(','),
    );
    return [header, ...lines].join('\n') + '\n';
}

export function ownTagsToJson(tags: OwnTag[]): string {
    const rows = tags.map((tag) => ({
        name: tag.name,
        category: tag.category,
        ...(tag.group_slug ? { group_slug: tag.group_slug } : {}),
        is_active: tag.is_active,
        sort_order: tag.sort_order,
    }));
    return `${JSON.stringify(rows, null, 2)}\n`;
}

export function downloadTextFile(filename: string, content: string, mime: string): void {
    const blob = new Blob([content], { type: mime });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = filename;
    anchor.click();
    URL.revokeObjectURL(url);
}
