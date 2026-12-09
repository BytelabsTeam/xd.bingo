<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Models\AiOnboardingSession;

class OnboardingMessageHelpers
{
    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function lastUserContent(array $messages): string
    {
        foreach (array_reverse($messages) as $message) {
            if (($message['role'] ?? '') !== 'user') {
                continue;
            }
            if (($message['content_type'] ?? '') === 'image') {
                continue;
            }

            return trim((string) ($message['content'] ?? ''));
        }

        return '';
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function lastAssistantContent(array $messages): string
    {
        foreach (array_reverse($messages) as $message) {
            if (($message['role'] ?? '') !== 'assistant') {
                continue;
            }

            $content = trim((string) ($message['content'] ?? ''));
            if ($content !== '') {
                return $content;
            }
        }

        return '';
    }

    public function parseYesNo(string $message): ?string
    {
        $normalized = mb_strtolower(trim($message));
        $normalized = rtrim($normalized, ".!؟?،, \t");

        if (in_array($normalized, [
            'yes',
            'y',
            'بله',
            'آره',
            'اره',
            'آری',
            'درسته',
            'درست',
        ], true)) {
            return 'yes';
        }

        if (in_array($normalized, ['no', 'n', 'خیر', 'نه'], true)) {
            return 'no';
        }

        return null;
    }

    /**
     * True when the entire user turn is only a continue/ack token (باشه, ok, yes/no, …).
     * Used so tag_collection steps are not advanced by leftover ok quick-replies.
     * Multiline chip answers and real free text are never treated as acks.
     */
    public function isGenericTagAck(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        if ($normalized === '') {
            return false;
        }

        // Chip submits join labels with newlines — never a pure ack.
        if (str_contains($normalized, "\n")) {
            return false;
        }

        $stripped = rtrim($normalized, ".!؟?،, \t");
        if ($stripped === '') {
            return false;
        }

        if ($this->parseYesNo($stripped) !== null) {
            return true;
        }

        return in_array($stripped, [
            'باشه',
            'باشهه',
            'ok',
            'okay',
            'sure',
            'alright',
            'fine',
            'got it',
        ], true);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function isLocationConfirmationReply(
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
    ): bool {
        if ($this->parseYesNo($userMessage) === null) {
            return false;
        }

        $pending = $session->pending_location ?? [];
        if (is_array($pending) && $pending !== []) {
            return true;
        }

        return $this->lastAssistantLooksLikeLocationConfirm($messages);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function lastAssistantLooksLikeLocationConfirm(array $messages): bool
    {
        $lastAssistant = $this->lastAssistantContent($messages);
        if ($lastAssistant === '') {
            return false;
        }

        return str_contains($lastAssistant, '📍')
            || str_contains($lastAssistant, 'درسته؟')
            || str_contains($lastAssistant, 'Is your city');
    }

    public function looksLikeIrrelevantAnswer(string $answer): bool
    {
        $normalized = mb_strtolower(trim($answer));

        return str_contains($normalized, 'میخوام بگامت')
            || str_contains($normalized, 'fuck')
            || $normalized === 'asdf';
    }

    public function isIranCountry(string $country): bool
    {
        $normalized = mb_strtolower(trim($country));

        return in_array($normalized, ['ایران', 'iran', 'ir'], true);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function priorAssistantMessages(array $messages): array
    {
        $prior = [];
        foreach ($messages as $message) {
            if (($message['role'] ?? '') !== 'assistant') {
                continue;
            }
            $content = trim((string) ($message['content'] ?? ''));
            if ($content !== '') {
                $prior[] = $content;
            }
        }

        return $prior;
    }

    /**
     * @param  list<string>  $messages
     */
    public function formatPriorAssistantMessages(array $messages): string
    {
        if ($messages === []) {
            return '(none yet)';
        }

        $lines = [];
        foreach ($messages as $index => $content) {
            $lines[] = ($index + 1).'. '.$content;
        }

        return implode("\n", $lines);
    }

    /**
     * Immutable copy of the transcript before handlers append assistant rows.
     * PHP arrays are copy-on-write; handlers mutate the passed list in place.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     * @return list<array{role: string, content?: string, content_type?: string, photo_url?: string}>
     */
    public function freezeTranscript(array $messages): array
    {
        return array_map(
            static fn (array $row): array => [...$row],
            $messages,
        );
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $conversationBefore
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $conversationAfter
     * @return list<string>
     */
    public function pendingAssistantReplies(array $conversationBefore, array $conversationAfter): array
    {
        $newEntries = array_slice($conversationAfter, count($conversationBefore));

        return array_values(array_map(
            static fn (array $entry): string => (string) ($entry['content'] ?? ''),
            array_filter(
                $newEntries,
                static fn (array $entry): bool => ($entry['role'] ?? '') === 'assistant'
                    && trim((string) ($entry['content'] ?? '')) !== '',
            ),
        ));
    }
}
