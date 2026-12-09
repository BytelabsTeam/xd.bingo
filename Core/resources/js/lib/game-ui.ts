import type { LucideIcon } from 'lucide-react';
import {
    Flag,
    Gamepad2,
    HelpCircle,
    LayoutGrid,
    Shuffle,
    Sparkles,
    User,
    Users,
} from 'lucide-react';
import type { ChatMessageGameMetadata } from '@/types/api';
import type { TruthOrDareGameAction } from '@/types/api';

const GAMEPLAY_ACTIONS: TruthOrDareGameAction[] = [
    'choose_category',
    'reshuffle',
    'answered',
    'continue',
];

export function hasGameplayActions(actions: string[]): boolean {
    return actions.some((action) => GAMEPLAY_ACTIONS.includes(action as TruthOrDareGameAction));
}

export function isGameSystemMessage(systemEvent: string | null | undefined): boolean {
    return (systemEvent?.startsWith('Tod') || systemEvent?.startsWith('Qb')) ?? false;
}

export function resolveGameMessageBody(
    metadata: ChatMessageGameMetadata | Record<string, unknown> | null | undefined,
    fallbackBody: string | null | undefined,
    locale: string,
): string {
    if (!metadata || typeof metadata !== 'object') {
        return fallbackBody ?? '';
    }

    const meta = metadata as ChatMessageGameMetadata;
    const localized =
        locale === 'fa'
            ? (meta.body_fa ?? meta.body_en)
            : (meta.body_en ?? meta.body_fa);

    return localized ?? fallbackBody ?? '';
}

export function getGameMessageEventIcon(
    event: string | null | undefined,
    aiGenerated?: boolean,
): LucideIcon {
    if (aiGenerated) {
        return Sparkles;
    }

    switch (event) {
        case 'GameStarted':
            return Gamepad2;
        case 'CategoryChosen':
            return LayoutGrid;
        case 'QuestionPresented':
            return HelpCircle;
        case 'QuestionReshuffled':
            return Shuffle;
        case 'PlayerTurn':
            return User;
        case 'RolesAssigned':
            return Users;
        case 'AiQuestionAsked':
            return Sparkles;
        case 'GameEnded':
            return Flag;
        default:
            return Gamepad2;
    }
}
