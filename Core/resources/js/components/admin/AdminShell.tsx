import { Outlet } from 'react-router-dom';
import { AdminHeader } from '@/components/admin/AdminHeader';
import { AdminSidebar } from '@/components/admin/AdminSidebar';
import { TooltipProvider } from '@/components/ui/tooltip';

export function AdminShell() {
    return (
        <TooltipProvider delayDuration={200}>
            <div className="flex h-dvh max-h-dvh flex-col overflow-hidden bg-background lg:flex-row">
                <AdminSidebar />
                <div className="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
                    <AdminHeader sticky />
                    <main className="flex min-h-0 flex-1 flex-col overflow-y-auto p-4 lg:p-8">
                        <div className="mx-auto w-full max-w-6xl">
                            <Outlet />
                        </div>
                    </main>
                </div>
            </div>
        </TooltipProvider>
    );
}
