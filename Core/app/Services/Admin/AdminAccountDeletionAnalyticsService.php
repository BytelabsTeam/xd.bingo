<?php

namespace App\Services\Admin;

use App\Enums\AccountDeletionQuestionType;
use App\Models\AccountDeletionAnswer;
use App\Models\AccountDeletionEvent;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AdminAccountDeletionAnalyticsService
{
    /**
     * @return array{
     *     total_deletions: int,
     *     from: string|null,
     *     to: string|null,
     *     questions: list<array<string, mixed>>,
     *     recent_free_text: list<array<string, mixed>>
     * }
     */
    public function analytics(?Carbon $from = null, ?Carbon $to = null): array
    {
        $eventsQuery = AccountDeletionEvent::query();
        if ($from !== null) {
            $eventsQuery->where('created_at', '>=', $from->copy()->startOfDay());
        }
        if ($to !== null) {
            $eventsQuery->where('created_at', '<=', $to->copy()->endOfDay());
        }

        $eventIds = $eventsQuery->pluck('id');
        $total = $eventIds->count();

        if ($total === 0) {
            return [
                'total_deletions' => 0,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
                'questions' => [],
                'recent_free_text' => [],
            ];
        }

        /** @var Collection<int, AccountDeletionAnswer> $answers */
        $answers = AccountDeletionAnswer::query()
            ->whereIn('event_id', $eventIds)
            ->orderBy('id')
            ->get();

        $grouped = $answers->groupBy(fn (AccountDeletionAnswer $a) => $a->question_id.'|'.$a->prompt_fa_snapshot.'|'.$a->question_type->value);

        $questions = [];
        foreach ($grouped as $key => $rows) {
            /** @var Collection<int, AccountDeletionAnswer> $rows */
            $first = $rows->first();
            $type = $first->question_type;

            $entry = [
                'question_id' => $first->question_id,
                'prompt_fa' => $first->prompt_fa_snapshot,
                'type' => $type->value,
                'answer_count' => $rows->count(),
            ];

            if ($type === AccountDeletionQuestionType::SingleChoice || $type === AccountDeletionQuestionType::MultiChoice) {
                $optionCounts = [];
                foreach ($rows as $row) {
                    $labels = $row->selected_option_labels_snapshot ?? [];
                    foreach ($labels as $label) {
                        $optionCounts[$label] = ($optionCounts[$label] ?? 0) + 1;
                    }
                }
                arsort($optionCounts);
                $entry['options'] = array_map(
                    fn (string $label, int $count) => ['label_fa' => $label, 'count' => $count],
                    array_keys($optionCounts),
                    array_values($optionCounts),
                );
            } elseif ($type === AccountDeletionQuestionType::Scale) {
                $distribution = [];
                foreach ($rows as $row) {
                    if ($row->scale_value === null) {
                        continue;
                    }
                    $keyScale = (string) $row->scale_value;
                    $distribution[$keyScale] = ($distribution[$keyScale] ?? 0) + 1;
                }
                ksort($distribution, SORT_NUMERIC);
                $entry['scale_distribution'] = array_map(
                    fn (string $value, int $count) => ['value' => (int) $value, 'count' => $count],
                    array_keys($distribution),
                    array_values($distribution),
                );
            } else {
                $entry['free_text_count'] = $rows->whereNotNull('free_text')->count();
            }

            $questions[] = $entry;
        }

        usort($questions, fn (array $a, array $b) => ($b['answer_count'] <=> $a['answer_count']));

        $recentFreeText = AccountDeletionAnswer::query()
            ->whereIn('event_id', $eventIds)
            ->where('question_type', AccountDeletionQuestionType::FreeText->value)
            ->whereNotNull('free_text')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (AccountDeletionAnswer $a) => [
                'event_id' => $a->event_id,
                'question_id' => $a->question_id,
                'prompt_fa' => $a->prompt_fa_snapshot,
                'free_text' => $a->free_text,
                'created_at' => $a->created_at?->toIso8601String(),
            ])
            ->all();

        return [
            'total_deletions' => $total,
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            'questions' => $questions,
            'recent_free_text' => $recentFreeText,
        ];
    }
}
