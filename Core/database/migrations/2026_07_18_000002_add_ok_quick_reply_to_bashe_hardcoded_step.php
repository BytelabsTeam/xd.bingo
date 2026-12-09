<?php

use App\Enums\AiOnboardingStepKind;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * Contract 2.25.0 — advertise `ok` quick reply on the post-location "بگو باشه" hardcoded step.
 */
return new class extends Migration
{
    public function up(): void
    {
        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::HardcodedMessage->value)
            ->orderBy('id')
            ->each(function (AiOnboardingStep $step): void {
                if (! $this->shouldAttachOkQuickReply($step)) {
                    return;
                }

                $config = is_array($step->extraction_config) ? $step->extraction_config : [];
                if (is_array($config['quick_replies'] ?? null) && $config['quick_replies'] !== []) {
                    return;
                }

                $config['quick_replies'] = ['ok'];
                $config['auto_advance'] = false;
                $step->update(['extraction_config' => $config]);
            });

        app(OnboardingStepRegistry::class)->flushCache();
    }

    public function down(): void
    {
        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::HardcodedMessage->value)
            ->orderBy('id')
            ->each(function (AiOnboardingStep $step): void {
                if (! $this->shouldAttachOkQuickReply($step)) {
                    return;
                }

                $config = is_array($step->extraction_config) ? $step->extraction_config : [];
                if (($config['quick_replies'] ?? null) !== ['ok']) {
                    return;
                }

                unset($config['quick_replies']);
                $step->update(['extraction_config' => $config === [] ? null : $config]);
            });

        app(OnboardingStepRegistry::class)->flushCache();
    }

    private function shouldAttachOkQuickReply(AiOnboardingStep $step): bool
    {
        if ($step->key === 'startConversionAfterLocation') {
            return true;
        }

        $messages = is_array($step->hardcoded_messages) ? $step->hardcoded_messages : [];
        foreach ($messages as $row) {
            if (! is_array($row)) {
                continue;
            }
            $fa = (string) ($row['content_fa'] ?? '');
            if (str_contains($fa, 'بگو باشه')) {
                return true;
            }
        }

        return false;
    }
};
