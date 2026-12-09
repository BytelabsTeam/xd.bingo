export type ReportReasonId =
    | 'cringe'
    | 'fake'
    | 'unacceptable_photo'
    | 'incorrect_gender'
    | 'spam'
    | 'other';

export type ReportReason = {
    id: ReportReasonId;
    label: string;
};

/** Matches the reference report sheet reason list. */
export const REPORT_REASONS: readonly ReportReason[] = [
    { id: 'cringe', label: 'ناخوشایند' },
    { id: 'fake', label: 'جعلی' },
    { id: 'unacceptable_photo', label: 'عکس نامناسب' },
    { id: 'incorrect_gender', label: 'جنسیت نادرست' },
    { id: 'spam', label: 'اسپم' },
    { id: 'other', label: 'سایر' },
] as const;

export const REPORT_NOTE_MAX_LENGTH = 500;

export function buildReportReason(reasonId: ReportReasonId, note: string): string {
    const label = REPORT_REASONS.find((r) => r.id === reasonId)?.label ?? '';
    const trimmed = note.trim();

    if (reasonId === 'other') {
        return trimmed ? `${label} — ${trimmed}` : label;
    }

    if (trimmed) {
        return `${label} — ${trimmed}`;
    }

    return label;
}

export function canSubmitReport(reasonId: ReportReasonId | null, note: string): boolean {
    if (!reasonId) {
        return false;
    }
    if (reasonId === 'other') {
        return note.trim().length > 0;
    }
    return true;
}
