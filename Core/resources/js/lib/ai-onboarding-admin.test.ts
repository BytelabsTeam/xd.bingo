import { describe, expect, it } from 'vitest';
import {
    placeholderKeysForGuide,
    stepDisplayTitle,
    stepHasCustomCopy,
    stepUsesAi,
    SYSTEM_PROMPT_TYPES,
} from '@/lib/ai-onboarding-admin';
import type { AiOnboardingPlaceholderGuide, AiOnboardingStep } from '@/types/admin';

const guide: AiOnboardingPlaceholderGuide = {
    system_prompts: {
        location: [{ key: 'locale', example: 'fa' }],
        extract_self_soft: [{ key: 'catalog', example: [{ id: 12, name: 'اجتماعی', type: 'Personality' }] }],
        extract_desired_appearance: [{ key: 'appearance_groups', example: [] }],
        extract_desired_soft: [{ key: 'match_preview', example: '[liked] خونگرم' }],
        profile_text_self_analysis: [],
        profile_text_desired_analysis: [],
    },
    step_copy: [{ key: 'name', example: 'سارا' }],
};

function step(partial: Partial<AiOnboardingStep> & Pick<AiOnboardingStep, 'kind'>): AiOnboardingStep {
    return {
        id: 1,
        key: 'test',
        title: null,
        kind: partial.kind,
        tag_type: null,
        tag_types: [],
        assignment_type: null,
        enabled: true,
        sort_order: 0,
        prompts: null,
        hardcoded_messages: null,
        extraction_config: null,
        created_at: '',
        updated_at: '',
        ...partial,
    };
}

describe('SYSTEM_PROMPT_TYPES', () => {
    it('lists location and drain prompts only', () => {
        expect(SYSTEM_PROMPT_TYPES).not.toContain('tag_message');
        expect(SYSTEM_PROMPT_TYPES).not.toContain('behavior_synthesis');
        expect(SYSTEM_PROMPT_TYPES).toContain('location');
        expect(SYSTEM_PROMPT_TYPES).toContain('extract_self_soft');
        expect(SYSTEM_PROMPT_TYPES).toContain('extract_desired_appearance');
        expect(SYSTEM_PROMPT_TYPES).toContain('extract_desired_soft');
        expect(SYSTEM_PROMPT_TYPES).not.toContain('extract_tags');
    });
});

describe('stepUsesAi', () => {
    it('marks location and behavior_synthesis only', () => {
        expect(stepUsesAi('location')).toBe(true);
        expect(stepUsesAi('behavior_synthesis')).toBe(true);
        expect(stepUsesAi('tag_collection')).toBe(false);
        expect(stepUsesAi('hardcoded_message')).toBe(false);
        expect(stepUsesAi('confirm')).toBe(false);
    });
});

describe('placeholderKeysForGuide', () => {
    it('returns step_copy keys', () => {
        expect(placeholderKeysForGuide(guide, 'step_copy')).toEqual(['name']);
    });

    it('returns operation-specific keys', () => {
        expect(placeholderKeysForGuide(guide, 'location')).toEqual(['locale']);
    });
});

describe('stepHasCustomCopy', () => {
    it('detects non-empty prompt copy', () => {
        const s = step({
            kind: 'location',
            prompts: { intro: { fa: 'سلام', en: '' } },
        });
        expect(stepHasCustomCopy(s)).toBe(true);
    });
});

describe('stepDisplayTitle', () => {
    it('prefers locale title then falls back to key', () => {
        expect(
            stepDisplayTitle(
                { key: 'location', title: { fa: 'مکان', en: 'Location' } },
                'fa',
            ),
        ).toBe('مکان');
        expect(
            stepDisplayTitle(
                { key: 'location', title: { fa: '', en: 'Location' } },
                'fa',
            ),
        ).toBe('Location');
        expect(stepDisplayTitle({ key: 'location', title: null }, 'fa')).toBe('location');
    });
});
