<?php

namespace Tests\Support;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\OwnTag;
use App\Models\Tag;
use App\Models\User;

final class CatalogTag
{
    public static function make(string $name, TagType $type, bool $active = true, int $sortOrder = 0): OwnTag
    {
        /** @var OwnTag $tag */
        $tag = OwnTag::query()->create([
            'name' => $name,
            'name_normalized' => mb_strtolower(trim($name)),
            'type' => $type,
            'is_active' => $active,
            'sort_order' => $sortOrder,
        ]);

        return $tag;
    }

    public static function attachOwn(User $user, Tag $tag): void
    {
        $user->tags()->syncWithoutDetaching([
            $tag->id => [
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => TagSource::UserOwn->value,
            ],
        ]);
    }
}
