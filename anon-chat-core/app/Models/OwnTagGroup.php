<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\OwnTagGroupSelectionMode;
use App\Enums\TagType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OwnTagGroup extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'category',
        'selection_mode',
        'min_selections',
        'max_selections',
        'is_required',
        'visible_to_gender',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'category' => TagType::class,
            'selection_mode' => OwnTagGroupSelectionMode::class,
            'min_selections' => 'integer',
            'max_selections' => 'integer',
            'is_required' => 'boolean',
            'visible_to_gender' => Gender::class,
            'sort_order' => 'integer',
        ];
    }

    public function ownTags(): HasMany
    {
        return $this->hasMany(OwnTag::class, 'group_id');
    }

    public function isVisibleTo(?Gender $gender): bool
    {
        if ($this->visible_to_gender === null) {
            return true;
        }

        return $gender !== null && $this->visible_to_gender === $gender;
    }
}
