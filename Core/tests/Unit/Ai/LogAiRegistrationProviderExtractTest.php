<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\LogAiRegistrationProvider;
use Tests\TestCase;

class LogAiRegistrationProviderExtractTest extends TestCase
{
    public function test_self_soft_picks_catalog_ids_capped_per_type(): void
    {
        $provider = new LogAiRegistrationProvider;
        $catalog = [
            ['id' => 1, 'name' => 'a', 'type' => 'Personality'],
            ['id' => 2, 'name' => 'b', 'type' => 'Personality'],
            ['id' => 3, 'name' => 'c', 'type' => 'Personality'],
            ['id' => 4, 'name' => 'd', 'type' => 'Personality'],
            ['id' => 5, 'name' => 'e', 'type' => 'Habits'],
        ];

        $result = $provider->extractSelfSoftTags([], ['catalog' => $catalog]);

        $this->assertSame([1, 2, 3, 5], $result->tagIds);
    }

    public function test_desired_appearance_omits_groups_when_answer_empty_or_gibberish(): void
    {
        $provider = new LogAiRegistrationProvider;
        $groups = [[
            'slug' => 'height',
            'selection_mode' => 'single',
            'options' => [['id' => 10, 'name' => 'قد بلند']],
        ]];

        $empty = $provider->extractDesiredAppearanceTags([], [
            'answer' => '',
            'appearance_groups' => $groups,
        ]);
        $this->assertSame([], $empty->byGroup);

        $gibberish = $provider->extractDesiredAppearanceTags([], [
            'answer' => 'asdf',
            'appearance_groups' => $groups,
        ]);
        $this->assertSame([], $gibberish->byGroup);

        $fromMatchPreview = $provider->extractDesiredAppearanceTags([], [
            'answer' => '',
            'match_preview' => "Candidate #1 [liked]\nSelf appearance tags: قد بلند (id=10)",
            'appearance_groups' => $groups,
        ]);
        $this->assertSame(10, $fromMatchPreview->byGroup['height'] ?? null);
    }

    public function test_desired_appearance_picks_first_option_per_group(): void
    {
        $provider = new LogAiRegistrationProvider;
        $result = $provider->extractDesiredAppearanceTags([], [
            'answer' => 'قد بلند و اسپرت',
            'appearance_groups' => [
                [
                    'slug' => 'height',
                    'selection_mode' => 'single',
                    'options' => [['id' => 10], ['id' => 11]],
                ],
                [
                    'slug' => 'style',
                    'selection_mode' => 'multi',
                    'options' => [['id' => 20]],
                ],
            ],
        ]);

        $this->assertSame(10, $result->byGroup['height']);
        $this->assertSame([20], $result->byGroup['style']);
    }
}
