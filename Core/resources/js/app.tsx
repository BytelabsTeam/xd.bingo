import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import '@/i18n';
import '@/lib/theme';
import { registerPwaServiceWorker } from '@/lib/pwa-register';
import { AppRouter } from '@/router';
import { AuthProvider } from '@/hooks/useAuth';
import { RealtimeProvider } from '@/providers/RealtimeProvider';
import { Toaster } from '@/components/ui/toast';
import '../css/app.css';

const queryClient = new QueryClient({
    defaultOptions: {
        queries: {
            staleTime: 30_000,
            refetchOnWindowFocus: true,
        },
    },
});

registerPwaServiceWorker();

const root = document.getElementById('root');

if (root) {
    createRoot(root).render(
        <StrictMode>
            <QueryClientProvider client={queryClient}>
                <BrowserRouter>
                    <AuthProvider>
                        <RealtimeProvider>
                            <Toaster>
                                <AppRouter />
                            </Toaster>
                        </RealtimeProvider>
                    </AuthProvider>
                </BrowserRouter>
            </QueryClientProvider>
        </StrictMode>,
    );
}
