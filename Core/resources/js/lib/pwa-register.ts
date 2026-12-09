import { registerSW } from 'virtual:pwa-register';

let updateSW: ((reloadPage?: boolean) => Promise<void>) | undefined;

export function registerPwaServiceWorker(): void {
    if (import.meta.env.PROD) {
        updateSW = registerSW({
            immediate: true,
            onNeedRefresh() {
                void updateSW?.(true);
            },
        });
    }
}

export function getPwaUpdateHandler(): ((reloadPage?: boolean) => Promise<void>) | undefined {
    return updateSW;
}
