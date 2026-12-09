<?php

namespace App\Enums;

enum PlanFeatureKey: string
{
    case DiscoveryProfiles = 'discovery_profiles';
    case DiscoveryBoostDays = 'discovery_boost_days';
    case LikeSend = 'like_send';
    case LikeUnlock = 'like_unlock';
    case ProfileViewUnlock = 'profile_view_unlock';
    case DirectMessage = 'direct_message';
    case TagPairMatch = 'tag_pair_match';
    case ChatAiSuggest = 'chat_ai_suggest';
    case TruthOrDare = 'truth_or_dare';
    case QuizBattle = 'quiz_battle';

    public function defaultQuotaPeriod(): PlanQuotaPeriod
    {
        return match ($this) {
            self::DiscoveryProfiles,
            self::LikeSend,
            self::DirectMessage => PlanQuotaPeriod::DiscoveryPeriod,
            self::DiscoveryBoostDays,
            self::LikeUnlock,
            self::ProfileViewUnlock,
            self::TagPairMatch => PlanQuotaPeriod::Subscription,
            self::ChatAiSuggest,
            self::TruthOrDare,
            self::QuizBattle => PlanQuotaPeriod::None,
        };
    }
}
