import { Outlet, useLocation } from 'react-router-dom';
import { BottomNav } from '@/components/layout/BottomNav';
import { cn } from '@/lib/utils';

interface AppShellProps {
    showNav?: boolean;
    className?: string;
}

export function AppShell({ showNav = true, className }: AppShellProps) {
    const location = useLocation();
    const hideNav =
        (location.pathname.startsWith('/chat/') || location.pathname === '/chat/random') ||
        location.pathname.startsWith('/games/truth-or-dare/queue') ||
        location.pathname.startsWith('/anonymous-link/thread') ||
        location.pathname === '/login' ||
        location.pathname === '/onboarding';

    return (
        <div className="mx-auto flex h-dvh w-full max-w-[430px] flex-col bg-background shadow-xl shadow-black/5">
            <main className={cn('flex min-h-0 flex-1 flex-col overflow-hidden', className)}>
                <Outlet />
            </main>
            {showNav && !hideNav && <BottomNav />}
        </div>
    );
}
