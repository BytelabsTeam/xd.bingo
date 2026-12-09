<?php

namespace App\Services\Account;

use App\Enums\AccountDeletionQuestionType;
use App\Enums\Platform;
use App\Exceptions\BusinessRuleException;
use App\Models\AccountDeletionAnswer;
use App\Models\AccountDeletionEvent;
use App\Models\AccountDeletionQuestion;
use App\Models\AccountDeletionQuestionOption;
use App\Models\User;
use App\Services\Admin\MemberAccountDeletionService;
use App\Support\AccountDeletionConfirmation;
use App\Support\ApiErrorCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountDeletionSurveyService
{
    public function __construct(
        private readonly MemberAccountDeletionService $accountDeletion,
    ) {}

    /**
     * @return Collection<int, AccountDeletionQuestion>
     */
    public function activeQuestions(): Collection
    {
        return AccountDeletionQuestion::query()
            ->where('is_active', true)
            ->with(['options' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<array{question_id: int, option_ids?: list<int>, free_text?: string|null, scale_value?: int|null}>  $answers
     */
    public function deleteAccount(User $member, string $confirmation, array $answers): User
    {
        if ($member->is_admin) {
            throw new BusinessRuleException(
                'Admin accounts cannot be self-deleted.',
                ApiErrorCode::AccountDeletionAdminForbidden,
            );
        }

        if (! AccountDeletionConfirmation::matches($confirmation)) {
            throw new BusinessRuleException(
                'Confirmation phrase is invalid.',
                ApiErrorCode::AccountDeletionConfirmationInvalid,
            );
        }

        $questions = $this->activeQuestions();
        $normalized = $this->validateAndNormalizeAnswers($questions, $answers);

        return DB::transaction(function () use ($member, $normalized): User {
            $event = AccountDeletionEvent::query()->create([
                'user_id' => $member->id,
                'platform' => $member->active_platform instanceof Platform
                    ? $member->active_platform->value
                    : $member->active_platform,
            ]);

            foreach ($normalized as $row) {
                AccountDeletionAnswer::query()->create([
                    'event_id' => $event->id,
                    'question_id' => $row['question_id'],
                    'question_type' => $row['question_type'],
                    'prompt_fa_snapshot' => $row['prompt_fa_snapshot'],
                    'selected_option_ids' => $row['selected_option_ids'],
                    'selected_option_labels_snapshot' => $row['selected_option_labels_snapshot'],
                    'free_text' => $row['free_text'],
                    'scale_value' => $row['scale_value'],
                ]);
            }

            return $this->accountDeletion->delete(
                $member,
                AccountDeletionConfirmation::REASON_SELF_DELETE,
                $member,
            );
        });
    }

    /**
     * @param  Collection<int, AccountDeletionQuestion>  $questions
     * @param  list<array{question_id: int, option_ids?: list<int>, free_text?: string|null, scale_value?: int|null}>  $answers
     * @return list<array{
     *     question_id: int,
     *     question_type: AccountDeletionQuestionType,
     *     prompt_fa_snapshot: string,
     *     selected_option_ids: list<int>|null,
     *     selected_option_labels_snapshot: list<string>|null,
     *     free_text: string|null,
     *     scale_value: int|null
     * }>
     */
    public function validateAndNormalizeAnswers(Collection $questions, array $answers): array
    {
        if ($questions->isEmpty()) {
            throw new BusinessRuleException(
                'No active deletion survey questions are configured.',
                ApiErrorCode::AccountDeletionSurveyIncomplete,
            );
        }

        $byQuestionId = [];
        foreach ($answers as $answer) {
            $questionId = (int) ($answer['question_id'] ?? 0);
            if ($questionId <= 0) {
                throw new BusinessRuleException(
                    'Each answer must include a valid question_id.',
                    ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
                );
            }
            if (isset($byQuestionId[$questionId])) {
                throw new BusinessRuleException(
                    'Duplicate answer for the same question.',
                    ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
                );
            }
            $byQuestionId[$questionId] = $answer;
        }

        $requiredIds = $questions->pluck('id')->map(fn ($id) => (int) $id)->all();
        $missing = array_values(array_diff($requiredIds, array_keys($byQuestionId)));
        if ($missing !== []) {
            throw new BusinessRuleException(
                'All active survey questions must be answered.',
                ApiErrorCode::AccountDeletionSurveyIncomplete,
                ['missing_question_ids' => implode(',', $missing)],
            );
        }

        $extra = array_values(array_diff(array_keys($byQuestionId), $requiredIds));
        if ($extra !== []) {
            throw new BusinessRuleException(
                'Answers include inactive or unknown questions.',
                ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
            );
        }

        $normalized = [];
        foreach ($questions as $question) {
            $answer = $byQuestionId[(int) $question->id];
            $normalized[] = $this->normalizeOne($question, $answer);
        }

        return $normalized;
    }

    /**
     * @param  array{question_id: int, option_ids?: list<int>, free_text?: string|null, scale_value?: int|null}  $answer
     * @return array{
     *     question_id: int,
     *     question_type: AccountDeletionQuestionType,
     *     prompt_fa_snapshot: string,
     *     selected_option_ids: list<int>|null,
     *     selected_option_labels_snapshot: list<string>|null,
     *     free_text: string|null,
     *     scale_value: int|null
     * }
     */
    private function normalizeOne(AccountDeletionQuestion $question, array $answer): array
    {
        $type = $question->type;
        $base = [
            'question_id' => (int) $question->id,
            'question_type' => $type,
            'prompt_fa_snapshot' => $question->prompt_fa,
            'selected_option_ids' => null,
            'selected_option_labels_snapshot' => null,
            'free_text' => null,
            'scale_value' => null,
        ];

        return match ($type) {
            AccountDeletionQuestionType::SingleChoice => array_merge(
                $base,
                $this->normalizeChoice($question, $answer, single: true),
            ),
            AccountDeletionQuestionType::MultiChoice => array_merge(
                $base,
                $this->normalizeChoice($question, $answer, single: false),
            ),
            AccountDeletionQuestionType::FreeText => array_merge($base, [
                'free_text' => $this->normalizeFreeText($answer),
            ]),
            AccountDeletionQuestionType::Scale => array_merge($base, [
                'scale_value' => $this->normalizeScale($question, $answer),
            ]),
        };
    }

    /**
     * @param  array{option_ids?: list<int>}  $answer
     * @return array{selected_option_ids: list<int>, selected_option_labels_snapshot: list<string>}
     */
    private function normalizeChoice(AccountDeletionQuestion $question, array $answer, bool $single): array
    {
        $optionIds = array_values(array_unique(array_map('intval', $answer['option_ids'] ?? [])));
        if ($optionIds === []) {
            throw new BusinessRuleException(
                'Choice answers require option_ids.',
                ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
            );
        }

        if ($single && count($optionIds) !== 1) {
            throw new BusinessRuleException(
                'Single-choice questions require exactly one option.',
                ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
            );
        }

        /** @var Collection<int, AccountDeletionQuestionOption> $activeOptions */
        $activeOptions = $question->options
            ->where('is_active', true)
            ->keyBy('id');

        $labels = [];
        foreach ($optionIds as $optionId) {
            $option = $activeOptions->get($optionId);
            if ($option === null) {
                throw new BusinessRuleException(
                    'One or more selected options are invalid.',
                    ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
                );
            }
            $labels[] = $option->label_fa;
        }

        return [
            'selected_option_ids' => $optionIds,
            'selected_option_labels_snapshot' => $labels,
        ];
    }

    /**
     * @param  array{free_text?: string|null}  $answer
     */
    private function normalizeFreeText(array $answer): string
    {
        $text = trim((string) ($answer['free_text'] ?? ''));
        if ($text === '') {
            throw new BusinessRuleException(
                'Free-text answers cannot be empty.',
                ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
            );
        }
        if (mb_strlen($text) > 1000) {
            throw new BusinessRuleException(
                'Free-text answers must be at most 1000 characters.',
                ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
            );
        }

        return $text;
    }

    /**
     * @param  array{scale_value?: int|null}  $answer
     */
    private function normalizeScale(AccountDeletionQuestion $question, array $answer): int
    {
        if (! array_key_exists('scale_value', $answer) || $answer['scale_value'] === null) {
            throw new BusinessRuleException(
                'Scale answers require scale_value.',
                ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
            );
        }

        $value = (int) $answer['scale_value'];
        $min = (int) ($question->scale_min ?? 1);
        $max = (int) ($question->scale_max ?? 5);
        if ($value < $min || $value > $max) {
            throw new BusinessRuleException(
                "Scale value must be between {$min} and {$max}.",
                ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
            );
        }

        return $value;
    }
}
