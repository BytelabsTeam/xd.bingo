import { useTranslation } from 'react-i18next';
import { Switch } from '@/components/ui/switch';
import type { MemberEventType, NotificationPreferences } from '@/types/api';

const EVENT_KEYS: MemberEventType[] = [
    'MatchFound',
    'ChatMessageReceived',
    'ChatEnded',
    'ChatRequestReceived',
    'ChatRequestUpdated',
    'LikedYou',
    'LikesMatched',
    'AnonymousMessageReceived',
    'DiscoveryListRefreshed',
    'ProfileRevealed',
    'ReferralQualified',
    'ReferralMilestoneReached',
    'AiMatchDailyReady',
    'OnboardingIncompleteReminder',
];

interface NotificationPreferencesFormProps {
    preferences: NotificationPreferences;
    onChange: (preferences: NotificationPreferences) => void;
    disabled?: boolean;
}

export function NotificationPreferencesForm({
    preferences,
    onChange,
    disabled = false,
}: NotificationPreferencesFormProps) {
    const { t } = useTranslation();

    const toggleEvent = (event: MemberEventType, enabled: boolean) => {
        onChange({
            ...preferences,
            events: { ...preferences.events, [event]: enabled },
        });
    };

    return (
        <div className="space-y-3">
            {EVENT_KEYS.map((event) => (
                <label
                    key={event}
                    className="flex items-center justify-between gap-4 rounded-xl border border-border bg-card p-4"
                >
                    <span className="text-sm font-medium">{t(`notifications.events.${event}`)}</span>
                    <Switch
                        checked={preferences.events[event] ?? true}
                        onCheckedChange={(checked) => toggleEvent(event, checked)}
                        disabled={disabled}
                    />
                </label>
            ))}
        </div>
    );
}
