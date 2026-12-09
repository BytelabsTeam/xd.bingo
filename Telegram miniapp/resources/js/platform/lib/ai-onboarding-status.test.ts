import { describe, expect, it } from 'vitest';
import {
    buildDisplayMessages,
    countPendingTailMessages,
    extractPendingAssistantReplies,
    findNewAssistantTexts,
    shouldRecoverEmptyTurn,
    statusHasAssistantTurn,
} from '@/platform/lib/ai-onboarding-status';
import type { AiOnboardingMessage, AiOnboardingStatus } from '@/platform/api/types';

function msg(role: 'user' | 'assistant', content: string): AiOnboardingMessage {
    return { role, content };
}

function status(
    messages: AiOnboardingMessage[],
    overrides: Partial<AiOnboardingStatus> = {},
): AiOnboardingStatus {
    return {
        session_id: 1,
        status: 'InProgress',
        onboarding_completed: false,
        conversation_phase: null,
        missing_requirements: [],
        messages,
        last_reply: null,
        pending_replies: [],
        pending_location: null,
        awaiting_location_confirmation: false,
        quick_replies: [],
        choice_options: [],
        nearby_match_estimate: null,
        photos: [],
        photo_step_active: false,
        photo_skippable: false,
        photo_skipped: false,
        behavior_synthesis_pending: false,
        profile_text_synthesis_pending: false,
        match_preview: null,
        tags: { self: [], desired: [] },
        ...overrides,
    };
}

describe('extractPendingAssistantReplies', () => {
    it('filters blank pending strings', () => {
        expect(
            extractPendingAssistantReplies(
                status([], { pending_replies: ['  hello  ', '', '   '] }),
            ),
        ).toEqual(['  hello  ']);
    });
});

describe('countPendingTailMessages', () => {
    it('matches one pending tag ask after location confirm', () => {
        const tagAsk = 'خودت رو چطور توصیف می‌کنی؟';
        const messages = [
            msg('assistant', 'opening'),
            msg('user', 'تهران'),
            msg('assistant', 'شهر تهران؟'),
            msg('user', 'بله'),
            msg('assistant', tagAsk),
        ];

        expect(countPendingTailMessages(messages, [tagAsk])).toBe(1);
    });

    it('matches two-item pending bundle (hardcoded + tag)', () => {
        const hardcoded = 'بریم سراغ خودت!';
        const tagAsk = 'اولین سوال تگ';
        const messages = [
            msg('user', 'بله'),
            msg('assistant', hardcoded),
            msg('assistant', tagAsk),
        ];

        expect(countPendingTailMessages(messages, [hardcoded, tagAsk])).toBe(2);
    });

    it('does not drop user message when tail is misaligned', () => {
        const messages = [
            msg('assistant', 'confirm?'),
            msg('user', 'بله'),
        ];
        const pending = ['next question not in messages yet'];

        expect(countPendingTailMessages(messages, pending)).toBe(0);
    });
});

describe('buildDisplayMessages', () => {
    it('keeps user بله visible while one assistant reply is pending', () => {
        const tagAsk = 'خودت رو چطور توصیف می‌کنی؟';
        const messages = [
            msg('assistant', 'confirm?'),
            msg('user', 'بله'),
            msg('assistant', tagAsk),
        ];

        expect(buildDisplayMessages(messages, [tagAsk])).toEqual([
            msg('assistant', 'confirm?'),
            msg('user', 'بله'),
        ]);
    });

    it('returns full transcript when pending is empty', () => {
        const messages = [msg('assistant', 'hi'), msg('user', 'hello')];
        expect(buildDisplayMessages(messages, [])).toEqual(messages);
    });
});

describe('findNewAssistantTexts', () => {
    it('detects new assistant rows when pending_replies is empty', () => {
        const prev = [msg('assistant', 'hi'), msg('user', 'answer')];
        const next = [...prev, msg('assistant', 'follow up')];

        expect(findNewAssistantTexts(prev, next)).toEqual(['follow up']);
    });
});

describe('statusHasAssistantTurn', () => {
    it('returns true when pending_replies is set', () => {
        expect(
            statusHasAssistantTurn(
                status([], { pending_replies: ['next'], last_reply: 'next' }),
            ),
        ).toBe(true);
    });

    it('returns true when messages grew with assistant content only via diff', () => {
        const prev = status([msg('user', 'بله')]);
        const next = status([msg('user', 'بله'), msg('assistant', 'next')]);

        expect(statusHasAssistantTurn(next, prev.messages)).toBe(true);
    });
});

describe('shouldRecoverEmptyTurn', () => {
    it('requests recovery when location cleared without assistant turn', () => {
        const prev = status([msg('user', 'تهران')], {
            awaiting_location_confirmation: true,
            conversation_phase: 'location_confirm',
        });
        const next = status([msg('user', 'تهران'), msg('user', 'بله')], {
            awaiting_location_confirmation: false,
            conversation_phase: 'self_tags_block_1',
        });

        expect(shouldRecoverEmptyTurn(prev, next)).toBe(true);
    });

    it('does not recover when pending_replies present', () => {
        const prev = status([], { conversation_phase: 'location' });
        const next = status([], {
            conversation_phase: 'self_tags_block_1',
            pending_replies: ['ask'],
            last_reply: 'ask',
        });

        expect(shouldRecoverEmptyTurn(prev, next)).toBe(false);
    });
});
