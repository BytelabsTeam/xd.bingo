<?php

namespace App\Models;

use App\Enums\TagType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    protected $table = 'tags';

    protected $fillable = [
        'name',
        'name_normalized',
        'translations',
        'type',
        'group_id',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'type' => TagType::class,
            'translations' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'group_id' => 'integer',
        ];
    }

    public function getCategoryAttribute(): TagType
    {
        return $this->type;
    }

    public function setCategoryAttribute(mixed $value): void
    {
        $this->type = $value instanceof TagType ? $value : TagType::from((string) $value);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(OwnTagGroup::class, 'group_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tag_user', 'tag_id', 'user_id')
            ->withPivot(['assignment_type', 'source'])
            ->withTimestamps();
    }
}
