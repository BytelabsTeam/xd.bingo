import { api } from '@/lib/api-client';

export interface DevSeedLogin {
    display_name: string | null;
    external_user_id: string;
}

export const devApi = {
    seedLogins: () => api.get<DevSeedLogin[]>('/dev/seed-logins'),
};
