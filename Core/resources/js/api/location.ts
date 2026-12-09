import { api } from '@/lib/api-client';
import type { City, Province } from '@/types/api';

export const locationApi = {
    provinces: () => api.get<Province[]>('/location/provinces'),

    cities: (provinceId: number) =>
        api.get<City[]>('/location/cities', { province_id: provinceId }),
};
