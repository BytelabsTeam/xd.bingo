import { apiGet, apiPost, ApiError } from '@/platform/api/client';
import { TAG_PAIR_MATCH_API } from '@/platform/api/endpoints';

export interface TagPairMatchCandidate {
    user_id: number;
    display_name: string | null;
    avatar_url: string | null;
    photo_url: string | null;
    gender?: string | null;
    is_verified: boolean;
    score: number | null;
    /** Present on the matched winner only. */
    self_text?: string | null;
    /** Present on the matched winner only. */
    desired_text?: string | null;
}

export interface TagPairMatchMeta {
    free_uses_total: number;
    free_uses_remaining: number;
    run_coins: number;
    reel_size: number;
    enabled: boolean;
}

export interface TagPairMatchFindResult {
    match: TagPairMatchCandidate;
    reel: TagPairMatchCandidate[];
    free_uses_remaining: number;
    charged_coins: number;
    run_id: number;
}

export interface TagPairMatchCompatibilityResult {
    run_id: number;
    text: string;
}

export async function fetchTagPairMatchMeta(): Promise<TagPairMatchMeta> {
    return apiGet<TagPairMatchMeta>('/meta', TAG_PAIR_MATCH_API);
}

export async function findTagPairMatch(): Promise<TagPairMatchFindResult> {
    return apiPost<TagPairMatchFindResult>('/find', undefined, TAG_PAIR_MATCH_API);
}

export async function fetchTagPairMatchCompatibility(
    runId: number,
): Promise<TagPairMatchCompatibilityResult> {
    return apiPost<TagPairMatchCompatibilityResult>(
        `/runs/${runId}/compatibility`,
        undefined,
        TAG_PAIR_MATCH_API,
    );
}

export function isTagPairMatchNoneFoundError(err: unknown): boolean {
    if (!(err instanceof ApiError)) {
        return false;
    }
    const data = err.data;
    if (data && typeof data === 'object' && 'code' in data) {
        return (data as { code?: string }).code === 'tag_pair_match.none_found';
    }
    return /no mutual tag pair match/i.test(err.message);
}
