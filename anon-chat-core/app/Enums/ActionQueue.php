<?php

namespace App\Enums;

enum ActionQueue: string
{
    case MatchingRandomMatchProcess = 'core_matching_random_match_process';
    case IntegrationWebhookDispatch = 'core_integration_webhook_dispatch';
    case DirectRequestExpire = 'core_direct_request_expire';
    case AdminBroadcastDeliver = 'core_admin_broadcast_deliver';
    case AiMatchDailyReminder = 'core_ai_match_daily_reminder';
    case OnboardingIncompleteReminder = 'core_onboarding_incomplete_reminder';
    case OnboardingTagExtraction = 'core_onboarding_tag_extraction';
    case RealtimeBroadcast = 'core_realtime_broadcast';
    case ChatColdSideEffects = 'core_chat_cold_side_effects';
    case MatchingTruthOrDareProcess = 'core_matching_truth_or_dare_process';
    case MatchingQuizBattleProcess = 'core_matching_quiz_battle_process';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $queue): string => $queue->value,
            self::cases(),
        );
    }

    public static function listenOrder(): string
    {
        return implode(',', self::values());
    }
}
