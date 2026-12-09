import { api } from '@/lib/api-client';

export interface RealtimeConfig {
    broadcaster: 'reverb';
    key: string;
    host: string;
    port: number;
    scheme: string;
    auth_endpoint: string;
    user_channel: string;
    session_channel_prefix: string;
    events: string[];
}

export const realtimeApi = {
    config: () => api.get<RealtimeConfig>('/realtime/config'),
};
