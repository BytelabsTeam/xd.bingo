/** Loading-chip copy for splash / React loader (not onboarding chat status). */
export const XD_LOADING_LINES = [
    'XD داره اطلاعات رو می‌گیره…',
    'XD کاربرهای جدید پیدا کرد…',
    'به ورژن جدید خوش اومدی',
    'XD داره همه‌چیز رو آماده می‌کنه…',
] as const;

/** Stage → line for bootstrap progress labels. */
export const XD_LOADING_STAGE_LINES: Record<1 | 2 | 3 | 4, string> = {
    1: XD_LOADING_LINES[0],
    2: XD_LOADING_LINES[3],
    3: XD_LOADING_LINES[1],
    4: XD_LOADING_LINES[2],
};

export function xdLoadingLineAt(index: number): string {
    const list = XD_LOADING_LINES;
    return list[((index % list.length) + list.length) % list.length]!;
}
