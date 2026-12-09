import { Navigate, Outlet, useLocation, type Location } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { Skeleton } from '@/components/ui/skeleton';
import { postAuthRedirectPath } from '@/lib/post-auth-redirect';

export function RequireAuth() {
    const { isAuthenticated, isLoading, member } = useAuth();
    const location = useLocation();

    if (isLoading) {
        return (
            <div className="flex flex-1 flex-col gap-4 p-6">
                <Skeleton className="h-8 w-48" />
                <Skeleton className="h-32 w-full" />
                <Skeleton className="h-32 w-full" />
            </div>
        );
    }

    if (!isAuthenticated) {
        return <Navigate to="/login" state={{ from: location }} replace />;
    }

    if (!member!.onboarding_completed && location.pathname !== '/login') {
        return <Navigate to="/login" replace />;
    }

    if (member!.onboarding_completed && location.pathname === '/login') {
        return <Navigate to="/" replace />;
    }

    return <Outlet />;
}

export function RequireWelcomeChat() {
    const { isAuthenticated, isLoading, member } = useAuth();
    const location = useLocation();

    if (isLoading) {
        return (
            <div className="flex flex-1 items-center justify-center p-6">
                <Skeleton className="h-12 w-12 rounded-full" />
            </div>
        );
    }

    if (isAuthenticated && member?.onboarding_completed) {
        const from = (location.state as { from?: Location } | null)?.from;
        return (
            <Navigate
                to={postAuthRedirectPath(true, from)}
                replace
            />
        );
    }

    return <Outlet />;
}

/** @deprecated Use RequireWelcomeChat */
export function RequireGuest() {
    return <RequireWelcomeChat />;
}
