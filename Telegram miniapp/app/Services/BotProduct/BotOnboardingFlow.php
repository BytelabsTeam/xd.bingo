<?php

namespace App\Services\BotProduct;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Core\AiOnboardingClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Conversation\ConversationContext;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Enums\MediaKind;
use App\Exceptions\BusinessRuleException;
use App\Models\TelegramConversation;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\TelegramFileDownloader;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Support\AiOnboardingLocale;
use App\Support\DisplayNameValidator;
use App\Support\JalaliCalendar;
use App\Support\PrimaryFacePolicy;
use Illuminate\Support\Facades\Log;

/**
 * In-bot AI onboarding driven by Core AiOnboarding.* (same contract as Mini App).
 * Does not modify the Mini App onboarding UI.
 */
class BotOnboardingFlow
{
    public const CALLBACK_PREFIX = 'bp:ob:';

    private const QUICK_REPLY_LABELS = [
        'yes' => 'درسته',
        'no' => 'نه',
        'ok' => 'باشه',
    ];

    public function __construct(
        private readonly BotMemberApi $api,
        private readonly AiOnboardingClientInterface $photos,
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly BotMenuBuilder $menuBuilder,
        private readonly TelegramFileDownloader $files,
        private readonly BotProfilePhotoSender $photoSender,
    ) {}

    public function handles(TelegramUpdateData $update, TelegramConversation $conversation): bool
    {
        if ($update->callbackData !== null
            && str_starts_with((string) $update->callbackData, self::CALLBACK_PREFIX)) {
            return true;
        }

        // Let GlobalCommandHandler own /start (restart / auto-begin).
        if ($update->type === 'message'
            && is_string($update->text)
            && str_starts_with(trim($update->text), '/start')) {
            return false;
        }

        return $conversation->stateEnum() === ConversationState::OnboardingWizard;
    }

    public function handle(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        if ($update->callbackQueryId !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId);
        }

        if ($update->callbackData !== null
            && str_starts_with((string) $update->callbackData, self::CALLBACK_PREFIX)) {
            return $this->handleCallback($conversation, $update);
        }

        if ($conversation->stateEnum() !== ConversationState::OnboardingWizard) {
            return false;
        }

        if ($update->photoFileId !== null
            || ($update->mediaKind === MediaKind::Image && $update->mediaFileId !== null)) {
            return $this->handlePhotoMessage($conversation, $update);
        }

        if ($update->type === 'message' && is_string($update->text) && trim($update->text) !== '') {
            return $this->handleTextMessage($conversation, $update);
        }

