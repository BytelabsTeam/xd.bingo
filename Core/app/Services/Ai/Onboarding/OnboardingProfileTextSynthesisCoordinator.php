<?php

namespace App\Services\Ai\Onboarding;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\Jobs\SynthesizeOnboardingProfileTextJob;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Profile\ProfileResponseCache;
use App\Services\Profile\ProfileService;
use Illuminate\Support\Facades\Log;
use Throwable;

class OnboardingProfileTextSynthesisCoordinator
{
    public function __construct(
        private readonly AiRegistrationProviderInterface $ai,
        private readonly OnboardingMessageContextBuilder $context,
        private readonly AiOnboardingRequirementsService $requirements,
    ) {}

    public function queueIfNeeded(User $user, AiOnboardingSession $session, string $locale): bool
    {
        $meta = is_array($session->profile_text_synthesis) ? $session->profile_text_synthesis : [];
        if (($meta['synthesized_at'] ?? null) !== null) {
            return false;
        }

        if (! $this->shouldRun($user, $session)) {
            return false;
        }

        if (($meta['queued_at'] ?? null) !== null) {
            return true;
        }

        $session->update([
            'profile_text_synthesis' => [
                ...$meta,
                'queued_at' => now()->toIso8601String(),
            ],
        ]);

        SynthesizeOnboardingProfileTextJob::dispatch($session->id, $locale);

        return true;
    }

    /**
     * Queue only — never run the LLM on the HTTP path.
     */
    public function drainIfNeeded(User $user, AiOnboardingSession $session, string $locale): void
    {
        $this->queueIfNeeded($user, $session, $locale);
    }

    /**
     * @param  bool  $onlyFillEmpty  When true (admin backfill), skip fields that already have text.
     */
    public function run(AiOnboardingSession $session, string $locale, bool $onlyFillEmpty = false): void
    {
        $session = $session->fresh();
        $user = $session->user;
        if ($user === null) {
            return;
        }

        $meta = is_array($session->profile_text_synthesis) ? $session->profile_text_synthesis : [];
        if (! $onlyFillEmpty && ($meta['synthesized_at'] ?? null) !== null) {
            return;
        }

        $messages = $session->messages ?? [];
        $context = $this->context->buildProfileTextSynthesisContext($user, $locale);

        $selfFailed = false;
        $desiredFailed = false;
        $selfWritten = false;
        $desiredWritten = false;

        $fillSelf = ! $onlyFillEmpty || blank($user->self_text);
        $fillDesired = ! $onlyFillEmpty || blank($user->desired_text);

        if ($fillSelf) {
            try {
                $result = $this->ai->synthesizeProfileSelfText($messages, $context);
                if (filled($result->text)) {
                    $user->forceFill(['self_text' => $result->text])->save();
                    $selfWritten = true;
                }
            } catch (Throwable $e) {
                $selfFailed = true;
                Log::error('onboarding.profile_text_self.failed', [
                    'session_id' => $session->id,
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $user = $user->fresh();

        if ($fillDesired) {
            try {
                $result = $this->ai->synthesizeProfileDesiredText($messages, $context);
                if (filled($result->text)) {
                    $user->forceFill(['desired_text' => $result->text])->save();
                    $desiredWritten = true;
                }
            } catch (Throwable $e) {
                $desiredFailed = true;
                Log::error('onboarding.profile_text_desired.failed', [
                    'session_id' => $session->id,
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $bothFailed = ($fillSelf && $selfFailed && ! $selfWritten)
            && ($fillDesired && $desiredFailed && ! $desiredWritten);
        $anyAttemptedFailed = ($fillSelf && $selfFailed) || ($fillDesired && $desiredFailed);

        $session->update([
            'profile_text_synthesis' => [
                ...$meta,
                'queued_at' => $meta['queued_at'] ?? now()->toIso8601String(),
                'synthesized_at' => now()->toIso8601String(),
                'failed' => $bothFailed || ($anyAttemptedFailed && ! $selfWritten && ! $desiredWritten),
                'self_written' => $selfWritten || (! $fillSelf && filled($user->self_text)),
                'desired_written' => $desiredWritten || (! $fillDesired && filled($user->desired_text)),
                'self_failed' => $selfFailed,
                'desired_failed' => $desiredFailed,
            ],
        ]);

        if ($selfWritten || $desiredWritten) {
            app(ProfileResponseCache::class)->forgetPublicForTarget((int) $user->id);
            app(ProfileService::class)->warmOwn($user->fresh([
                'province',
                'city',
                'profilePhotos',
                'tags',
                'ownTags',
            ]) ?? $user);
        }
    }

    public function completeAfterFailure(AiOnboardingSession $session, ?Throwable $error = null): void
    {
        $session = $session->fresh();
        $meta = is_array($session->profile_text_synthesis) ? $session->profile_text_synthesis : [];
        if (($meta['synthesized_at'] ?? null) !== null) {
            return;
        }

        $session->update([
            'profile_text_synthesis' => [
                ...$meta,
                'synthesized_at' => now()->toIso8601String(),
                'failed' => true,
                'error' => $error?->getMessage(),
            ],
        ]);
    }

    public function isPending(?AiOnboardingSession $session): bool
    {
        if ($session === null) {
            return false;
        }

        if ($this->requirements->matchPreviewStepActive($session)
            && ! $this->requirements->matchFeedbackComplete($session)) {
            return false;
        }

        $meta = is_array($session->profile_text_synthesis) ? $session->profile_text_synthesis : [];

        return ($meta['queued_at'] ?? null) !== null
            && ($meta['synthesized_at'] ?? null) === null;
    }

    /**
     * Force re-run for admin (clears synthesis meta and optionally only fills empty fields).
     */
    public function forceRunForUser(User $user, string $locale, bool $onlyFillEmpty = true): void
    {
        $session = AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        if ($session === null) {
            throw new \RuntimeException('No AI onboarding session for user.');
        }

        if (! $onlyFillEmpty) {
            $session->update(['profile_text_synthesis' => null]);
        } else {
            $meta = is_array($session->profile_text_synthesis) ? $session->profile_text_synthesis : [];
            $session->update([
                'profile_text_synthesis' => [
                    ...$meta,
                    'queued_at' => now()->toIso8601String(),
                    'synthesized_at' => null,
                    'failed' => false,
                ],
            ]);
        }

        $this->run($session->fresh(), $locale, onlyFillEmpty: $onlyFillEmpty);
    }

    private function shouldRun(User $user, AiOnboardingSession $session): bool
    {
        if ($this->requirements->matchPreviewStepActive($session)
            && ! $this->requirements->matchFeedbackComplete($session)) {
            return false;
        }

        $missing = $this->requirements->computeMissingRequirements($user, $session);

        // Last-stage window: collectable chat gates and match preview are done.
        // Tag LLM extract is async and must not block this check.
        if ($missing !== []) {
            return false;
        }

        $extraction = is_array($session->collectable_tag_extraction) ? $session->collectable_tag_extraction : [];

        return ($extraction['extracted_at'] ?? null) !== null;
    }
}
