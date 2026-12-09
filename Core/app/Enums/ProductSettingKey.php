<?php

namespace App\Enums;

enum ProductSettingKey: string
{
    /** Unused leftover; kept so historical migrations compile. */
    case InitWalletBalanceCoins = 'init_wallet_balance_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case RevealRandomMatchProfileCoins = 'reveal_random_match_profile_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case DiscoveryListNextPageCoins = 'discovery_list_next_page_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case VerificationRewardCoins = 'verification_reward_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case ProfileCompletionRewardCoins = 'profile_completion_reward_coins';
    case DiscoveryRefreshIntervalMinutes = 'discovery_refresh_interval_minutes';
    case DiscoveryActiveUserWindowMinutes = 'discovery_active_user_window_minutes';
    case DiscoveryMaxListSize = 'discovery_max_list_size';
    case DiscoveryPageSize = 'discovery_page_size';
    /** Unused leftover; kept so historical migrations compile. */
    case DiscoveryBoostCoins = 'discovery_boost_coins';
    case DiscoveryBoostDurationHours = 'discovery_boost_duration_hours';
    /** Unused leftover (contract 11.0.1); PaidBoost is live and non-probabilistic. */
    case DiscoveryBoostAppearPercent = 'discovery_boost_appear_percent';
    /** Unused leftover (contract 11.0.1); all eligible PaidBoosts prepend page 1. */
    case DiscoveryBoostMaxPerPage = 'discovery_boost_max_per_page';
    /** Per-viewer exhausted-deck cooldown (minutes). Default 120. */
    case DiscoveryExhaustedCooldownMinutes = 'discovery_exhausted_cooldown_minutes';
    /** Rolling window for Discovery impression soft-demote counts (days). Default 7. */
    case DiscoveryImpressionWindowDays = 'discovery_impression_window_days';
    /** Unused leftover; kept so historical migrations compile. */
    case DiscoveryCooldownReappearPercent = 'discovery_cooldown_reappear_percent';
    /** Unused leftover; kept so historical migrations compile. */
    case DiscoveryVerifiedBoostWeight = 'discovery_verified_boost_weight';
    /** Unused leftover; kept so historical migrations compile. */
    case DiscoverySaturationRequestThreshold = 'discovery_saturation_request_threshold';
    /** Unused leftover; kept so historical migrations compile. */
    case DiscoveryRankingMode = 'discovery_ranking_mode';
    /** Unused leftover; kept so historical migrations compile. */
    case DiscoveryCandidatePoolSize = 'discovery_candidate_pool_size';
    /** Unused leftover; kept so historical migrations compile. */
    case DiscoveryLowInboundThreshold = 'discovery_low_inbound_threshold';
    /** Unused leftover; kept so historical migrations compile. */
    case ReferralReferrerRewardCoins = 'referral_referrer_reward_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case ReferralRefereeBonusCoins = 'referral_referee_bonus_coins';
    case ReferralAwardTrigger = 'referral_award_trigger';
    case ReferralShareUrlTemplates = 'referral_share_url_templates';
    case MatchCooldownDays = 'match_cooldown_days';
    case MatchQueueWeights = 'match_queue_weights';
    case MatchQueueEligibility = 'match_queue_eligibility';
    case DirectRequestTtlHours = 'direct_request_ttl_hours';
    case DirectRequestMaxPendingOutgoing = 'direct_request_max_pending_outgoing';
    /** Unused leftover; kept so historical migrations compile. */
    case ChatRequestToMemberCoins = 'chat_request_to_member_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case ChatRequestToVerifiedMemberCoins = 'chat_request_to_verified_member_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case ChatRequestAcceptToMemberCoins = 'chat_request_accept_to_member_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case ChatRequestAcceptToVerifiedMemberCoins = 'chat_request_accept_to_verified_member_coins';
    case ChatRequestAcceptGenderExempt = 'chat_request_accept_gender_exempt';
    /** Unused leftover; kept so historical migrations compile. */
    case RandomMatchQueueJoinCoins = 'random_match_queue_join_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case DirectMessageToMemberCoins = 'direct_message_to_member_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case DirectMessageToVerifiedMemberCoins = 'direct_message_to_verified_member_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case DirectMessageToMemberCoinsByGender = 'direct_message_to_member_coins_by_gender';
    /** Unused leftover; kept so historical migrations compile. */
    case DirectMessageToVerifiedMemberCoinsByGender = 'direct_message_to_verified_member_coins_by_gender';
    case OpenAiBaseUrl = 'openai_base_url';
    case OpenAiApiToken = 'openai_api_token';
    case OpenAiModel = 'openai_model';
    case OpenAiVisionModel = 'openai_vision_model';
    case AiOnboardingFixedQuestions = 'ai_onboarding_fixed_questions';
    case AiOnboardingMinTagsPerType = 'ai_onboarding_min_tags_per_type';
    case RandomMatchTagOverlapPercent = 'random_match_tag_overlap_percent';
    case AiOnboardingMaxPhotos = 'ai_onboarding_max_photos';
    case AiOnboardingPhotoSkippable = 'ai_onboarding_photo_skippable';
    case AiOnboardingPhotoAnalysisEnabled = 'ai_onboarding_photo_analysis_enabled';
    /** Catalog + Nominatim verification during onboarding location step. */
    case LocationGeocodingEnabled = 'location_geocoding_enabled';
    /** Expose Nominatim/catalog trace as geocoding_debug on ai-onboarding API (admin toggle). */
    case LocationGeocodingDebug = 'location_geocoding_debug';
    case OnboardingIncompleteReminderEnabled = 'onboarding_incomplete_reminder_enabled';
    case OnboardingIncompleteReminderDelayHours = 'onboarding_incomplete_reminder_delay_hours';
    case OnboardingIncompleteReminderIntervalHours = 'onboarding_incomplete_reminder_interval_hours';
    case OnboardingIncompleteReminderMaxRepeats = 'onboarding_incomplete_reminder_max_repeats';
    case OnboardingIncompleteReminderMessage = 'onboarding_incomplete_reminder_message';
    case OnboardingIncompleteReminderButtonText = 'onboarding_incomplete_reminder_button_text';
    case AiSystemPromptLocation = 'ai_system_prompt_location';
    case AiSystemPromptExtractSelfSoft = 'ai_system_prompt_extract_self_soft';
    case AiSystemPromptExtractDesiredAppearance = 'ai_system_prompt_extract_desired_appearance';
    case AiSystemPromptExtractDesiredSoft = 'ai_system_prompt_extract_desired_soft';
    case AiSystemPromptProfileTextSelfAnalysis = 'ai_system_prompt_profile_text_self_analysis';
    case AiSystemPromptProfileTextDesiredAnalysis = 'ai_system_prompt_profile_text_desired_analysis';
    /** Unused leftover; kept so historical migrations compile. */
    case AiMatchUnlockProfileCoins = 'ai_match_unlock_profile_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case LikeSendCoinsByGender = 'like_send_coins_by_gender';
    /** Unused leftover; kept so historical migrations compile. */
    case LikeUnlockCoinsByGender = 'like_unlock_coins_by_gender';
    case LikeMatchSystemMessageFa = 'like_match_system_message_fa';
    case LikeMatchSystemMessageEn = 'like_match_system_message_en';
    /** Unused leftover; kept so historical migrations compile. */
    case ProfileViewUnlockCoinsByGender = 'profile_view_unlock_coins_by_gender';
    case AiMatchListSize = 'ai_match_list_size';
    case AiMatchCooldownDays = 'ai_match_cooldown_days';
    case AiMatchDailyReminderEnabled = 'ai_match_daily_reminder_enabled';
    case AiMatchDailyReminderTime = 'ai_match_daily_reminder_time';
    case AiMatchReminderIntervalDays = 'ai_match_reminder_interval_days';
    case UnmatchSystemMessageFa = 'unmatch_system_message_fa';
    case UnmatchSystemMessageEn = 'unmatch_system_message_en';
    case BlockSystemMessageFa = 'block_system_message_fa';
    case BlockSystemMessageEn = 'block_system_message_en';
    case RealtimeBridgeTokenTtlHours = 'realtime_bridge_token_ttl_hours';
    case ChatMediaSignedUrlExpiryEnabled = 'chat_media_signed_url_expiry_enabled';
    case ChatMediaSignedUrlTtlHours = 'chat_media_signed_url_ttl_hours';
    /** Unused leftover; kept so historical migrations compile. */
    case TruthOrDareStartCoins = 'truth_or_dare_start_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case TruthOrDareQueueJoinCoins = 'truth_or_dare_queue_join_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case ChatAiSuggestMessageCoins = 'chat_ai_suggest_message_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case TruthOrDareAiAskCoins = 'truth_or_dare_ai_ask_coins';
    case TruthOrDareMaxConsecutivePicks = 'truth_or_dare_max_consecutive_picks';
    case TruthOrDareAskedQuestionsTtlDays = 'truth_or_dare_asked_questions_ttl_days';
    /** Unused leftover; kept so historical migrations compile. */
    case QuizBattleStartCoins = 'quiz_battle_start_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case QuizBattleQueueJoinCoinsByGender = 'quiz_battle_queue_join_coins_by_gender';
    /** Unused leftover; kept so historical migrations compile. */
    case QuizBattleCategoryRerollCoins = 'quiz_battle_category_reroll_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case QuizBattleRevealAnswerCoins = 'quiz_battle_reveal_answer_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case QuizBattleRemoveTwoCoins = 'quiz_battle_remove_two_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case QuizBattleWinnerRewardCoins = 'quiz_battle_winner_reward_coins';
    case QuizBattleEndCtaMessageFa = 'quiz_battle_end_cta_message_fa';
    case QuizBattleEndCtaMessageEn = 'quiz_battle_end_cta_message_en';
    case ChatAiContextMessageCount = 'chat_ai_context_message_count';
    case AiSystemPromptChatSuggest = 'ai_system_prompt_chat_suggest';
    case AiSystemPromptTodQuestion = 'ai_system_prompt_tod_question';
    case AiSystemPromptTagPairMatchCompatibility = 'ai_system_prompt_tag_pair_match_compatibility';
    case FeaturesEnabled = 'features_enabled';
    case GamesEnabled = 'games_enabled';
    /** Unused leftover; kept so historical migrations compile. */
    case MemberSearchBaseCoins = 'member_search_base_coins';
    /** Unused leftover; kept so historical migrations compile. */
    case MemberSearchMaxResults = 'member_search_max_results';
    /** Unused leftover; kept so historical migrations compile. */
    case MemberSearchResultTtlMinutes = 'member_search_result_ttl_minutes';
    /** Unused leftover; kept so historical migrations compile. */
    case MemberSearchRefundOnEmpty = 'member_search_refund_on_empty';
    /** Unused leftover; kept so historical migrations compile. */
    case MemberSearchActiveWithinDays = 'member_search_active_within_days';
    case OwnTagsMaxPerUser = 'own_tags_max_per_user';
    case TagPairMatchFreeUses = 'tag_pair_match_free_uses';
    /** Unused leftover; kept so historical migrations compile. */
    case TagPairMatchRunCoins = 'tag_pair_match_run_coins';
    case TagPairMatchReelSize = 'tag_pair_match_reel_size';
    case VerificationRewardPlanDays = 'verification_reward_plan_days';
    /** Unused leftover; profile completion no longer grants plan days (contract 11.0.0). */
    case ProfileCompletionRewardPlanDays = 'profile_completion_reward_plan_days';
    case SignupBonusPlanDays = 'signup_bonus_plan_days';
    /** Unused leftover; kept so historical migrations/seeders compile. */
    case ReferralReferrerRewardPlanDays = 'referral_referrer_reward_plan_days';
    /** Unused leftover; kept so historical migrations/seeders compile. */
    case ReferralRefereeBonusPlanDays = 'referral_referee_bonus_plan_days';
    case ReferralMilestoneProgramStartedAt = 'referral_milestone_program_started_at';
    case QuizBattleWinnerRewardPlanDays = 'quiz_battle_winner_reward_plan_days';
    case RewardPlanCode = 'reward_plan_code';

