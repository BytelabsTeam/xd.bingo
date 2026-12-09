<?php

namespace Tests\Unit\Services\Tags;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\Tag;
use App\Models\User;
use App\Services\Tags\TagResolutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CatalogTag;
use Tests\TestCase;

class TagResolutionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigns_active_catalog_by_id_and_name_without_creating(): void
    {
        $user = User::factory()->create();
        $active = CatalogTag::make('برون‌گرا', TagType::Personality);
        CatalogTag::make('غیرفعال', TagType::Personality, active: false);

        $before = Tag::query()->count();

        app(TagResolutionService::class)->resolveAndAssign($user, [
            [
                'tag_id' => $active->id,
                'name' => 'نام تازه که در کاتالوگ نیست',
                'type' => TagType::Personality->value,
                'assignment_type' => TagAssignmentType::Self->value,
            ],
        ], TagSource::AiOnboarding);

        $this->assertSame($before, Tag::query()->count());
        $this->assertTrue($user->tags()->whereKey($active->id)->exists());
        $this->assertFalse(Tag::query()->where('name', 'نام تازه که در کاتالوگ نیست')->exists());
    }

    public function test_skips_inactive_catalog_ids(): void
    {
        $user = User::factory()->create();
        $inactive = CatalogTag::make('قدیمی', TagType::Habits, active: false);

        app(TagResolutionService::class)->resolveAndAssign($user, [
            [
                'tag_id' => $inactive->id,
                'type' => TagType::Habits->value,
                'assignment_type' => TagAssignmentType::Desired->value,
            ],
        ], TagSource::AiOnboarding);

        $this->assertFalse($user->tags()->whereKey($inactive->id)->exists());
    }

    public function test_unknown_name_without_catalog_id_is_skipped(): void
    {
        $user = User::factory()->create();
        $before = Tag::query()->count();

        app(TagResolutionService::class)->resolveAndAssign($user, [
            [
                'name' => 'تگی که وجود ندارد',
                'type' => TagType::Lifestyle->value,
                'assignment_type' => TagAssignmentType::Self->value,
            ],
        ], TagSource::AiOnboarding);

        $this->assertSame($before, Tag::query()->count());
        $this->assertSame(0, $user->tags()->count());
    }

    public function test_name_lookup_matches_active_catalog(): void
    {
        $user = User::factory()->create();
        $tag = CatalogTag::make('اهل ورزش', TagType::Habits);

        app(TagResolutionService::class)->resolveAndAssign($user, [
            [
                'name' => 'اهل ورزش',
                'type' => TagType::Habits->value,
                'assignment_type' => TagAssignmentType::Self->value,
            ],
        ], TagSource::AiOnboarding);

        $this->assertTrue(
            $user->tags()
                ->whereKey($tag->id)
                ->wherePivot('assignment_type', TagAssignmentType::Self->value)
                ->exists(),
        );
    }
}
