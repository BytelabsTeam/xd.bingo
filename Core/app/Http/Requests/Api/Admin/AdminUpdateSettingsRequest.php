<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\ReferralAwardTrigger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminUpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'onboarding' => ['sometimes', 'array'],
            'onboarding.signup_bonus_plan_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'onboarding.ai_onboarding_fixed_questions' => ['sometimes', 'array'],
            'onboarding.ai_onboarding_fixed_questions.*' => ['string', 'max:64'],
            'onboarding.ai_onboarding_min_tags_per_type' => ['sometimes', 'array'],
            'onboarding.ai_onboarding_min_tags_per_type.*' => ['integer', 'min:0', 'max:20'],
            'onboarding.ai_onboarding_max_photos' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'onboarding.ai_onboarding_photo_skippable' => ['sometimes', 'boolean'],
            'onboarding.ai_onboarding_photo_analysis_enabled' => ['sometimes', 'boolean'],
            'onboarding.location_geocoding_enabled' => ['sometimes', 'boolean'],
            'onboarding.location_geocoding_debug' => ['sometimes', 'boolean'],
            // No hard upper cap while own-tag selection max is disabled (was max:50).
            'onboarding.own_tags_max_per_user' => ['sometimes', 'integer', 'min:1'],
            'onboarding.onboarding_incomplete_reminder_enabled' => ['sometimes', 'boolean'],
            'onboarding.onboarding_incomplete_reminder_delay_hours' => ['sometimes', 'integer', 'min:1', 'max:720'],
            'onboarding.onboarding_incomplete_reminder_interval_hours' => ['sometimes', 'integer', 'min:1', 'max:720'],
            'onboarding.onboarding_incomplete_reminder_max_repeats' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'onboarding.onboarding_incomplete_reminder_message' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'onboarding.onboarding_incomplete_reminder_button_text' => ['sometimes', 'nullable', 'string', 'max:64'],
            'referral' => ['sometimes', 'array'],
            'referral.referral_award_trigger' => ['sometimes', Rule::enum(ReferralAwardTrigger::class)],
            'referral.referral_share_url_templates' => ['sometimes', 'array'],
            'referral.referral_share_url_templates.Web' => ['sometimes', 'nullable', 'string', 'max:512'],
            'referral.referral_share_url_templates.Telegram' => ['sometimes', 'nullable', 'string', 'max:512'],
            'referral.referral_share_url_templates.Bale' => ['sometimes', 'nullable', 'string', 'max:512'],
            'referral.referral_share_url_templates.Rubika' => ['sometimes', 'nullable', 'string', 'max:512'],
            'discovery' => ['sometimes', 'array'],
            'discovery.discovery_refresh_interval_minutes' => ['sometimes', 'integer', 'min:1'],
            'discovery.discovery_active_user_window_minutes' => ['sometimes', 'integer', 'min:1'],
            'discovery.discovery_max_list_size' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'discovery.discovery_page_size' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'discovery.discovery_boost_duration_hours' => ['sometimes', 'integer', 'min:1'],
            'discovery.discovery_exhausted_cooldown_minutes' => ['sometimes', 'integer', 'min:1', 'max:525600'],
            'discovery.discovery_impression_window_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'matching' => ['sometimes', 'array'],
            'matching.match_cooldown_days' => ['sometimes', 'integer', 'min:0'],
            'matching.match_queue_weights' => ['sometimes', 'array'],
            'matching.match_queue_eligibility' => ['sometimes', 'array'],
            'matching.random_match_tag_overlap_percent' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'matching.ai_match_list_size' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'matching.ai_match_cooldown_days' => ['sometimes', 'integer', 'min:0'],
            'matching.ai_match_daily_reminder_enabled' => ['sometimes', 'boolean'],
            'matching.ai_match_daily_reminder_time' => ['sometimes', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'matching.ai_match_reminder_interval_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'matching.tag_pair_match_free_uses' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'matching.tag_pair_match_reel_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'economy' => ['sometimes', 'array'],
            'economy.verification_reward_plan_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'economy.signup_bonus_plan_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'economy.quiz_battle_winner_reward_plan_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'economy.reward_plan_code' => ['sometimes', 'string', 'max:64'],
            'integration' => ['sometimes', 'array'],
            'integration.realtime_bridge_token_ttl_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
            'chat' => ['sometimes', 'array'],
            'chat.chat_media_signed_url_expiry_enabled' => ['sometimes', 'boolean'],
            'chat.chat_media_signed_url_ttl_hours' => ['sometimes', 'integer', 'min:1', 'max:8760'],
            'chat.direct_request_max_pending_outgoing' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'chat.direct_request_ttl_hours' => ['sometimes', 'integer', 'min:1', 'max:720'],
            'chat.unmatch_system_message_fa' => ['sometimes', 'string', 'max:500'],
            'chat.unmatch_system_message_en' => ['sometimes', 'string', 'max:500'],
            'games' => ['sometimes', 'array'],
            'games.truth_or_dare_max_consecutive_picks' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'games.truth_or_dare_asked_questions_ttl_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'games.chat_ai_context_message_count' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'ai' => ['sometimes', 'array'],
            'ai.openai_base_url' => ['sometimes', 'string', 'url', 'max:500'],
            'ai.openai_api_token' => ['sometimes', 'nullable', 'string', 'max:500'],
            'ai.openai_model' => ['sometimes', 'string', 'max:100'],
            'ai.openai_vision_model' => ['sometimes', 'string', 'max:100'],
            'ai.ai_system_prompt_chat_suggest' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'ai.ai_system_prompt_tod_question' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'ai.ai_system_prompt_tag_pair_match_compatibility' => ['sometimes', 'nullable', 'string', 'max:15000'],
        ];
    }
}
