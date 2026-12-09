import { SharedArray } from 'k6/data';

const bootstrap = new SharedArray('bootstrap', () => {
    const raw = open('/stress-test/logs/bootstrap-state.json');
    return JSON.parse(raw).users;
});

export function getUserForVu(vu) {
    const index = (vu - 1) % bootstrap.length;
    return bootstrap[index];
}

export function authHeaders(user) {
    const authMode = (__ENV.AUTH_MODE || 'local').toLowerCase();

    if (authMode === 'local') {
        return {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${user.token}`,
        };
    }

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        Authorization: `Bearer ${__ENV.INTEGRATION_SECRET}`,
        'X-Acting-External-User-Id': user.external_user_id,
    };
}

export function userCount() {
    return bootstrap.length;
}
