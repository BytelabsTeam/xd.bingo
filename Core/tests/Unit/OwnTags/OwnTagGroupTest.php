<?php

namespace Tests\Unit\OwnTags;

use App\Enums\Gender;
use App\Enums\OwnTagGroupSelectionMode;
use App\Models\OwnTagGroup;
use App\Support\OwnTagAppearanceGroups;
use Tests\TestCase;

class OwnTagGroupTest extends TestCase
{
    public function test_is_visible_to_respects_gender_filter(): void
    {
        $all = new OwnTagGroup([
            'visible_to_gender' => null,
        ]);
        $maleOnly = new OwnTagGroup([
            'visible_to_gender' => Gender::Male,
        ]);
        $femaleOnly = new OwnTagGroup([
            'visible_to_gender' => Gender::Female,
        ]);

        $this->assertTrue($all->isVisibleTo(Gender::Male));
        $this->assertTrue($all->isVisibleTo(Gender::Female));
        $this->assertTrue($all->isVisibleTo(Gender::Other));
        $this->assertTrue($all->isVisibleTo(null));

        $this->assertTrue($maleOnly->isVisibleTo(Gender::Male));
        $this->assertFalse($maleOnly->isVisibleTo(Gender::Female));
        $this->assertFalse($maleOnly->isVisibleTo(null));

        $this->assertTrue($femaleOnly->isVisibleTo(Gender::Female));
        $this->assertFalse($femaleOnly->isVisibleTo(Gender::Male));
    }

    public function test_appearance_group_definitions_are_consistent(): void
    {
        $slugs = [];
        foreach (OwnTagAppearanceGroups::definitions() as $definition) {
            $this->assertNotContains($definition['slug'], $slugs);
            $slugs[] = $definition['slug'];
            $this->assertContains($definition['selection_mode'], [
                OwnTagGroupSelectionMode::Single->value,
                OwnTagGroupSelectionMode::Multi->value,
            ]);
            $this->assertGreaterThanOrEqual(1, $definition['min_selections']);
            $this->assertGreaterThanOrEqual($definition['min_selections'], $definition['max_selections']);
        }

        $this->assertContains('hair', $slugs);
        $this->assertContains('style', $slugs);
        $this->assertArrayHasKey('کچل', OwnTagAppearanceGroups::ensureActiveTags());
        $this->assertSame('hair', OwnTagAppearanceGroups::ensureActiveTags()['کچل']);
    }
}
