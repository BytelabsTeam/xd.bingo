import type {
    AiOnboardingStep,
    AiOnboardingSystemPrompts,
    ProductSettings,
} from '@/types/admin';

export const AI_ONBOARDING_EXPORT_VERSION = 1 as const;

export interface AiOnboardingExportPayload {
    version: typeof AI_ONBOARDING_EXPORT_VERSION;
    exported_at: string;
    steps: AiOnboardingStep[];
    system_prompts: Record<
        string,
        {
            value: string | null;
            is_default: boolean;
            /** Template actually used at runtime (stored value, or built-in default). */
            effective: string;
        }
    >;
    settings: {
        ai_onboarding_photo_skippable: boolean;
        ai_onboarding_photo_analysis_enabled: boolean;
        location_geocoding_enabled: boolean;
        location_geocoding_debug: boolean;
    };
}

export function buildAiOnboardingExport(params: {
    steps: AiOnboardingStep[];
    systemPrompts: AiOnboardingSystemPrompts;
    settings: ProductSettings;
}): AiOnboardingExportPayload {
    const steps = [...params.steps].sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);

    const system_prompts: AiOnboardingExportPayload['system_prompts'] = {};
    for (const [type, entry] of Object.entries(params.systemPrompts)) {
        if (!entry) {
            continue;
        }
        system_prompts[type] = {
            value: entry.value,
            is_default: entry.is_default,
            effective: entry.value ?? entry.default ?? '',
        };
    }

    const onboarding = params.settings.onboarding;

    return {
        version: AI_ONBOARDING_EXPORT_VERSION,
        exported_at: new Date().toISOString(),
        steps,
        system_prompts,
        settings: {
            ai_onboarding_photo_skippable: onboarding.ai_onboarding_photo_skippable === true,
            ai_onboarding_photo_analysis_enabled:
                onboarding.ai_onboarding_photo_analysis_enabled !== false,
            location_geocoding_enabled: onboarding.location_geocoding_enabled !== false,
            location_geocoding_debug: onboarding.location_geocoding_debug === true,
        },
    };
}

export function aiOnboardingExportToJson(payload: AiOnboardingExportPayload): string {
    return `${JSON.stringify(payload, null, 2)}\n`;
}

export function downloadAiOnboardingExport(payload: AiOnboardingExportPayload): void {
    const stamp = payload.exported_at.slice(0, 19).replace(/[:T]/g, '-');
    const filename = `ai-onboarding-steps-${stamp}.json`;
    const content = aiOnboardingExportToJson(payload);
    const blob = new Blob([content], { type: 'application/json;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = filename;
    anchor.click();
    URL.revokeObjectURL(url);
}
