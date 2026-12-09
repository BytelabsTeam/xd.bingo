import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { getToken } from '@/lib/auth';
import { Skeleton } from '@/components/ui/skeleton';

export function RequireAdmin() {
    const { isLoading, member } = useAuth();
    const location = useLocation();
    const hasToken = !!getToken();

    if (!hasToken) {
        return <Navigate to="/admin/login" state={{ from: location }} replace />;
    }

    if (isLoading) {
        return (
            <div className="flex min-h-dvh items-center justify-center bg-background p-8">
                <div className="w-full max-w-md space-y-4">
                    <Skeleton className="h-8 w-48" />
                    <Skeleton className="h-32 w-full" />
                    <Skeleton className="h-32 w-full" />
                </div>
            </div>
        );
    }

    if (!member?.is_admin) {
        return <Navigate to="/admin/login" state={{ from: location }} replace />;
    }

    return <Outlet />;
}
