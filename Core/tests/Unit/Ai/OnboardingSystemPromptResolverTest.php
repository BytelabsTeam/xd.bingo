<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use App\Services\Ai\Onboarding\Support\OnboardingSystemPromptResolver;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingSystemPromptResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_render_for_step_inherits_global_when_no_override(): void
    {
        $resolver = $this->resolver();

        $rendered = $resolver->renderForStep(
            OnboardingStepDefaults::SYSTEM_PROMPT_EXTRACT_SELF_SOFT,
            null,
            'fa',
            [
                'locale' => 'fa',
                'gender' => 'Female',
                'question' => 'خودت چه جور آدمی هستی؟',
                'answer' => 'اجتماعی‌ام',
                'catalog' => [['id' => 12, 'name' => 'اجتماعی', 'type' => 'Personality']],
                'target_per_type' => 3,
                'max_per_type' => 5,
            ],
        );

        $this->assertStringContainsString('catalog', strtolower($rendered));
        $this->assertStringContainsString('اجتماعی', $rendered);
        $this->assertStringContainsString('tag_ids', $rendered);
    }

    public function test_render_for_step_substitutes_locale_placeholder(): void
    {
        $resolver = $this->resolver();

        $rendered = $resolver->renderForStep(
            'location',
            null,
            'fa',
            [
                'locale' => 'fa',
                'user_country' => 'ایران',
                'iran_provinces_hint' => [['id' => 1, 'name' => 'تهران']],
                'location_catalog' => ['countries' => [['id' => 1, 'name' => 'ایران']]],
                'iran_cities_catalog' => [],
            ],
        );

        $this->assertStringContainsString('location extractor', strtolower($rendered));
        $this->assertStringContainsString('ایران', $rendered);
        $this->assertStringNotContainsString('{{locale}}', $rendered);
        $this->assertStringNotContainsString('"reply"', $rendered);
        $this->assertStringNotContainsString('ready_to_complete', $rendered);
    }

    private function resolver(): OnboardingSystemPromptResolver
    {
        return new OnboardingSystemPromptResolver(
            app(ProductSettingsService::class),
        );
    }
}