    /** @return list<self> */
    public static function featureFlagKeys(): array
    {
        return [
            self::FeaturesEnabled,
            self::GamesEnabled,
        ];
    }

    /** @return list<self> */
    public static function gamesKeys(): array
    {
        return [
            self::TruthOrDareMaxConsecutivePicks,
            self::TruthOrDareAskedQuestionsTtlDays,
            self::ChatAiContextMessageCount,
        ];
    }

    /** @return list<self> */
    public static function aiChatPromptKeys(): array
    {
        return [
            self::AiSystemPromptChatSuggest,
            self::AiSystemPromptTodQuestion,
            self::AiSystemPromptTagPairMatchCompatibility,
        ];
    }

    /** @return list<self> */
    public static function chatKeys(): array
    {
        return [
            self::ChatMediaSignedUrlExpiryEnabled,
            self::ChatMediaSignedUrlTtlHours,
            self::DirectRequestMaxPendingOutgoing,
            self::DirectRequestTtlHours,
            self::LikeMatchSystemMessageFa,
            self::LikeMatchSystemMessageEn,
            self::UnmatchSystemMessageFa,
            self::UnmatchSystemMessageEn,
            self::BlockSystemMessageFa,
            self::BlockSystemMessageEn,
            self::QuizBattleEndCtaMessageFa,
            self::QuizBattleEndCtaMessageEn,
        ];
    }

