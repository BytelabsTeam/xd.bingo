import { generateDeviceId } from '@/lib/utils';

const TOKEN_KEY = 'nahsenas_token';
const DEVICE_ID_KEY = 'nahsenas_device_id';

export function getDeviceId(): string {
    let id = localStorage.getItem(DEVICE_ID_KEY);
    if (!id) {
        id = generateDeviceId();
        localStorage.setItem(DEVICE_ID_KEY, id);
    }
    return id;
}

export function getToken(): string | null {
    return localStorage.getItem(TOKEN_KEY);
}

export function setToken(token: string): void {
    localStorage.setItem(TOKEN_KEY, token);
}

export function clearAuth(): void {
    localStorage.removeItem(TOKEN_KEY);
}

export function isAuthenticated(): boolean {
    return !!getToken();
}
