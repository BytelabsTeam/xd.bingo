/// <reference types="vite/client" />

interface ImportMetaEnv {
    readonly VITE_NAHSENAS_CORE_BASE_URL?: string;
    readonly VITE_NAHSENAS_REALTIME_HOST?: string;
    readonly VITE_NAHSENAS_REALTIME_PORT?: string;
    readonly VITE_NAHSENAS_REALTIME_SCHEME?: string;
    readonly VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT?: string;
    readonly VITE_NAHSENAS_REALTIME_KEY?: string;
    readonly VITE_BALE_MOCK?: string;
    readonly VITE_TELEGRAM_MOCK?: string;
    readonly VITE_APP_NAME?: string;
}

interface ImportMeta {
    readonly env: ImportMetaEnv;
}

declare global {
    interface Window {
        __MINIAPP_CONFIG__?: {
            defaultAvatarUrl: string;
            defaultMaleAvatarUrl: string;
            defaultFemaleAvatarUrl: string;
            deletedAvatarUrl?: string;
            appDebug: boolean;
            telegramMock: boolean;
            devUserId: string;
            telegramBotUsername?: string;
            telegramMiniAppShortName?: string;
            /** Public Core origin from host .env (overrides Vite-baked localhost). */
            coreBaseUrl?: string | null;
            realtimeHost?: string | null;
            realtimePort?: string | null;
            realtimeScheme?: string | null;
            realtimeAuthEndpoint?: string | null;
        };
        __XD_LOTTIE__?: {
            thinking: string;
            understand: string;
        };
        Telegram?: {
            WebApp: import('@/platform/telegram/types').TelegramWebApp;
        };
        Bale?: {
            WebApp: import('@/platform/telegram/types').TelegramWebApp;
        };
        JalaliBirthDateInput?: {
            defaultConstraints: { minAge: number; maxAge: number };
            parseInput: (value: string) => { year: number; month: number; day: number } | null;
            formatFromParts: (year: number, month: number, day: number) => string;
            isAllowed: (year: number, month: number, day: number, minAge: number, maxAge: number) => boolean;
            ageFromBirth: (year: number, month: number, day: number) => number;
            birthPartsFromAge: (age: number) => { year: number; month: number; day: number };
            toAsciiDigits: (value: string) => string;
            wireInput: (id: string) => void;
        };
    }
}

export {};