    /** @return list<self> */
    public static function integrationKeys(): array
    {
        return [
            self::RealtimeBridgeTokenTtlHours,
        ];
    }

    /** @return list<self> */
    public static function onboardingKeys(): array
    {
        return [
            self::SignupBonusPlanDays,
            self::AiOnboardingFixedQuestions,
            self::AiOnboardingMinTagsPerType,
            self::AiOnboardingMaxPhotos,
            self::AiOnboardingPhotoSkippable,
            self::AiOnboardingPhotoAnalysisEnabled,
            self::LocationGeocodingEnabled,
            self::LocationGeocodingDebug,
            self::OwnTagsMaxPerUser,
            self::OnboardingIncompleteReminderEnabled,
            self::OnboardingIncompleteReminderDelayHours,
            self::OnboardingIncompleteReminderIntervalHours,
            self::OnboardingIncompleteReminderMaxRepeats,
            self::OnboardingIncompleteReminderMessage,
            self::OnboardingIncompleteReminderButtonText,
        ];
    }

    /** @return list<self> */
    public static function referralKeys(): array
    {
        return [
            self::ReferralAwardTrigger,
            self::ReferralShareUrlTemplates,
            self::ReferralMilestoneProgramStartedAt,
        ];
    }

    /** @return list<self> */
    public static function discoveryKeys(): array
    {
        return [
            self::DiscoveryRefreshIntervalMinutes,
            self::DiscoveryActiveUserWindowMinutes,
            self::DiscoveryMaxListSize,
            self::DiscoveryPageSize,
            self::DiscoveryBoostDurationHours,
            self::DiscoveryExhaustedCooldownMinutes,
            self::DiscoveryImpressionWindowDays,
        ];
    }

