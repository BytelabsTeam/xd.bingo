<?php

namespace App\Services\Admin;

use App\Enums\AccountDeletionQuestionType;
use App\Exceptions\BusinessRuleException;
use App\Models\AccountDeletionQuestion;
use App\Models\AccountDeletionQuestionOption;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class AdminAccountDeletionQuestionService
{
    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, AccountDeletionQuestion>
     */
    public function list(): \Illuminate\Database\Eloquent\Collection
    {
        return AccountDeletionQuestion::query()
            ->with('options')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array{
     *     prompt_fa: string,
     *     type: string,
     *     sort_order?: int,
     *     is_active?: bool,
     *     scale_min?: int|null,
     *     scale_max?: int|null,
     *     options?: list<array{label_fa: string, sort_order?: int, is_active?: bool}>
     * }  $data
     */
    public function create(array $data): AccountDeletionQuestion
    {
        $type = AccountDeletionQuestionType::from($data['type']);
        $this->assertTypePayload($type, $data);

        return DB::transaction(function () use ($data, $type): AccountDeletionQuestion {
            $question = AccountDeletionQuestion::query()->create([
                'prompt_fa' => $data['prompt_fa'],
                'type' => $type,
                'sort_order' => $data['sort_order'] ?? 0,
                'is_active' => $data['is_active'] ?? true,
                'scale_min' => $type === AccountDeletionQuestionType::Scale
                    ? ($data['scale_min'] ?? 1)
                    : null,
                'scale_max' => $type === AccountDeletionQuestionType::Scale
                    ? ($data['scale_max'] ?? 5)
                    : null,
            ]);

            if ($type->requiresOptions()) {
                $this->syncOptions($question, $data['options'] ?? []);
            }

            return $question->fresh('options');
        });
    }

    /**
     * @param  array{
     *     prompt_fa?: string,
     *     type?: string,
     *     sort_order?: int,
     *     is_active?: bool,
     *     scale_min?: int|null,
     *     scale_max?: int|null,
     *     options?: list<array{id?: int, label_fa: string, sort_order?: int, is_active?: bool}>
     * }  $data
     */
    public function update(AccountDeletionQuestion $question, array $data): AccountDeletionQuestion
    {
        $type = isset($data['type'])
            ? AccountDeletionQuestionType::from($data['type'])
            : $question->type;

        $this->assertTypePayload($type, $data);

        return DB::transaction(function () use ($question, $data, $type): AccountDeletionQuestion {
            $question->update([
                'prompt_fa' => $data['prompt_fa'] ?? $question->prompt_fa,
                'type' => $type,
                'sort_order' => $data['sort_order'] ?? $question->sort_order,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $question->is_active,
                'scale_min' => $type === AccountDeletionQuestionType::Scale
                    ? ($data['scale_min'] ?? $question->scale_min ?? 1)
                    : null,
                'scale_max' => $type === AccountDeletionQuestionType::Scale
                    ? ($data['scale_max'] ?? $question->scale_max ?? 5)
                    : null,
            ]);

            if (array_key_exists('options', $data)) {
                if ($type->requiresOptions()) {
                    $this->replaceOptions($question, $data['options'] ?? []);
                } else {
                    $question->options()->delete();
                }
            } elseif (! $type->requiresOptions()) {
                $question->options()->delete();
            }

            return $question->fresh('options');
        });
    }

    public function delete(AccountDeletionQuestion $question): void
    {
        $question->delete();
    }

    /**
     * @param  list<array{id: int, sort_order: int}>  $items
     */
    public function reorder(array $items): void
    {
        DB::transaction(function () use ($items): void {
            foreach ($items as $item) {
                AccountDeletionQuestion::query()
                    ->whereKey((int) $item['id'])
                    ->update(['sort_order' => (int) $item['sort_order']]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertTypePayload(AccountDeletionQuestionType $type, array $data, bool $partial = false): void
    {
        if ($type === AccountDeletionQuestionType::Scale) {
            $min = (int) ($data['scale_min'] ?? 1);
            $max = (int) ($data['scale_max'] ?? 5);
            if ($min < 0 || $max < $min || $max > 20) {
                throw new BusinessRuleException(
                    'Invalid scale range.',
                    ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
                );
            }
        }

        if (! $type->requiresOptions()) {
            return;
        }

        // On partial updates that omit options, keep existing options as-is.
        if (! array_key_exists('options', $data)) {
            return;
        }

        $options = $data['options'];
        if (! is_array($options) || count($options) < 2) {
            throw new BusinessRuleException(
                'Choice questions require at least two options.',
                ApiErrorCode::AccountDeletionSurveyInvalidAnswer,
            );
        }
    }

    /**
     * @param  list<array{label_fa: string, sort_order?: int, is_active?: bool}>  $options
     */
    private function syncOptions(AccountDeletionQuestion $question, array $options): void
    {
        foreach (array_values($options) as $index => $option) {
            AccountDeletionQuestionOption::query()->create([
                'question_id' => $question->id,
                'label_fa' => $option['label_fa'],
                'sort_order' => $option['sort_order'] ?? $index,
                'is_active' => $option['is_active'] ?? true,
            ]);
        }
    }

    /**
     * @param  list<array{id?: int, label_fa: string, sort_order?: int, is_active?: bool}>  $options
     */
    private function replaceOptions(AccountDeletionQuestion $question, array $options): void
    {
        $keepIds = [];
        foreach (array_values($options) as $index => $option) {
            $payload = [
                'label_fa' => $option['label_fa'],
                'sort_order' => $option['sort_order'] ?? $index,
                'is_active' => $option['is_active'] ?? true,
            ];

            if (! empty($option['id'])) {
                $existing = AccountDeletionQuestionOption::query()
                    ->where('question_id', $question->id)
                    ->whereKey((int) $option['id'])
                    ->first();
                if ($existing !== null) {
                    $existing->update($payload);
                    $keepIds[] = $existing->id;

                    continue;
                }
            }

            $created = AccountDeletionQuestionOption::query()->create([
                'question_id' => $question->id,
                ...$payload,
            ]);
            $keepIds[] = $created->id;
        }

        AccountDeletionQuestionOption::query()
            ->where('question_id', $question->id)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }
}
