<?php

namespace Database\Seeders;

use App\Enums\ProductFeature;
use App\Enums\ProductGame;
use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Seeder;

class ProductSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ProductSettingKey::SignupBonusPlanDays->value => 0,
            ProductSettingKey::VerificationRewardPlanDays->value => 3,
            ProductSettingKey::QuizBattleWinnerRewardPlanDays->value => 0,
            ProductSettingKey::RewardPlanCode->value => 'pro',
            ProductSettingKey::DiscoveryRefreshIntervalMinutes->value => 1440,
            ProductSettingKey::DiscoveryActiveUserWindowMinutes->value => 15,
            ProductSettingKey::DiscoveryMaxListSize->value => 200,
            ProductSettingKey::DiscoveryPageSize->value => 50,
            ProductSettingKey::DiscoveryCooldownReappearPercent->value => 10,
            ProductSettingKey::DiscoveryExhaustedCooldownMinutes->value => 1440,
            ProductSettingKey::DiscoveryImpressionWindowDays->value => 7,
            ProductSettingKey::DiscoveryBoostDurationHours->value => 24,
            ProductSettingKey::DiscoveryBoostAppearPercent->value => 30,
            ProductSettingKey::DiscoveryBoostMaxPerPage->value => 3,
            ProductSettingKey::ReferralAwardTrigger->value => 'onboarding_completed',
            ProductSettingKey::ReferralShareUrlTemplates->value => [
                'Web' => '{app_url}/invite/{code}',
                'Telegram' => '',
                'Bale' => '',
                'Rubika' => '',
            ],
            ProductSettingKey::MatchCooldownDays->value => (int) config('nahsenas.match_cooldown_days', 7),
            ProductSettingKey::MatchQueueWeights->value => [
                'province' => 50,
                'city' => 30,
                'verified' => 5,
                'completeness' => 3,
            ],
            ProductSettingKey::MatchQueueEligibility->value => [
                'Anyone' => ['gender' => false],
                'MaleOnly' => ['gender' => true],
                'FemaleOnly' => ['gender' => true],
            ],
            ProductSettingKey::DirectRequestMaxPendingOutgoing->value => 3,
            ProductSettingKey::DirectRequestTtlHours->value => 48,
            ProductSettingKey::OpenAiBaseUrl->value => config('nahsenas.openai.base_url', 'https://api.openai.com/v1'),
            ProductSettingKey::OpenAiApiToken->value => null,
            ProductSettingKey::OpenAiModel->value => config('nahsenas.openai.model', 'gpt-4o'),
            ProductSettingKey::OpenAiVisionModel->value => config('nahsenas.openai.vision_model', 'gpt-4o'),
            ProductSettingKey::AiOnboardingFixedQuestions->value => [
                'province_id',
                'city_id',
            ],
            ProductSettingKey::AiOnboardingMinTagsPerType->value => [
                'Appearance' => 1,
                'Personality' => 1,
                'Habits' => 1,
                'Lifestyle' => 1,
                'Interests' => 1,
                'Values' => 1,
            ],
            ProductSettingKey::RandomMatchTagOverlapPercent->value => 80,
            ProductSettingKey::AiOnboardingMaxPhotos->value => 6,
            ProductSettingKey::AiOnboardingPhotoSkippable->value => false,
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
            ProductSettingKey::LocationGeocodingEnabled->value => (bool) config('nahsenas.geocoding.enabled', true),
            ProductSettingKey::LocationGeocodingDebug->value => (bool) config('nahsenas.geocoding.debug', false),
            ProductSettingKey::OwnTagsMaxPerUser->value => 10,
            ProductSettingKey::OnboardingIncompleteReminderEnabled->value => (bool) config('nahsenas.onboarding_incomplete_reminder_enabled', true),
            ProductSettingKey::OnboardingIncompleteReminderDelayHours->value => (int) config('nahsenas.onboarding_incomplete_reminder_delay_hours', 24),
            ProductSettingKey::OnboardingIncompleteReminderIntervalHours->value => (int) config('nahsenas.onboarding_incomplete_reminder_interval_hours', 24),
            ProductSettingKey::OnboardingIncompleteReminderMaxRepeats->value => (int) config('nahsenas.onboarding_incomplete_reminder_max_repeats', 3),
            ProductSettingKey::OnboardingIncompleteReminderMessage->value => (string) config(
                'nahsenas.onboarding_incomplete_reminder_message',
                "انبوردینگت هنوز تموم نشده ✨\nبیا توی اپ و پروفایلت رو کامل کن تا بتونی با آدما آشنا شی 👇",
            ),
            ProductSettingKey::OnboardingIncompleteReminderButtonText->value => (string) config(
                'nahsenas.onboarding_incomplete_reminder_button_text',
                'باز کردن اپ',
            ),
            ProductSettingKey::AiSystemPromptLocation->value => null,
            ProductSettingKey::AiSystemPromptExtractSelfSoft->value => null,
            ProductSettingKey::AiSystemPromptExtractDesiredAppearance->value => null,
            ProductSettingKey::AiSystemPromptExtractDesiredSoft->value => null,
            ProductSettingKey::AiSystemPromptProfileTextSelfAnalysis->value => null,
            ProductSettingKey::AiSystemPromptProfileTextDesiredAnalysis->value => null,
            ProductSettingKey::TagPairMatchFreeUses->value => 4,
            ProductSettingKey::TagPairMatchReelSize->value => 30,
            ProductSettingKey::LikeMatchSystemMessageFa->value => 'شما در تاریخ {date} با همدیگر مچ شدید',
            ProductSettingKey::LikeMatchSystemMessageEn->value => 'You matched with each other on {date}',
            ProductSettingKey::AiMatchListSize->value => 5,
            ProductSettingKey::AiMatchCooldownDays->value => (int) config('nahsenas.ai_match_cooldown_days', 7),
            ProductSettingKey::AiMatchDailyReminderEnabled->value => (bool) config('nahsenas.ai_match_daily_reminder_enabled', false),
            ProductSettingKey::AiMatchDailyReminderTime->value => (string) config('nahsenas.ai_match_daily_reminder_time', '09:00'),
            ProductSettingKey::AiMatchReminderIntervalDays->value => (int) config('nahsenas.ai_match_reminder_interval_days', 3),
            ProductSettingKey::UnmatchSystemMessageFa->value => 'طرف مقابل شما را آن‌مچ کرده است',
            ProductSettingKey::UnmatchSystemMessageEn->value => 'The other person unmatched you',
            ProductSettingKey::BlockSystemMessageFa->value => 'طرف مقابل شما را مسدود کرده است',
            ProductSettingKey::BlockSystemMessageEn->value => 'The other person blocked you',
            ProductSettingKey::RealtimeBridgeTokenTtlHours->value => (int) config('nahsenas.realtime_bridge_token_ttl_hours', 24),
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => (bool) config('nahsenas.chat_media.signed_url_expiry_enabled', true),
            ProductSettingKey::ChatMediaSignedUrlTtlHours->value => max(1, (int) ceil((int) config('nahsenas.chat_media.signed_url_ttl_seconds', 3600) / 3600)),
            ProductSettingKey::TruthOrDareMaxConsecutivePicks->value => 2,
            ProductSettingKey::TruthOrDareAskedQuestionsTtlDays->value => 7,
            ProductSettingKey::QuizBattleEndCtaMessageFa->value => 'اگه از هم خوشتون اومد می‌تونید همدیگه رو لایک کنید یا پیام مستقیم بدید تا بتونید با هم چت کنید.',
            ProductSettingKey::QuizBattleEndCtaMessageEn->value => 'If you liked each other, send a like or a direct message so you can keep chatting.',
            ProductSettingKey::ChatAiContextMessageCount->value => 10,
            ProductSettingKey::AiSystemPromptChatSuggest->value => 'Suggest a natural reply for the user to send to {{partner_display_name}}. {{language_rule}} Recent messages:\n{{recent_messages}}',
            ProductSettingKey::AiSystemPromptTodQuestion->value => 'Generate one truth-or-dare question for {{partner_display_name}} based on recent chat. {{language_rule}} Mode: {{mode}}. Recent messages:\n{{recent_messages}}',
            ProductSettingKey::AiSystemPromptTagPairMatchCompatibility->value => \App\Services\TagPairMatch\TagPairMatchCompatibilityService::defaultPromptTemplate(),
            ProductSettingKey::FeaturesEnabled->value => ProductFeature::defaults(),
            ProductSettingKey::GamesEnabled->value => ProductGame::defaults(),
        ];

        foreach ($defaults as $key => $value) {
            ProductSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => ['v' => $value], 'updated_at' => now()],
            );
        }

        // Zero-baseline cutoff for milestone counting — never overwrite once set.
        ProductSetting::query()->firstOrCreate(
            ['key' => ProductSettingKey::ReferralMilestoneProgramStartedAt->value],
            ['value' => ['v' => now()->toIso8601String()], 'updated_at' => now()],
        );
    }
}