    /** @return list<self> */
    public static function matchingKeys(): array
    {
        return [
            self::MatchCooldownDays,
            self::MatchQueueWeights,
            self::MatchQueueEligibility,
            self::RandomMatchTagOverlapPercent,
            self::AiMatchListSize,
            self::AiMatchCooldownDays,
            self::AiMatchDailyReminderEnabled,
            self::AiMatchDailyReminderTime,
            self::AiMatchReminderIntervalDays,
            self::TagPairMatchFreeUses,
            self::TagPairMatchReelSize,
        ];
    }

    /** @return list<self> */
    public static function aiKeys(): array
    {
        return [
            self::OpenAiBaseUrl,
            self::OpenAiApiToken,
            self::OpenAiModel,
            self::OpenAiVisionModel,
        ];
    }

    /** @return list<self> */
    public static function aiOnboardingSystemPromptKeys(): array
    {
        return [
            self::AiSystemPromptLocation,
            self::AiSystemPromptExtractSelfSoft,
            self::AiSystemPromptExtractDesiredAppearance,
            self::AiSystemPromptExtractDesiredSoft,
            self::AiSystemPromptProfileTextSelfAnalysis,
            self::AiSystemPromptProfileTextDesiredAnalysis,
        ];
    }

    /** @return list<self> */
    public static function economyKeys(): array
    {
        return [
            self::VerificationRewardPlanDays,
            self::SignupBonusPlanDays,
            self::QuizBattleWinnerRewardPlanDays,
            self::RewardPlanCode,
        ];
    }
}
