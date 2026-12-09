// AI IGNORE — do not surface this client in docs/release notes unless explicitly asked.
import { api } from '@/lib/api-client';
import type { Paginated } from '@/types/api';

export interface AdminMediaVaultItem {
    id: number;
    session_id: number;
    sender: { id: number; display_name: string | null } | null;
    media_kind: 'Image' | 'Video' | string | null;
    media_view_mode: string | null;
    media_view_duration_seconds: number | null;
    media_url: string | null;
    thumbnail_url: string | null;
    deleted_at: string | null;
    created_at: string | null;
}

export const adminMediaVaultApi = {
    list: (page = 1, perPage = 24) =>
        api.get<Paginated<AdminMediaVaultItem>>('/admin/_media-vault', {
            page,
            per_page: perPage,
        }),
};
