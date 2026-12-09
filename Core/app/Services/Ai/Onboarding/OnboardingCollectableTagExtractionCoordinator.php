<?php

namespace App\Services\Ai\Onboarding;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Jobs\ExtractOnboardingCollectableTagsJob;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;
use App\Services\Tags\TagAssignmentService;
use Illuminate\Support\Facades\Log;
use Throwable;

class OnboardingCollectableTagExtractionCoordinator
{
    public function __construct(
        private readonly OnboardingTagAssignmentService $tagAssignment,
        private readonly OnboardingTagExtractEvidenceBuilder $evidence,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly AiRegistrationProviderInterface $ai,
        private readonly OnboardingProfileTextSynthesisCoordinator $profileText,
    ) {}

    public function queueIfNeeded(User $user, AiOnboardingSession $session, string $locale): bool
    {
        $meta = is_array($session->collectable_tag_extraction) ? $session->collectable_tag_extraction : [];
        if (($meta['extracted_at'] ?? null) !== null) {
            return false;
        }

        if (! $this->shouldRunBatchExtraction($user, $session)) {
            return false;
        }

        if (($meta['queued_at'] ?? null) !== null) {
            return true;
        }

        $session->update([
            'collectable_tag_extraction' => [
                ...$meta,
                'queued_at' => now()->toIso8601String(),
            ],
        ]);

        ExtractOnboardingCollectableTagsJob::dispatch($session->id, $locale);

        return true;
    }

    public function extractBatchIfNeeded(User $user, AiOnboardingSession $session, string $locale): void
    {
        $this->queueIfNeeded($user, $session, $locale);
    }

    /**
     * Admin retag: clear AI collectable Self/Desired, reset extraction meta, re-run backfill.
     */
    public function forceBackfillForUser(User $user, string $locale): void
    {
        $session = AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        if ($session === null) {
            throw new \RuntimeException('No AI onboarding session for user.');
        }

        app(TagAssignmentService::class)->clearAiOnboardingCollectableTags($user);
        $user->unsetRelation('tags');

        $session->update(['collectable_tag_extraction' => null]);
        $this->runExtraction($user->fresh(['tags']), $session->fresh(), $locale);
    }

