<?php

namespace App\Services\Tags;

use App\Enums\TagType;
use App\Jobs\TranslateTagJob;
use App\Models\Tag;
use Illuminate\Support\Str;

class TagService
{
    public function normalizeName(string $name): string
    {
        return Str::lower(trim($name));
    }

    /**
     * Admin / seeder catalog insert. Never call from AI resolution.
     */
    public function findOrCreate(string $name, TagType $type, bool $active = true): Tag
    {
        $normalized = $this->normalizeName($name);
        $display = trim($name);

        $attributes = [
            'name' => $display !== '' ? $display : $normalized,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('tags', 'is_active')) {
            $attributes['is_active'] = $active;
            $attributes['sort_order'] = 0;
        }

        $tag = Tag::query()->firstOrCreate(
            [
                'name_normalized' => $normalized,
                'type' => $type,
            ],
            $attributes,
        );

        if ($tag->wasRecentlyCreated) {
            TranslateTagJob::dispatch($tag->id);
        }

        return $tag;
    }

    public function findActive(string $name, TagType $type): ?Tag
    {
        return Tag::query()
            ->where('name_normalized', $this->normalizeName($name))
            ->where('type', $type)
            ->where('is_active', true)
            ->first();
    }
}
