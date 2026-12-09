<?php

namespace Tests\Unit\Services\Admin;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Exceptions\BusinessRuleException;
use App\Models\Tag;
use App\Models\User;
use App\Services\Admin\AdminTagCatalogService;
use App\Services\Tags\TagService;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTagCatalogServiceTest extends TestCase
{
    use RefreshDatabase;

    private AdminTagCatalogService $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog = new AdminTagCatalogService(app(TagService::class));
    }

    public function test_normalize_on_create_and_rename(): void
    {
        $tag = $this->catalog->create([
            'name' => '  Friendly  ',
            'type' => TagType::Personality->value,
        ]);

        $this->assertSame('Friendly', $tag->name);
        $this->assertSame('friendly', $tag->name_normalized);

        $renamed = $this->catalog->update($tag, ['name' => '  Kind  ']);
        $this->assertSame('Kind', $renamed->name);
        $this->assertSame('kind', $renamed->name_normalized);
    }

    public function test_merge_drops_duplicate_pivot_when_target_already_assigned(): void
    {
        $source = Tag::query()->create([
            'name' => 'source',
            'name_normalized' => 'source',
            'type' => TagType::Habits,
        ]);
        $target = Tag::query()->create([
            'name' => 'target',
            'name_normalized' => 'target',
            'type' => TagType::Habits,
        ]);

        $user = User::factory()->create();
        $user->tags()->attach($source->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($target->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);

        $this->catalog->merge($source, $target);

        $this->assertFalse(Tag::query()->whereKey($source->id)->exists());
        $this->assertSame(
            1,
            $user->tags()
                ->where('tags.id', $target->id)
                ->wherePivot('assignment_type', TagAssignmentType::Self->value)
                ->count(),
        );
    }

    public function test_create_duplicate_throws(): void
    {
        $this->catalog->create([
            'name' => 'Dup',
            'type' => TagType::Interests->value,
        ]);

        try {
            $this->catalog->create([
                'name' => 'dup',
                'type' => TagType::Interests->value,
            ]);
            $this->fail('Expected BusinessRuleException');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AdminTagDuplicateName->value, $e->errorCode);
        }
    }
}
