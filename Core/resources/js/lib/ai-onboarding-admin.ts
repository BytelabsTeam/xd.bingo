import type {
    AiOnboardingPlaceholderGuide,
    AiOnboardingStep,
    AiOnboardingStepKind,
    AiOnboardingSystemPromptType,
} from '@/types/admin';

/** Global system prompts still used at runtime (location + end-of-flow drain). */
export const SYSTEM_PROMPT_TYPES: AiOnboardingSystemPromptType[] = [
    'location',
    'extract_self_soft',
    'extract_desired_appearance',
    'extract_desired_soft',
    'profile_text_self_analysis',
    'profile_text_desired_analysis',
];

/**
 * Steps that trigger an LLM call in the live product.
 * - location: extract-only city/country resolve during onboarding
 * - behavior_synthesis: queues catalog tag extract + profile text (no wait)
 */
export function stepUsesAi(kind: AiOnboardingStepKind): boolean {
    return kind === 'location' || kind === 'behavior_synthesis';
}

export function placeholderKeysForGuide(
    guide: AiOnboardingPlaceholderGuide | undefined,
    scope: 'step_copy' | AiOnboardingSystemPromptType,
): string[] {
    if (!guide) {
        return [];
    }
    if (scope === 'step_copy') {
        return guide.step_copy.map((item) => item.key);
    }
    return (guide.system_prompts[scope] ?? []).map((item) => item.key);
}

export function stepHasCustomCopy(step: AiOnboardingStep): boolean {
    const prompts = step.prompts ?? {};
    return Object.values(prompts).some(
        (locales) => (locales.fa?.trim() ?? '') !== '' || (locales.en?.trim() ?? '') !== '',
    );
}

/** Prefer locale title, then the other locale, then machine key. */
export function stepDisplayTitle(
    step: Pick<AiOnboardingStep, 'key' | 'title'>,
    locale: string = 'fa',
): string {
    const primary = locale.startsWith('fa') ? 'fa' : 'en';
    const secondary = primary === 'fa' ? 'en' : 'fa';
    const fromPrimary = step.title?.[primary]?.trim() ?? '';
    if (fromPrimary !== '') {
        return fromPrimary;
    }
    const fromSecondary = step.title?.[secondary]?.trim() ?? '';
    if (fromSecondary !== '') {
        return fromSecondary;
    }
    return step.key;
}
