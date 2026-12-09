import { getStartParam } from '@/platform/telegram/mockTelegramWebApp';
import type { TelegramWebApp } from '@/platform/telegram/types';
import { handleStartParam } from './bootstrapController';

export function resolveStartParam(webApp: TelegramWebApp): string {
    return getStartParam(webApp);
}

export async function processStartParam(webApp: TelegramWebApp): Promise<void> {
    const param = resolveStartParam(webApp);
    await handleStartParam(param);
}
