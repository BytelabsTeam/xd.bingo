import type { Location } from 'react-router-dom';

export function postAuthRedirectPath(
    onboardingCompleted: boolean,
    from?: Location | null,
): string {
    if (!onboardingCompleted) {
        return '/login';
    }
    if (from?.pathname && from.pathname !== '/login') {
        return `${from.pathname}${from.search}${from.hash}`;
    }
    return '/tag-match';
}
