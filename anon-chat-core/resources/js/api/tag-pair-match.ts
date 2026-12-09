import { api } from '@/lib/api-client';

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
    reel_size: number;
    enabled: boolean;
    /** Plan quota limit; null when unlimited. */
    quota_limit: number | null;
    /** Remaining plan runs this subscription; null when unlimited. */
    remaining: number | null;
}

export interface TagPairMatchFindResult {
    match: TagPairMatchCandidate;
    reel: TagPairMatchCandidate[];
    run_id: number;
    quota_limit: number | null;
    remaining: number | null;
}

export interface TagPairMatchCompatibilityResult {
    run_id: number;
    text: string;
}

export const tagPairMatchApi = {
    meta: () => api.get<TagPairMatchMeta>('/tag-pair-match/meta'),
    find: () => api.post<TagPairMatchFindResult>('/tag-pair-match/find'),
    compatibility: (runId: number) =>
        api.post<TagPairMatchCompatibilityResult>(`/tag-pair-match/runs/${runId}/compatibility`),
};
