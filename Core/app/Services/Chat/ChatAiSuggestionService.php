<?php

namespace App\Services\Chat;

use App\Enums\PlanFeatureKey;
use App\Enums\ProductSettingKey;
use App\Enums\ProductFeature;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatGameSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Ai\Onboarding\Support\OnboardingSystemPromptResolver;
use App\Services\Features\FeatureGateService;
use App\Services\Plan\PlanGateService;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatAiSuggestionService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly OnboardingSystemPromptResolver $promptResolver,
        private readonly FeatureGateService $featureGate,
        private readonly PlanGateService $planGate,
    ) {}

    public function suggestReply(User $user, ChatSession $session): string
    {
        $this->featureGate->assertFeature($user, ProductFeature::ChatAiSuggest);
        $this->planGate->assertAccess($user, PlanFeatureKey::ChatAiSuggest);

        if ($session->isSupport()) {
            throw new BusinessRuleException(
                'AI reply suggestions are not available in support chats.',
                ApiErrorCode::ChatCannotSend,
            );
        }

        $partner = $session->partnerOf($user);
        $locale = $user->locale ?? 'fa';
        $recentMessages = $this->formatRecentMessages($session, $user);

        $template = (string) $this->settings->get(
            ProductSettingKey::AiSystemPromptChatSuggest,
            $this->defaultChatPrompt(),
        );

        $systemPrompt = $this->promptResolver->render($template, [
            'language_rule' => str_starts_with($locale, 'fa') ? 'Respond in Persian (Farsi).' : 'Respond in English.',
            'partner_display_name' => $partner?->display_name ?? 'Partner',
            'recent_messages' => $recentMessages,
            'mode' => 'chat',
            'game_context' => 'general_chat',
            'category_code' => '',
        ]);

        $text = $this->callOpenAi($systemPrompt, $locale);

        return $text;
    }

    public function generateTodQuestion(User $user, ChatSession $session, ChatGameSession $game): string
    {
        $partner = $session->partnerOf($user);
        $locale = $user->locale ?? 'fa';
        $recentMessages = $this->formatRecentMessages($session, $user);
        $state = $game->state ?? [];

        $template = (string) $this->settings->get(
            ProductSettingKey::AiSystemPromptTodQuestion,
            $this->defaultTodPrompt(),
        );

        $systemPrompt = $this->promptResolver->render($template, [
            'language_rule' => str_starts_with($locale, 'fa') ? 'Respond in Persian (Farsi).' : 'Respond in English.',
            'partner_display_name' => $partner?->display_name ?? 'Partner',
            'recent_messages' => $recentMessages,
            'mode' => $game->mode instanceof \BackedEnum ? $game->mode->value : (string) $game->mode,
            'game_context' => 'truth_or_dare_ai_ask',
            'category_code' => (string) ($state['category_code'] ?? ''),
        ]);

        return $this->callOpenAi($systemPrompt, $locale);
    }

    private function callOpenAi(string $systemPrompt, string $locale): string
    {
        $token = (string) $this->settings->get(ProductSettingKey::OpenAiApiToken, '');
        if ($token === '') {
            throw new BusinessRuleException('AI is not configured.', ApiErrorCode::GameAiUnavailable);
        }

        $baseUrl = (string) $this->settings->get(ProductSettingKey::OpenAiBaseUrl, 'https://api.openai.com/v1');
        $model = (string) $this->settings->get(ProductSettingKey::OpenAiModel, 'gpt-4o-mini');

        try {
            $response = Http::withToken($token)
                ->timeout(60)
                ->post(rtrim($baseUrl, '/').'/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => 'Generate one message only. No quotes or preamble.'],
                    ],
                    'temperature' => 0.7,
                ])
                ->throw()
                ->json();

            $text = trim((string) ($response['choices'][0]['message']['content'] ?? ''));

            if ($text === '') {
                throw new BusinessRuleException('AI returned empty response.', ApiErrorCode::GameAiUnavailable);
            }

            return $text;
        } catch (BusinessRuleException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('chat.ai_suggestion_failed', ['error' => $e->getMessage()]);

            throw new BusinessRuleException('AI suggestion failed.', ApiErrorCode::GameAiUnavailable);
        }
    }

    private function formatRecentMessages(ChatSession $session, User $viewer): string
    {
        $limit = $this->settings->getInt(ProductSettingKey::ChatAiContextMessageCount, 10);

        $messages = ChatMessage::query()
            ->where('session_id', $session->id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse();

        $lines = [];
        foreach ($messages as $message) {
            if ($message->content_type->value === 'System') {
                $lines[] = '[system] '.($message->body ?? '');

                continue;
            }
            $who = $message->sender_id === $viewer->id ? 'me' : 'partner';
            $lines[] = "[{$who}] ".($message->body ?? '[media]');
        }

        return implode("\n", $lines);
    }

    private function defaultChatPrompt(): string
    {
        return 'Suggest a natural reply for the user to send to {{partner_display_name}}. {{language_rule}} Recent messages:\n{{recent_messages}}';
    }

    private function defaultTodPrompt(): string
    {
        return 'You generate a single truth-or-dare style question for {{partner_display_name}} based on recent chat. {{language_rule}} Recent messages:\n{{recent_messages}}';
    }
}
