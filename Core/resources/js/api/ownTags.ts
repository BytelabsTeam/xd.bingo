import { api } from '@/lib/api-client';
import type { OwnTag, OwnTagGroup, TagType } from '@/types/api';

export type OwnTagsAssignment = 'Self' | 'Desired';

export interface OwnTagsCatalogResponse {
    data: OwnTag[];
    groups: OwnTagGroup[];
    max_per_user: number | null;
    categories: TagType[];
    /** Present when assignment=desired (contract 6.6.0+). */
    assignment?: OwnTagsAssignment;
    /** Opposite of member gender for Desired Appearance visibility. */
    partner_gender?: string | null;
}

export const ownTagsApi = {
    list: (category?: TagType, options?: { assignment?: 'self' | 'desired' }) =>
        api.get<OwnTagsCatalogResponse>('/own-tags', {
            ...(category ? { category } : {}),
            ...(options?.assignment ? { assignment: options.assignment } : {}),
        }),
};