        return true;
    }

    public function begin(TelegramConversation $conversation, string $externalUserId): void
    {
        $existing = ConversationContext::fromArray($conversation->context ?? []);
        $step = (string) $existing->get('ob_step', '');
        $baseDone = $existing->get('ob_base_done') === true;

        // Resume local base-data wizard without wiping collected fields.
        if (! $baseDone
            && in_array($step, ['name', 'gender', 'birth'], true)
            && ($existing->get('bot_onboarding') === true || $conversation->stateEnum() === ConversationState::OnboardingWizard)) {
            $this->syncWizardState($conversation, $existing);
            $this->promptBaseDataStep($externalUserId, $step);

            return;
        }

        $bootstrap = ['bot_onboarding' => true];
        if ($baseDone) {
            $bootstrap['ob_base_done'] = true;
        }
        $this->syncWizardState($conversation, new ConversationContext($bootstrap));

        try {
            $this->showTyping($externalUserId);
            $status = $this->api->aiOnboardingStatus($externalUserId);
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_status_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::onboardingFailed(),
            );

            return;
        }

        if (($status['onboarding_completed'] ?? false) === true
            || ($status['completed'] ?? false) === true) {
            $this->finishCompleted($conversation, $externalUserId, $status);

            return;
        }

        $sessionId = $status['session_id'] ?? null;
        $phase = (string) ($status['conversation_phase'] ?? '');
        $inProgress = ($status['status'] ?? null) === 'InProgress' && $sessionId !== null;

        if ($inProgress && ! str_starts_with($phase, 'base_data') && ! $this->needsLocalBaseData($status)) {
            $this->markBaseDataDone($conversation);
            $this->applyStatus($conversation, $externalUserId, $status, announce: true);

            return;
        }

        if ($this->profileHasBaseData($externalUserId) && ! $inProgress) {
            $this->startCoreSession($conversation, $externalUserId);

            return;
        }

        $this->askDisplayName($conversation, $externalUserId);
    }

    private function handleCallback(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        $data = (string) $update->callbackData;
        $rest = substr($data, strlen(self::CALLBACK_PREFIX));
        $externalUserId = $update->externalUserId;

        if ($rest === 'start') {
            $this->begin($conversation, $externalUserId);

            return true;
        }

        if ($conversation->stateEnum() !== ConversationState::OnboardingWizard) {
            $this->begin($conversation, $externalUserId);

            return true;
        }

        if (str_starts_with($rest, 'g:')) {
            $gender = substr($rest, 2);
            if (! in_array($gender, ['Male', 'Female'], true)) {
                return true;
            }
            $ctx = ConversationContext::fromArray($conversation->context ?? []);
            $this->syncWizardState(
                $conversation,
                $ctx->with('ob_gender', $gender)->with('ob_step', 'birth')->with('bot_onboarding', true),
            );
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::onboardingAskBirth(),
            );

            return true;
        }

        if (str_starts_with($rest, 'qr:')) {
            $this->clearInlineKeyboard($externalUserId, $update->messageId);
            $token = substr($rest, 3);
            $label = self::QUICK_REPLY_LABELS[strtolower($token)] ?? $token;

            return $this->postMessageAndApply($conversation, $externalUserId, ['message' => $label]);
        }

        if (str_starts_with($rest, 'lf:sel:')) {
            $lookingFor = substr($rest, 7);
            if ($lookingFor === '') {
                return true;
            }
            $this->selectLookingFor(
                $conversation,
                $externalUserId,
                $lookingFor,
                $update->messageId,
            );

            return true;
        }

        if ($rest === 'lf:ok') {
            $this->clearInlineKeyboard($externalUserId, $update->messageId);

            return $this->confirmLookingFor($conversation, $externalUserId);
        }

        // Legacy instant looking-for callbacks (if any old messages remain).
        if (str_starts_with($rest, 'lf:')) {
            $this->clearInlineKeyboard($externalUserId, $update->messageId);
            $lookingFor = substr($rest, 3);
            if ($lookingFor === '' || $lookingFor === 'ok' || str_starts_with($lookingFor, 'sel:')) {
                return true;
            }

            return $this->postMessageAndApply($conversation, $externalUserId, ['looking_for' => $lookingFor]);
        }

        if (str_starts_with($rest, 'ap:t:')) {
            $tagId = (int) substr($rest, 5);
            if ($tagId <= 0) {
                return true;
            }
            $this->toggleAppearanceTag(
                $conversation,
                $externalUserId,
                $tagId,
                $update->messageId,
            );

            return true;
        }

        if ($rest === 'ap:ok') {
            $this->clearInlineKeyboard($externalUserId, $update->messageId);

            return $this->confirmAppearance($conversation, $externalUserId);
        }

        if (str_starts_with($rest, 'mf:')) {
            $this->clearInlineKeyboard($externalUserId, $update->messageId);
            $parts = explode(':', substr($rest, 3));
            $candidateId = (int) ($parts[0] ?? 0);
            $liked = (($parts[1] ?? '0') === '1');
            if ($candidateId <= 0) {
                return true;
            }

            return $this->postMatchFeedback($conversation, $externalUserId, $candidateId, $liked);
        }

        if ($rest === 'ph:skip') {
            $this->clearInlineKeyboard($externalUserId, $update->messageId);

            return $this->skipPhoto($conversation, $externalUserId);
        }

        return true;
    }

    private function handleTextMessage(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        $externalUserId = $update->externalUserId;
        $text = trim((string) $update->text);
        $ctx = ConversationContext::fromArray($conversation->context ?? []);
        $baseDone = $ctx->get('ob_base_done') === true;
        $step = (string) $ctx->get('ob_step', '');
        $name = trim((string) $ctx->get('ob_name', ''));
        $gender = trim((string) $ctx->get('ob_gender', ''));

        // Local base-data wizard only — once done, all free text goes to Core.
        if (! $baseDone) {
            if ($step === 'name' || ($name === '' && $step !== 'gender' && $step !== 'birth')) {
                $validated = DisplayNameValidator::validate($text);
                if ($validated['ok'] !== true) {
                    $this->telegram->sendMessage($externalUserId, $validated['message']);

                    return true;
                }
                $this->syncWizardState(
                    $conversation,
                    $ctx->with('ob_name', $validated['value'])
                        ->with('ob_step', 'gender')
                        ->with('bot_onboarding', true),
                );
                $this->askGender($externalUserId);

                return true;
            }

            if ($step === 'gender') {
                $this->askGender($externalUserId);

                return true;
            }

            if ($step === 'birth') {
                try {
                    $birthDate = $this->parseBirthDate($text);
                } catch (\InvalidArgumentException $e) {
                    $this->telegram->sendMessage($externalUserId, $e->getMessage());

                    return true;
                }

                if ($name === '' || $gender === '') {
                    $this->askDisplayName($conversation, $externalUserId);

                    return true;
                }

                return $this->submitBaseData($conversation, $externalUserId, $name, $gender, $birthDate);
            }
        }

        // Core-driven free-text turn (location / soft tags / etc.)
        return $this->postMessageAndApply($conversation, $externalUserId, ['message' => $text]);
    }

    private function handlePhotoMessage(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        $externalUserId = $update->externalUserId;
        $fileId = $update->photoFileId ?? $update->mediaFileId;
        if ($fileId === null || $fileId === '') {
            $this->telegram->sendMessage(
                $externalUserId,
                $this->normalizePhotoCopy(BotProductMessages::onboardingAskPhoto()),
            );

            return true;
        }

        $downloaded = $this->files->download($fileId, 'onboarding.jpg');
        if ($downloaded === null || $downloaded->contents === '') {
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingPhotoFailed());

            return true;
        }

        $this->showTyping($externalUserId);

        try {
            $response = $this->photos->uploadPhotos(
                $externalUserId,
                [[
                    'contents' => $downloaded->contents,
                    'fileName' => $downloaded->fileName !== '' ? $downloaded->fileName : 'onboarding.jpg',
                    'mimeType' => $downloaded->mimeType,
                ]],
                isPrimary: true,
                locale: AiOnboardingLocale::DEFAULT,
            );
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_photo_upload_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingPhotoFailed());

            return true;
        }

        $rejected = $response['rejected'] ?? [];
        if (is_array($rejected) && $rejected !== []) {
            Log::info('bot_onboarding_photo_soft_reject', [
                'external_user_id' => $externalUserId,
                'rejected' => $rejected,
            ]);
        }

        $status = is_array($response['status'] ?? null) ? $response['status'] : $response;
        $this->applyStatus($conversation, $externalUserId, $status);

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function submitBaseData(
        TelegramConversation $conversation,
        string $externalUserId,
        string $name,
        string $gender,
        string $birthDate,
    ): bool {
        $this->showTyping($externalUserId);

        try {
            $this->api->updateProfile($externalUserId, [
                'display_name' => $name,
                'gender' => $gender,
                'birth_date' => $birthDate,
            ]);
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_base_data_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingFailed());

            return true;
        }

        $this->syncWizardState(
            $conversation,
            new ConversationContext([
                'bot_onboarding' => true,
                'ob_base_done' => true,
            ]),
        );

        return $this->startCoreSession($conversation, $externalUserId);
    }

    private function startCoreSession(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->markBaseDataDone($conversation);

        try {
            $status = $this->api->aiOnboardingStart($externalUserId);
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_start_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingFailed());

            return true;
        }

        // Drain leftover base_data_* phases if Core still asks (member_sync may have skipped some).
        $status = $this->drainBaseDataPhases($externalUserId, $status);
        $this->applyStatus($conversation, $externalUserId, $status);

        return true;
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private function drainBaseDataPhases(string $externalUserId, array $status): array
    {
        for ($i = 0; $i < 5; $i++) {
            $phase = (string) ($status['conversation_phase'] ?? '');
            if (! str_starts_with($phase, 'base_data_')) {
                break;
            }

            $message = match (true) {
                str_contains($phase, 'display_name') => (string) ($status['display_name'] ?? 'کاربر'),
                str_contains($phase, 'gender') => (string) ($status['gender'] ?? 'Other'),
                str_contains($phase, 'birth_date') => (string) ($status['birth_date'] ?? ''),
                default => '',
            };

            if ($message === '') {
                break;
            }

            try {
                $status = $this->api->aiOnboardingMessage($externalUserId, ['message' => $message]);
            } catch (\Throwable) {
                break;
            }
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postMessageAndApply(
        TelegramConversation $conversation,
        string $externalUserId,
        array $payload,
    ): bool {
        $this->showTyping($externalUserId);

        try {
            $status = $this->api->aiOnboardingMessage($externalUserId, $payload);
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_message_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);

            try {
                $status = $this->api->aiOnboardingStatus($externalUserId);
            } catch (\Throwable) {
                $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingFailed());

                return true;
            }
        }

        $this->applyStatus($conversation, $externalUserId, $status);

        return true;
    }

    private function postMatchFeedback(
        TelegramConversation $conversation,
        string $externalUserId,
        int $candidateId,
        bool $liked,
    ): bool {
        $this->showTyping($externalUserId);

        try {
            $status = $this->api->aiOnboardingMatchFeedback($externalUserId, [
                'candidate_id' => $candidateId,
                'liked' => $liked,
            ]);
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_match_feedback_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingFailed());

            return true;
        }

        $this->applyStatus($conversation, $externalUserId, $status);

        return true;
    }

    private function skipPhoto(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->showTyping($externalUserId);

        try {
            $status = $this->api->aiOnboardingSkipPhoto($externalUserId);
        } catch (BusinessRuleException $e) {
            if ($e->errorCode === PrimaryFacePolicy::PHOTO_NOT_SKIPPABLE_CODE) {
                $this->telegram->sendMessage(
                    $externalUserId,
                    BotProductMessages::onboardingPhotoNotSkippable(),
                );

                return true;
            }
            Log::warning('bot_onboarding_skip_photo_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingFailed());

            return true;
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_skip_photo_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingFailed());

            return true;
        }

        $this->applyStatus($conversation, $externalUserId, $status);

        return true;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function applyStatus(
        TelegramConversation $conversation,
        string $externalUserId,
        array $status,
        bool $announce = false,
    ): void {
        if (($status['onboarding_completed'] ?? false) === true
            || ($status['completed'] ?? false) === true) {
            $this->finishCompleted($conversation, $externalUserId, $status);

            return;
        }

        $immediateReplies = $this->normalizeRepliesForPhase(
            $status,
            $this->collectAssistantReplies($status, $announce),
        );

        $photoProgress = $this->shouldAdvancePastPhoto($status)
            || $this->isAutoProcessing($status)
            || $this->isAwaitingMatchPreviewCandidates($status);

        // Photo ack / analysis / match-preview pool often needs a short poll
        // (PLATFORM_INTEGRATION: poll status until match_preview is populated).
        if ($this->shouldPollBeforeContinuing($status)) {
            $this->sendAssistantRepliesWithMarkup($externalUserId, $immediateReplies, null);
            $status = $this->pollWhileWaiting($externalUserId, $status);

            if ($photoProgress) {
                $status = $this->ensureNextStepAfterPhoto(
                    $externalUserId,
                    $status,
                    $immediateReplies,
                );
            }

            if (($status['onboarding_completed'] ?? false) === true
                || ($status['completed'] ?? false) === true) {
                $this->finishCompleted($conversation, $externalUserId, $status);

                return;
            }

            // announce=true: after photo, Core may put the next opening only in messages[].
            $followUp = $this->normalizeRepliesForPhase(
                $status,
                $this->collectAssistantReplies($status, true),
            );
            $followUp = array_values(array_filter(
                $followUp,
                static fn (string $text): bool => ! in_array($text, $immediateReplies, true),
            ));

            if ($this->isReadyToComplete($status)) {
                $this->sendAssistantRepliesWithMarkup($externalUserId, $followUp, null);
                $this->tryComplete($conversation, $externalUserId);

                return;
            }

            // Still analysing with nothing new — don't re-ask for photo.
            if ($this->isAutoProcessing($status)
                && ! $this->hasRenderableNextStep($status, $immediateReplies)) {
                $this->sendAssistantRepliesWithMarkup($externalUserId, $followUp, null);

                return;
            }

            // Gate clear but Core never left photo — avoid duplicate photo ask.
            if ($this->shouldAdvancePastPhoto($status)) {
                $this->sendAssistantRepliesWithMarkup($externalUserId, $followUp, null);

                return;
            }

            $this->renderInputControls($conversation, $externalUserId, $status, $followUp);

            return;
        }

        if ($this->isReadyToComplete($status)) {
            $this->sendAssistantRepliesWithMarkup($externalUserId, $immediateReplies, null);
            $this->tryComplete($conversation, $externalUserId);

            return;
        }

        $this->renderInputControls($conversation, $externalUserId, $status, $immediateReplies);
    }

    /**
     * After primary photo is accepted, Core sometimes leaves only the ack and waits
     * for the next user message before emitting match_preview. Nudge automatically
     * so the bot asks the next question without the member typing.
     *
     * @param  array<string, mixed>  $status
     * @param  list<string>  $alreadySent
     * @return array<string, mixed>
     */
    private function ensureNextStepAfterPhoto(
        string $externalUserId,
        array $status,
        array $alreadySent,
    ): array {
        if ($this->hasRenderableNextStep($status, $alreadySent)) {
            return $status;
        }

        // Mini App empty-turn recovery: one GET /status.
        try {
            $this->showTyping($externalUserId);
            $status = $this->api->aiOnboardingStatus($externalUserId);
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_post_photo_status_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);

            return $status;
        }

        if (($status['onboarding_completed'] ?? false) === true
            || ($status['completed'] ?? false) === true
            || $this->hasRenderableNextStep($status, $alreadySent)) {
            return $status;
        }

        // Still stuck on photo with gate clear — same as the member typing «ادامه».
        if ($this->shouldAdvancePastPhoto($status)) {
            try {
                $this->showTyping($externalUserId);
                $status = $this->api->aiOnboardingMessage($externalUserId, [
                    'message' => BotProductMessages::onboardingContinue(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('bot_onboarding_post_photo_continue_failed', [
                    'external_user_id' => $externalUserId,
                    'message' => $e->getMessage(),
                ]);

                return $status;
            }

            if ($this->shouldPollBeforeContinuing($status)
                && ! $this->hasRenderableNextStep($status, $alreadySent)) {
                $status = $this->pollWhileWaiting($externalUserId, $status);
            }
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $status
     * @param  list<string>  $alreadySent
     */
    private function hasRenderableNextStep(array $status, array $alreadySent): bool
    {
        $phase = (string) ($status['conversation_phase'] ?? '');

        if ($phase === 'match_preview') {
            $preview = $status['match_preview'] ?? null;
            if (is_array($preview)) {
                $feedback = is_array($preview['feedback'] ?? null) ? $preview['feedback'] : [];
                if (($feedback['no_candidates'] ?? false) === true) {
                    return true;
                }
                $candidates = $preview['candidates'] ?? null;
                if (is_array($candidates) && $candidates !== []) {
                    return true;
                }
            }
        }

        if ($phase !== '' && $phase !== 'photo') {
            if (is_array($status['looking_for_options']['options'] ?? null)
                && $status['looking_for_options']['options'] !== []) {
                return true;
            }
            if (is_array($status['appearance_selection']['options'] ?? null)
                && $status['appearance_selection']['options'] !== []) {
                return true;
            }
            if (is_array($status['quick_replies'] ?? null) && $status['quick_replies'] !== []) {
                return true;
            }
        }

        foreach ($this->collectAssistantReplies($status, true) as $reply) {
            if (! in_array($reply, $alreadySent, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $status
     * @param  list<string>  $replies
     * @return list<string>
     */
    private function normalizeRepliesForPhase(array $status, array $replies): array
    {
        $phase = (string) ($status['conversation_phase'] ?? '');
        if ($phase !== 'photo') {
            return $replies;
        }

        return array_map(fn (string $text): string => $this->normalizePhotoCopy($text), $replies);
    }

    /**
     * Photo prompts in the bot should be statements, not questions.
     */
    private function normalizePhotoCopy(string $text): string
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return $trimmed;
        }

        $normalized = preg_replace('/[؟?]+\s*$/u', '.', $trimmed) ?? $trimmed;
        $normalized = preg_replace('/\.\.+/u', '.', $normalized) ?? $normalized;

        return trim($normalized);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function shouldPollBeforeContinuing(array $status): bool
    {
        return $this->isAutoProcessing($status)
            || $this->isAwaitingMatchPreviewCandidates($status)
            || $this->shouldAdvancePastPhoto($status);
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private function pollWhileWaiting(string $externalUserId, array $status): array
    {
        // Mini App polls ~3s while auto-processing; bot uses shorter ticks, same window.
        $maxAttempts = 12;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if (! $this->shouldPollBeforeContinuing($status)) {
                break;
            }

            $this->showTyping($externalUserId);
            if (! app()->environment('testing')) {
                usleep(1_000_000);
            }

            try {
                $status = $this->api->aiOnboardingStatus($externalUserId);
            } catch (\Throwable $e) {
                Log::warning('bot_onboarding_poll_failed', [
                    'external_user_id' => $externalUserId,
                    'message' => $e->getMessage(),
                ]);

                break;
            }

            if (($status['onboarding_completed'] ?? false) === true
                || ($status['completed'] ?? false) === true) {
                break;
            }
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function shouldAdvancePastPhoto(array $status): bool
    {
        if ((string) ($status['conversation_phase'] ?? '') !== 'photo') {
            return false;
        }

        $missing = $status['missing_requirements'] ?? [];
        if (is_array($missing) && in_array('profile_photo', $missing, true)) {
            return false;
        }

        $photos = $status['photos'] ?? [];
        if (! is_array($photos) || $photos === []) {
            return false;
        }

        // ≥1 gallery photo accepted — wait for Core to leave the photo phase.
        return true;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function isAwaitingMatchPreviewCandidates(array $status): bool
    {
        if ((string) ($status['conversation_phase'] ?? '') !== 'match_preview') {
            return false;
        }

        $preview = $status['match_preview'] ?? null;
        if (! is_array($preview)) {
            return true;
        }

        $feedback = is_array($preview['feedback'] ?? null) ? $preview['feedback'] : [];
        if (($feedback['no_candidates'] ?? false) === true) {
            return false;
        }

        $candidates = $preview['candidates'] ?? null;

        return ! is_array($candidates) || $candidates === [];
    }

    /**
     * @param  list<string>  $replies
     * @param  array<string, mixed>|null  $replyMarkup
     */
    private function sendAssistantRepliesWithMarkup(
        string $externalUserId,
        array $replies,
        ?array $replyMarkup,
    ): ?int {
        // Match Mini App: one Telegram message per pending_replies entry — no splitting.
        if ($replies === []) {
            return null;
        }

        $lastIndex = count($replies) - 1;
        $lastMessageId = null;

        foreach ($replies as $index => $text) {
            $params = ($index === $lastIndex && $replyMarkup !== null)
                ? ['reply_markup' => $replyMarkup]
                : [];
            $sent = $this->telegram->sendMessage($externalUserId, $text, $params);
            if ($index === $lastIndex) {
                $id = (int) ($sent['message_id'] ?? 0);
                $lastMessageId = $id > 0 ? $id : null;
            }
        }

        return $lastMessageId;
    }

    /**
     * @param  array<string, mixed>  $status
     * @return list<string>
     */
    private function collectAssistantReplies(array $status, bool $announce): array
    {
        // Mini App queue is pending_replies only (extractPendingAssistantReplies).
        $pending = [];
        foreach ($status['pending_replies'] ?? [] as $reply) {
            if (is_string($reply) && trim($reply) !== '') {
                $pending[] = trim($reply);
            }
        }

        if ($pending !== []) {
            return $pending;
        }

        // True fallback when Core omitted pending_replies on this turn.
        $last = trim((string) ($status['last_reply'] ?? ''));
        if ($last !== '') {
            return [$last];
        }

        if ($announce) {
            $messages = $status['messages'] ?? [];
            if (is_array($messages)) {
                for ($i = count($messages) - 1; $i >= 0; $i--) {
                    $row = $messages[$i] ?? null;
                    if (! is_array($row)) {
                        continue;
                    }
                    $role = strtolower((string) ($row['role'] ?? $row['sender'] ?? ''));
                    if ($role !== 'assistant' && $role !== 'ai' && $role !== 'bot') {
                        continue;
                    }
                    $content = trim((string) ($row['content'] ?? $row['message'] ?? $row['text'] ?? ''));
                    if ($content !== '') {
                        return [$content];
                    }
                }
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $status
     * @param  list<string>  $replies
     */
    private function renderInputControls(
        TelegramConversation $conversation,
        string $externalUserId,
        array $status,
        array $replies = [],
    ): void {
        $quick = $status['quick_replies'] ?? [];
        if (is_array($quick) && $quick !== []) {
            $rows = $this->quickReplyRows($quick);
            $markup = $rows !== [] ? $this->keyboard->inlineKeyboard($rows) : null;
            $this->sendAssistantRepliesWithMarkup($externalUserId, $replies, $markup);

            return;
        }

        $lookingFor = $status['looking_for_options'] ?? null;
        if (is_array($lookingFor) && is_array($lookingFor['options'] ?? null) && $lookingFor['options'] !== []) {
            $markup = $this->keyboard->inlineKeyboard($this->lookingForKeyboardRows($lookingFor, null));
            $messageId = $this->sendAssistantRepliesWithMarkup($externalUserId, $replies, $markup);

            $ctx = ConversationContext::fromArray($conversation->context ?? []);
            $next = $ctx
                ->with('ob_looking_for_id', null)
                ->with('ob_looking_for_options', $lookingFor)
                ->with('ob_looking_for_msg_id', $messageId)
                ->with('bot_onboarding', true);
            if ($ctx->get('ob_base_done') === true) {
                $next = $next->with('ob_base_done', true);
            }
            $this->syncWizardState($conversation, $next);

            return;
        }

        $appearance = $status['appearance_selection'] ?? null;
        if (is_array($appearance) && is_array($appearance['options'] ?? null) && $appearance['options'] !== []) {
            $markup = $this->keyboard->inlineKeyboard($this->appearanceKeyboardRows($appearance, []));
            $messageId = $this->sendAssistantRepliesWithMarkup($externalUserId, $replies, $markup);

            // Only invent bot copy when Core sent no ask text (same as hanging chips on Core bubble).
            if ($messageId === null && $replies === []) {
                $sent = $this->telegram->sendMessage(
                    $externalUserId,
                    $this->appearanceFallbackPrompt($appearance),
                    ['reply_markup' => $markup],
                );
                $id = (int) ($sent['message_id'] ?? 0);
                $messageId = $id > 0 ? $id : null;
            }

            $ctx = ConversationContext::fromArray($conversation->context ?? []);
            $next = $ctx
                ->with('ob_appearance_ids', [])
                ->with('ob_appearance_snapshot', $appearance)
                ->with('ob_appearance_msg_id', $messageId)
                ->without('ob_step')
                ->with('bot_onboarding', true);
            if ($ctx->get('ob_base_done') === true) {
                $next = $next->with('ob_base_done', true);
            }
            $this->syncWizardState($conversation, $next);

            return;
        }

        $phase = (string) ($status['conversation_phase'] ?? '');
        if ($phase === 'photo') {
            $markup = null;
            $messageId = $this->sendAssistantRepliesWithMarkup($externalUserId, $replies, $markup);

            // Do not duplicate Core's photo ask — only fallback when Core sent nothing.
            if ($messageId === null && $replies === []) {
                $this->telegram->sendMessage(
                    $externalUserId,
                    $this->normalizePhotoCopy(BotProductMessages::onboardingAskPhoto()),
                    $markup !== null ? ['reply_markup' => $markup] : [],
                );
            }

            return;
        }

        if ($phase === 'match_preview') {
            $this->sendAssistantRepliesWithMarkup($externalUserId, $replies, null);
            $this->renderMatchPreview($externalUserId, $status);

            return;
        }

        // Free-text phases: location / soft tags
        $this->sendAssistantRepliesWithMarkup($externalUserId, $replies, null);
    }

    /**
     * @param  array<string, mixed>  $selection
     */
    private function appearanceFallbackPrompt(array $selection): string
    {
        $min = max(0, (int) ($selection['min_selections'] ?? 0));
        $max = max($min, (int) ($selection['max_selections'] ?? $min));
        $hint = $min === $max
            ? "{$min} مورد انتخاب کن"
            : "بین {$min} تا {$max} مورد انتخاب کن";

        return BotProductMessages::onboardingChooseAppearance($hint);
    }

    /**
     * @param  list<mixed>  $quick
     * @return list<list<array{text: string, callback_data: string}>>
     */
    private function quickReplyRows(array $quick): array
    {
        $rows = [];
        $row = [];
        foreach ($quick as $option) {
            if (! is_string($option) || $option === '') {
                continue;
            }
            $label = self::QUICK_REPLY_LABELS[strtolower($option)] ?? $option;
            $row[] = [
                'text' => $label,
                'callback_data' => self::CALLBACK_PREFIX.'qr:'.$option,
            ];
            if (count($row) >= 2) {
                $rows[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $selection
     * @param  list<int>  $selectedIds
     * @return list<list<array{text: string, callback_data: string}>>
     */
    private function appearanceKeyboardRows(array $selection, array $selectedIds): array
    {
        $selected = array_fill_keys($selectedIds, true);
        $rows = [];
        foreach ($selection['options'] ?? [] as $opt) {
            if (! is_array($opt)) {
                continue;
            }
            $id = (int) ($opt['own_tag_id'] ?? $opt['id'] ?? 0);
            $label = trim((string) ($opt['label'] ?? ''));
            if ($id <= 0 || $label === '') {
                continue;
            }
            $prefix = isset($selected[$id]) ? '✓ ' : '';
            $rows[] = [[
                'text' => $prefix.$label,
                'callback_data' => self::CALLBACK_PREFIX.'ap:t:'.$id,
            ]];
        }
        $rows[] = [[
            'text' => BotProductMessages::onboardingContinue(),
            'callback_data' => self::CALLBACK_PREFIX.'ap:ok',
        ]];

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<list<array{text: string, callback_data: string}>>
     */
    private function lookingForKeyboardRows(array $options, ?string $selectedId): array
    {
        $rows = [];
        foreach ($options['options'] ?? [] as $opt) {
            if (! is_array($opt)) {
                continue;
            }
            $id = (string) ($opt['id'] ?? '');
            $label = trim((string) ($opt['label'] ?? $id));
            if ($id === '' || $label === '') {
                continue;
            }
            $prefix = ($selectedId !== null && $selectedId === $id) ? '✓ ' : '';
            $rows[] = [[
                'text' => $prefix.$label,
                'callback_data' => self::CALLBACK_PREFIX.'lf:sel:'.$id,
            ]];
        }
        $rows[] = [[
            'text' => BotProductMessages::onboardingContinue(),
            'callback_data' => self::CALLBACK_PREFIX.'lf:ok',
        ]];

        return $rows;
    }

    private function selectLookingFor(
        TelegramConversation $conversation,
        string $externalUserId,
        string $lookingFor,
        ?int $callbackMessageId = null,
    ): void {
        $ctx = ConversationContext::fromArray($conversation->context ?? []);
        $options = $ctx->get('ob_looking_for_options', []);
        if (! is_array($options) || $options === []) {
            return;
        }

        $messageId = $callbackMessageId ?? (int) $ctx->get('ob_looking_for_msg_id', 0);
        $this->syncWizardState(
            $conversation,
            $ctx
                ->with('ob_looking_for_id', $lookingFor)
                ->with('ob_looking_for_msg_id', $messageId > 0 ? $messageId : $ctx->get('ob_looking_for_msg_id')),
        );

        if ($messageId > 0) {
            try {
                $this->telegram->editMessageReplyMarkup(
                    $externalUserId,
                    $messageId,
                    $this->keyboard->inlineKeyboard($this->lookingForKeyboardRows($options, $lookingFor)),
                );
            } catch (\Throwable) {
                // ignore
            }
        }
    }

    private function confirmLookingFor(TelegramConversation $conversation, string $externalUserId): bool
    {
        $ctx = ConversationContext::fromArray($conversation->context ?? []);
        $lookingFor = trim((string) $ctx->get('ob_looking_for_id', ''));
        if ($lookingFor === '') {
            $this->telegram->sendMessage($externalUserId, 'اول یکی از گزینه‌ها رو انتخاب کن، بعد ادامه بزن.');

            return true;
        }

        return $this->postMessageAndApply($conversation, $externalUserId, ['looking_for' => $lookingFor]);
    }

    private function toggleAppearanceTag(
        TelegramConversation $conversation,
        string $externalUserId,
        int $tagId,
        ?int $callbackMessageId = null,
    ): void {
        $ctx = ConversationContext::fromArray($conversation->context ?? []);
        $ids = $ctx->get('ob_appearance_ids', []);
        if (! is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_map('intval', $ids));
        if (in_array($tagId, $ids, true)) {
            $ids = array_values(array_filter($ids, static fn (int $id): bool => $id !== $tagId));
        } else {
            $ids[] = $tagId;
        }

        $snapshot = $ctx->get('ob_appearance_snapshot', []);
        $messageId = $callbackMessageId ?? (int) $ctx->get('ob_appearance_msg_id', 0);

        $this->syncWizardState(
            $conversation,
            $ctx
                ->with('ob_appearance_ids', $ids)
                ->with('ob_appearance_msg_id', $messageId > 0 ? $messageId : $ctx->get('ob_appearance_msg_id')),
        );

        // Update the same glass keyboard in-place — never send a new choose message.
        if ($messageId > 0 && is_array($snapshot) && $snapshot !== []) {
            try {
                $this->telegram->editMessageReplyMarkup(
                    $externalUserId,
                    $messageId,
                    $this->keyboard->inlineKeyboard($this->appearanceKeyboardRows($snapshot, $ids)),
                );
            } catch (\Throwable) {
                // "message is not modified" / stale markup — selection is still stored.
            }
        }
    }

    private function clearInlineKeyboard(string $externalUserId, ?int $messageId): void
    {
        if ($messageId === null || $messageId <= 0) {
            return;
        }

        try {
            $this->telegram->editMessageReplyMarkup(
                $externalUserId,
                $messageId,
                $this->keyboard->inlineKeyboard([]),
            );
        } catch (\Throwable) {
            // Already removed / too old — ignore.
        }
    }

    private function confirmAppearance(TelegramConversation $conversation, string $externalUserId): bool
    {
        $ctx = ConversationContext::fromArray($conversation->context ?? []);
        $ids = $ctx->get('ob_appearance_ids', []);
        if (! is_array($ids) || $ids === []) {
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingAppearanceInvalid());

            return true;
        }

        $snapshot = $ctx->get('ob_appearance_snapshot', []);
        if (is_array($snapshot)) {
            $min = max(0, (int) ($snapshot['min_selections'] ?? 0));
            $max = max($min, (int) ($snapshot['max_selections'] ?? $min));
            $count = count($ids);
            if ($count < $min || $count > $max) {
                $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingAppearanceInvalid());

                return true;
            }
        }

        $ids = array_values(array_map('intval', $ids));

        return $this->postMessageAndApply($conversation, $externalUserId, ['own_tag_ids' => $ids]);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function renderMatchPreview(string $externalUserId, array $status): void
    {
        $preview = $status['match_preview'] ?? null;
        if (! is_array($preview)) {
            return;
        }

        $feedback = is_array($preview['feedback'] ?? null) ? $preview['feedback'] : [];
        if (($feedback['no_candidates'] ?? false) === true) {
            // One free-text turn expected; assistant replies already sent.
            return;
        }

        $rated = [];
        foreach ($feedback['entries'] ?? [] as $entry) {
            if (is_array($entry) && isset($entry['candidate_id'])) {
                $rated[(int) $entry['candidate_id']] = true;
            }
        }

        $candidates = is_array($preview['candidates'] ?? null) ? $preview['candidates'] : [];
        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }
            $id = (int) ($candidate['id'] ?? $candidate['user_id'] ?? 0);
            if ($id <= 0 || isset($rated[$id])) {
                continue;
            }

            // Contract 7.4.0 — onboarding match preview has no match_score.
            $name = trim((string) ($candidate['display_name'] ?? 'کاربر'));
            $caption = $name !== '' ? $name : 'کاربر';
            $markup = [
                'reply_markup' => $this->keyboard->inlineKeyboard([
                    [
                        ['text' => '👍', 'callback_data' => self::CALLBACK_PREFIX."mf:{$id}:1"],
                        ['text' => '👎', 'callback_data' => self::CALLBACK_PREFIX."mf:{$id}:0"],
                    ],
                ]),
                'parse_mode' => 'HTML',
                'caption' => $caption,
            ];

            $user = $candidate;
            if (isset($candidate['primary_photo_url']) && is_string($candidate['primary_photo_url'])) {
                $user['avatar_url'] = $candidate['primary_photo_url'];
            }

            $sent = $this->photoSender->send($externalUserId, $user, $markup);
            if ($sent === null) {
                $this->telegram->sendMessage(
                    $externalUserId,
                    $caption,
                    [
                        'reply_markup' => $markup['reply_markup'],
                        'parse_mode' => 'HTML',
                    ],
                );
            }

            // One candidate at a time — wait for feedback before showing the next.
            return;
        }
    }

    private function tryComplete(TelegramConversation $conversation, string $externalUserId): void
    {
        try {
            $status = $this->api->aiOnboardingComplete($externalUserId);
        } catch (\Throwable $e) {
            Log::warning('bot_onboarding_complete_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingFailed());

            return;
        }

        if (($status['onboarding_completed'] ?? false) === true
            || ($status['completed'] ?? false) === true) {
            $this->finishCompleted($conversation, $externalUserId, $status);

            return;
        }

        $this->applyStatus($conversation, $externalUserId, $status);
    }

    /**
     * @param  array<string, mixed>|null  $status
     */
    private function finishCompleted(
        TelegramConversation $conversation,
        string $externalUserId,
        ?array $status = null,
    ): void {
        $fresh = $this->conversations->updateState(
            $conversation,
            ConversationState::MainMenu,
            new ConversationContext(['bot_onboarding' => false]),
        );
        $conversation->state = $fresh->state;
        $conversation->context = $fresh->context;

        $openApp = $this->menuBuilder->buildOpenAppButton();
        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::onboardingCompleted(),
            $openApp,
        );

        $ready = PrimaryFacePolicy::isReady(
            $status['primary_face_ready'] ?? null,
            is_array($status['photos'] ?? null) ? $status['photos'] : [],
        );
        if (! $ready) {
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::primaryFaceNudge(),
                $openApp,
            );
        }
    }

    private function askDisplayName(TelegramConversation $conversation, string $externalUserId): void
    {
        $this->syncWizardState(
            $conversation,
            new ConversationContext([
                'bot_onboarding' => true,
                'ob_step' => 'name',
            ]),
        );
        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::onboardingAskGreeting(),
        );
        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::onboardingAskName(),
        );
    }

    private function promptBaseDataStep(string $externalUserId, string $step): void
    {
        match ($step) {
            'gender' => $this->askGender($externalUserId),
            'birth' => $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingAskBirth()),
            default => $this->telegram->sendMessage($externalUserId, BotProductMessages::onboardingAskName()),
        };
    }

    private function syncWizardState(TelegramConversation $conversation, ConversationContext $context): void
    {
        $fresh = $this->conversations->updateState(
            $conversation,
            ConversationState::OnboardingWizard,
            $context,
        );
        $conversation->state = $fresh->state;
        $conversation->context = $fresh->context;
    }

    private function markBaseDataDone(TelegramConversation $conversation): void
    {
        $ctx = ConversationContext::fromArray($conversation->context ?? []);
        $this->syncWizardState(
            $conversation,
            $ctx
                ->with('bot_onboarding', true)
                ->with('ob_base_done', true)
                ->without('ob_step')
                ->without('ob_name')
                ->without('ob_gender'),
        );
    }

    private function showTyping(string $externalUserId): void
    {
        try {
            $this->telegram->sendChatAction($externalUserId, 'typing');
        } catch (\Throwable) {
            // Non-fatal — continue without typing indicator.
        }
    }

    private function askGender(string $externalUserId): void
    {
        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::onboardingAskGender(),
            [
                'reply_markup' => $this->keyboard->inlineKeyboard([
                    [
                        ['text' => 'پسر', 'callback_data' => self::CALLBACK_PREFIX.'g:Male'],
                        ['text' => 'دختر', 'callback_data' => self::CALLBACK_PREFIX.'g:Female'],
                    ],
                ]),
            ],
        );
    }

    private function profileHasBaseData(string $externalUserId): bool
    {
        try {
            $raw = $this->api->getProfile($externalUserId);
            $profile = is_array($raw['profile'] ?? null) ? $raw['profile'] : $raw;
            $name = trim((string) ($profile['display_name'] ?? ''));
            $gender = trim((string) ($profile['gender'] ?? ''));
            $birth = trim((string) ($profile['birth_date'] ?? ''));

            return $name !== '' && $gender !== '' && $birth !== '';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function needsLocalBaseData(array $status): bool
    {
        $phase = (string) ($status['conversation_phase'] ?? '');
        if (str_starts_with($phase, 'base_data')) {
            return true;
        }
        $missing = $status['missing_requirements'] ?? [];
        if (! is_array($missing)) {
            return false;
        }

        foreach ($missing as $item) {
            if (in_array($item, ['display_name', 'gender', 'birth_date'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function isReadyToComplete(array $status): bool
    {
        if (($status['onboarding_completed'] ?? false) === true) {
            return false;
        }

        $missing = $status['missing_requirements'] ?? [];
        if (is_array($missing) && $missing !== []) {
            return false;
        }

        $messages = $status['messages'] ?? [];
        if (! is_array($messages) || $messages === []) {
            return false;
        }

        if ($this->isMatchPreviewPending($status)) {
            return false;
        }

        if ($this->isAutoProcessing($status)) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function isMatchPreviewPending(array $status): bool
    {
        if ((string) ($status['conversation_phase'] ?? '') !== 'match_preview') {
            return false;
        }

        $preview = $status['match_preview'] ?? null;
        if (! is_array($preview)) {
            return true;
        }

        $feedback = is_array($preview['feedback'] ?? null) ? $preview['feedback'] : [];
        if (($feedback['completed'] ?? false) === true) {
            return false;
        }

        if (($feedback['no_candidates'] ?? false) === true) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function isAutoProcessing(array $status): bool
    {
        // Mirror Mini App helpers.isAutoProcessing — poll, don't prompt.
        if ((string) ($status['conversation_phase'] ?? '') === 'behavior_synthesis') {
            return true;
        }

        if (($status['behavior_synthesis_pending'] ?? false) === true) {
            return true;
        }

        if (($status['profile_text_synthesis_pending'] ?? false) === true) {
            return true;
        }

        foreach ($status['photos'] ?? [] as $photo) {
            if (! is_array($photo)) {
                continue;
            }
            if (($photo['analysis_pending'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    private function parseBirthDate(string $text): string
    {
        $normalized = str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], range('0', '9'), $text);
        $normalized = str_replace(['-', '.', ' '], '/', trim($normalized));
        if (! preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $normalized, $m)) {
            throw new \InvalidArgumentException('تاریخ را شمسی وارد کن؛ مثل ۱۳۷۵/۰۵/۱۲');
        }

        $jy = (int) $m[1];
        $jm = (int) $m[2];
        $jd = (int) $m[3];
        if ($jy < 1300 || $jy > 1410 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) {
            throw new \InvalidArgumentException('تاریخ تولد معتبر نیست.');
        }

        [$gy, $gm, $gd] = JalaliCalendar::jalaliToGregorian($jy, $jm, $jd);

        return JalaliCalendar::gregorianDateString($gy, $gm, $gd);
    }
}
