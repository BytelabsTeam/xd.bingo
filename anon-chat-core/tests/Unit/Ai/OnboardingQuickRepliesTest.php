<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\Onboarding\Support\OnboardingQuickReplies;
use Tests\TestCase;

class OnboardingQuickRepliesTest extends TestCase
{
    public function test_normalize_keeps_allowed_tokens_unique_and_lowercased(): void
    {
        $resolver = app(OnboardingQuickReplies::class);

        $this->assertSame(
            ['yes', 'ok'],
            $resolver->normalize(['YES', 'ok', 'ok', 'nope', 12, '']),
        );
    }
}
