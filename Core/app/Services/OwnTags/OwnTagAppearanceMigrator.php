<?php

namespace App\Services\OwnTags;

use App\Enums\TagType;
use App\Models\OwnTagGroup;
use App\Services\Tags\TagService;
use App\Support\OwnTagAppearanceGroups;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OwnTagAppearanceMigrator
{
    public function __construct(
        private readonly TagService $tags,
    ) {}

    public function seedGroups(): void
    {
        $now = now();

        foreach (OwnTagAppearanceGroups::definitions() as $definition) {
            OwnTagGroup::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'category' => TagType::Appearance->value,
                    'selection_mode' => $definition['selection_mode'],
                    'min_selections' => $definition['min_selections'],
                    'max_selections' => $definition['max_selections'],
                    'is_required' => $definition['is_required'],
                    'visible_to_gender' => $definition['visible_to_gender'],
                    'sort_order' => $definition['sort_order'],
                    'updated_at' => $now,
                ],
            );
        }
    }

    /**
     * Production-safe catalog reshape: rename, map groups, deactivate soft tags, ensure options.
     * Works on pre-unify `own_tags` and post-unify `tags`.
     */
    public function migrateCatalog(): void
    {
        $this->seedGroups();

        $groupsBySlug = OwnTagGroup::query()
            ->where('category', TagType::Appearance)
            ->get()
            ->keyBy('slug');

        DB::transaction(function () use ($groupsBySlug): void {
            $this->applyRenames();
            $this->mapGroups($groupsBySlug);
            $this->deactivateSoftTags();
            $this->ensureActiveTags($groupsBySlug);
            $this->deactivateUngroupedAppearance();
        });
    }

    private function catalogTable(): string
    {
        if (Schema::hasTable('own_tags')) {
            return 'own_tags';
        }

        return 'tags';
    }

    private function typeColumn(): string
    {
        $table = $this->catalogTable();

        return Schema::hasColumn($table, 'category') ? 'category' : 'type';
    }

    private function applyRenames(): void
    {
        $table = $this->catalogTable();
        $typeCol = $this->typeColumn();
        $hasTagId = Schema::hasColumn($table, 'tag_id');

        foreach (OwnTagAppearanceGroups::renames() as $from => $to) {
            $ownTag = DB::table($table)
                ->where($typeCol, TagType::Appearance->value)
                ->where('name', $from)
                ->first();

            if ($ownTag === null) {
                continue;
            }

            $normalized = $this->tags->normalizeName($to);
            $collision = DB::table($table)
                ->where($typeCol, TagType::Appearance->value)
                ->where('name_normalized', $normalized)
                ->where('id', '!=', $ownTag->id)
                ->exists();

            if ($collision) {
                DB::table($table)->where('id', $ownTag->id)->update(['is_active' => false]);

                continue;
            }

            $update = [
                'name' => $to,
                'name_normalized' => $normalized,
            ];
            if ($hasTagId) {
                $update['tag_id'] = $this->tags->findOrCreate($to, TagType::Appearance)->id;
            }

            DB::table($table)->where('id', $ownTag->id)->update($update);
        }
    }

    /** @param \Illuminate\Support\Collection<string, OwnTagGroup> $groupsBySlug */
    private function mapGroups($groupsBySlug): void
    {
        $table = $this->catalogTable();
        $typeCol = $this->typeColumn();
        $map = OwnTagAppearanceGroups::nameToGroupSlug();

        $appearanceTags = DB::table($table)
            ->where($typeCol, TagType::Appearance->value)
            ->get();

        foreach ($appearanceTags as $ownTag) {
            $slug = $map[$ownTag->name] ?? null;
            if ($slug === null) {
                continue;
            }

            $group = $groupsBySlug->get($slug);
            if ($group === null) {
                continue;
            }

            if ((int) $ownTag->group_id !== (int) $group->id) {
                DB::table($table)->where('id', $ownTag->id)->update(['group_id' => $group->id]);
            }
        }
    }

    private function deactivateSoftTags(): void
    {
        $table = $this->catalogTable();
        $typeCol = $this->typeColumn();
        $names = OwnTagAppearanceGroups::softNamesToDeactivate();

        DB::table($table)
            ->where($typeCol, TagType::Appearance->value)
            ->whereIn('name', $names)
            ->update(['is_active' => false, 'group_id' => null]);
    }

    /** @param \Illuminate\Support\Collection<string, OwnTagGroup> $groupsBySlug */
    private function ensureActiveTags($groupsBySlug): void
    {
        $table = $this->catalogTable();
        $typeCol = $this->typeColumn();
        $hasTagId = Schema::hasColumn($table, 'tag_id');
        $sort = 10;

        foreach (OwnTagAppearanceGroups::ensureActiveTags() as $name => $slug) {
            $group = $groupsBySlug->get($slug);
            if ($group === null) {
                continue;
            }

            $normalized = $this->tags->normalizeName($name);
            $ownTag = DB::table($table)
                ->where($typeCol, TagType::Appearance->value)
                ->where('name_normalized', $normalized)
                ->first();

            $payload = [
                'name' => $name,
                'name_normalized' => $normalized,
                $typeCol => TagType::Appearance->value,
                'group_id' => $group->id,
                'is_active' => true,
                'updated_at' => now(),
            ];
            if ($hasTagId) {
                $payload['tag_id'] = $this->tags->findOrCreate($name, TagType::Appearance)->id;
            }

            if ($ownTag === null) {
                DB::table($table)->insert([
                    ...$payload,
                    'sort_order' => $sort,
                    'created_at' => now(),
                ]);
            } else {
                $payload['sort_order'] = ((int) $ownTag->sort_order) > 0 ? $ownTag->sort_order : $sort;
                DB::table($table)->where('id', $ownTag->id)->update($payload);
            }

            $sort += 10;
        }
    }

    private function deactivateUngroupedAppearance(): void
    {
        $table = $this->catalogTable();
        $typeCol = $this->typeColumn();

        DB::table($table)
            ->where($typeCol, TagType::Appearance->value)
            ->whereNull('group_id')
            ->where('is_active', true)
            ->update(['is_active' => false]);
    }
}