    public function runExtraction(User $user, AiOnboardingSession $session, string $locale): void
    {
        try {
            $tagsBefore = $this->requirements->computeTagCoverage($user);
            $beforeTotal = array_sum($tagsBefore['self']) + array_sum($tagsBefore['desired']);

            $assigned = 0;
            $assigned += $this->extractSelfSoft($user, $session, $locale);
            $user = $user->fresh(['tags']) ?? $user;
            $assigned += $this->extractDesiredAppearance($user, $session, $locale);
            $user = $user->fresh(['tags']) ?? $user;
            $assigned += $this->extractDesiredSoft($user, $session, $locale);

            $user = $user->fresh(['profilePhotos', 'tags', 'province.country']) ?? $user;
            $tagsAfter = $this->requirements->computeTagCoverage($user);
            $afterTotal = array_sum($tagsAfter['self']) + array_sum($tagsAfter['desired']);

            $this->markExtracted(
                $session,
                $user,
                tagCount: max($assigned, max(0, $afterTotal - $beforeTotal)),
                failed: false,
            );
        } catch (Throwable $e) {
            Log::error('onboarding.collectable_tag_extraction.failed', [
                'session_id' => $session->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            $this->markExtracted($session, $user, tagCount: 0, failed: true, error: $e->getMessage());
        }

        $this->profileText->queueIfNeeded($user->fresh() ?? $user, $session->fresh(), $locale);
    }

    private function extractSelfSoft(User $user, AiOnboardingSession $session, string $locale): int
    {
        $qa = $this->evidence->stepQa($session, OnboardingTagExtractEvidenceBuilder::STEP_SELF_SOFT, $locale);
        if ($qa['answer'] === '') {
            return 0;
        }

        $catalog = $this->evidence->compactSoftCatalog();
        $result = $this->ai->extractSelfSoftTags(
            $this->evidence->evidenceMessages($qa['question'], $qa['answer']),
            [
                'locale' => $locale,
                'gender' => $user->gender?->value,
                'question' => $qa['question'],
                'answer' => $qa['answer'],
                'catalog' => $catalog,
                'target_per_type' => OnboardingTagExtractEvidenceBuilder::TARGET_PER_TYPE,
                'max_per_type' => OnboardingTagExtractEvidenceBuilder::MAX_PER_TYPE,
            ],
        );

        return $this->tagAssignment->applyCatalogTagIds(
            $user,
            $result->tagIds,
            TagAssignmentType::Self,
            $this->softTypes(),
        );
    }

    private function extractDesiredAppearance(User $user, AiOnboardingSession $session, string $locale): int
    {
        $qa = $this->evidence->stepQa($session, OnboardingTagExtractEvidenceBuilder::STEP_DESIRED_APPEARANCE, $locale);
        $matchPreview = $this->evidence->matchPreviewBlock($session);
        if ($qa['answer'] === '' && $matchPreview === '') {
            return 0;
        }

        $partnerGender = $this->evidence->partnerGenderFor($user);
        $groups = $this->evidence->appearanceGroupsForPartner($partnerGender);
        $extra = $matchPreview !== '' ? "Match-preview reactions:\n{$matchPreview}" : '';
        $result = $this->ai->extractDesiredAppearanceTags(
            $this->evidence->evidenceMessages($qa['question'], $qa['answer'], $extra),
            [
                'locale' => $locale,
                'gender' => $user->gender?->value,
                'partner_gender' => $partnerGender?->value,
                'question' => $qa['question'],
                'answer' => $qa['answer'],
                'match_preview' => $matchPreview,
                'appearance_groups' => $groups,
            ],
        );

        return $this->tagAssignment->applyDesiredAppearanceByGroup($user, $result->byGroup, $groups);
    }

    private function extractDesiredSoft(User $user, AiOnboardingSession $session, string $locale): int
    {
        $qa = $this->evidence->stepQa($session, OnboardingTagExtractEvidenceBuilder::STEP_DESIRED_SOFT, $locale);
        $matchPreview = $this->evidence->matchPreviewBlock($session);
        if ($qa['answer'] === '' && $matchPreview === '') {
            return 0;
        }

        $catalog = $this->evidence->compactSoftCatalog();
        $extra = $matchPreview !== '' ? "Match-preview reactions:\n{$matchPreview}" : '';
        $result = $this->ai->extractDesiredSoftTags(
            $this->evidence->evidenceMessages($qa['question'], $qa['answer'], $extra),
            [
                'locale' => $locale,
                'gender' => $user->gender?->value,
                'question' => $qa['question'],
                'answer' => $qa['answer'],
                'match_preview' => $matchPreview,
                'catalog' => $catalog,
                'target_per_type' => OnboardingTagExtractEvidenceBuilder::TARGET_PER_TYPE,
                'max_per_type' => OnboardingTagExtractEvidenceBuilder::MAX_PER_TYPE,
            ],
        );

        return $this->tagAssignment->applyCatalogTagIds(
            $user,
            $result->tagIds,
            TagAssignmentType::Desired,
            $this->softTypes(),
        );
    }

    /** @return list<TagType> */
    private function softTypes(): array
    {
        return [
            TagType::Personality,
            TagType::Habits,
            TagType::Lifestyle,
            TagType::Interests,
            TagType::Values,
        ];
    }

    public function shouldRunBatchExtraction(User $user, AiOnboardingSession $session): bool
    {
        if ($this->requirements->matchPreviewStepActive($session)
            && ! $this->requirements->matchFeedbackComplete($session)) {
            return false;
        }

        $missing = $this->requirements->computeMissingRequirements($user, $session);

        if ($this->requirements->photoRequirementActive($session)) {
            foreach (['profile_photo', 'primary_photo', 'primary_photo_face', 'primary_photo_analysis'] as $photoKey) {
                if (in_array($photoKey, $missing, true)) {
                    return false;
                }
            }
        }

        $snapshot = $this->stepRegistry->resolveStepsFor($session);

        return $this->allCollectableStepsAnswered($session, $snapshot);
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     */
    private function allCollectableStepsAnswered(AiOnboardingSession $session, array $snapshot): bool
    {
        foreach ($snapshot as $step) {
            $kind = (string) ($step['kind'] ?? '');
            if ($kind !== AiOnboardingStepKind::TagCollection->value
                && $kind !== AiOnboardingStepKind::OwnTagAppearance->value) {
                continue;
            }

            $key = (string) ($step['key'] ?? '');
            if ($key !== '' && ! OnboardingStepProgress::isAnswered($session, $key)) {
                return false;
            }
        }

        return true;
    }

    private function markExtracted(
        AiOnboardingSession $session,
        User $user,
        int $tagCount,
        bool $failed,
        ?string $error = null,
    ): void {
        $meta = is_array($session->collectable_tag_extraction) ? $session->collectable_tag_extraction : [];

        $session->update([
            'collectable_tag_extraction' => [
                ...$meta,
                'extracted_at' => now()->toIso8601String(),
                'tag_count' => $tagCount,
                'failed' => $failed,
                'error' => $error,
            ],
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session->fresh()),
        ]);
    }
}
