<?php

namespace App\Services\OwnTags;

use App\Enums\OwnTagGroupSelectionMode;
use App\Enums\TagType;
use App\Http\Resources\OwnTagGroupResource;
use App\Http\Resources\OwnTagResource;
use App\Jobs\TranslateTagJob;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Services\Tags\TagService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OwnTagCatalogService
{
    public function __construct(
        private readonly TagService $tags,
        private readonly OwnTagAssignmentService $assignments,
    ) {}

    public function maxPerUser(): ?int
    {
        return $this->assignments->maxPerUser();
    }

    /** @return Collection<int, OwnTag> */
    public function listActive(?TagType $category = null): Collection
    {
        $query = OwnTag::query()
            ->with('group')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($category !== null) {
            $query->where('type', $category);
        }

        return $query->get();
    }

    public function listActiveResource(?TagType $category = null): AnonymousResourceCollection
    {
        return OwnTagResource::collection($this->listActive($category));
    }

    /**
     * @return Collection<int, OwnTagGroup>
     */
    public function listActiveGroups(?TagType $category = null): Collection
    {
        $query = OwnTagGroup::query()
            ->with(['ownTags' => function ($q): void {
                $q->where('is_active', true)->orderBy('sort_order')->orderBy('name');
            }])
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($category !== null) {
            $query->where('category', $category);
        }

        return $query->get()->filter(
            static fn (OwnTagGroup $group): bool => $group->ownTags->isNotEmpty(),
        )->values();
    }

    public function listActiveGroupsResource(?TagType $category = null): AnonymousResourceCollection
    {
        return OwnTagGroupResource::collection($this->listActiveGroups($category));
    }

    /**
     * Rewrite Appearance group selection rules for Desired (partner-preference) UI.
     * Soft categories are left unchanged. Does not mutate DB rows.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    public function applyDesiredAppearanceGroupRules(array $groups): array
    {
        return array_values(array_map(static function (array $group): array {
            if (($group['category'] ?? null) !== TagType::Appearance->value) {
                return $group;
            }

            $tags = $group['tags'] ?? [];
            // Nested OwnTagResource collections may still be objects after parent ->resolve().
            if ($tags instanceof \Illuminate\Http\Resources\Json\JsonResource) {
                $tags = $tags->resolve();
            } elseif ($tags instanceof \Illuminate\Support\Collection) {
                $tags = $tags->values()->all();
            }
            if (! is_array($tags)) {
                $tags = [];
            }
            $group['tags'] = $tags;

            $optionCount = count($tags);
            // Desired Appearance: optional multi-select of every option in the group.
            $group['selection_mode'] = OwnTagGroupSelectionMode::Multi->value;
            $group['min_selections'] = 0;
            $group['max_selections'] = max($optionCount, 1);
            $group['is_required'] = false;

            return $group;
        }, $groups));
    }

    /**
     * @return Collection<int, OwnTag>
     */
    public function exportAll(?TagType $category = null): Collection
    {
        $query = OwnTag::query()
            ->with('group')
            ->orderBy('type')
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($category !== null) {
            $query->where('type', $category);
        }

        return $query->get();
    }

    /**
     * @param  array{name: string, category: string, is_active?: bool, sort_order?: int, group_slug?: string|null}  $data
     */
    public function create(array $data): OwnTag
    {
        $category = TagType::from($data['category']);
        $this->assertCollectableCategory($category);

        $name = trim($data['name']);
        $normalized = $this->tags->normalizeName($name);
        $this->assertUniqueName($normalized, $category);
        $groupId = $this->resolveGroupId($data['group_slug'] ?? null, $category);

        $tag = OwnTag::query()->create([
            'name' => $name,
            'name_normalized' => $normalized,
            'type' => $category,
            'group_id' => $groupId,
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        TranslateTagJob::dispatch($tag->id);

        return $tag;
    }

    /**
     * @param  array{name?: string, category?: string, is_active?: bool, sort_order?: int, group_slug?: string|null}  $data
     */
    public function update(OwnTag $ownTag, array $data): OwnTag
    {
        $category = isset($data['category'])
            ? TagType::from($data['category'])
            : $ownTag->type;

        // Promoted Behavior rows may stay Behavior; creating new Behavior via admin is still blocked.
        if ($category === TagType::Behavior && $ownTag->type !== TagType::Behavior) {
            $this->assertCollectableCategory($category);
        } elseif ($category !== TagType::Behavior) {
            $this->assertCollectableCategory($category);
        }

        $name = array_key_exists('name', $data) ? trim((string) $data['name']) : $ownTag->name;
        $normalized = $this->tags->normalizeName($name);
        $this->assertUniqueName($normalized, $category, $ownTag->id);

        $groupId = $ownTag->group_id;
        if (array_key_exists('group_slug', $data)) {
            $groupId = $this->resolveGroupId($data['group_slug'], $category);
        }

        $nameChanged = $ownTag->name !== $name || $ownTag->name_normalized !== $normalized;

        $ownTag->update([
            'name' => $name,
            'name_normalized' => $normalized,
            'type' => $category,
            'group_id' => $groupId,
            'is_active' => $data['is_active'] ?? $ownTag->is_active,
            'sort_order' => $data['sort_order'] ?? $ownTag->sort_order,
        ]);

        if ($nameChanged) {
            TranslateTagJob::dispatch($ownTag->id);
        }

        return $ownTag->fresh(['group']);
    }

    public function delete(OwnTag $ownTag): array
    {
        $assignedCount = $ownTag->users()->count();

        if ($assignedCount > 0) {
            $ownTag->update(['is_active' => false]);

            return ['deleted' => false, 'deactivated' => true];
        }

        $ownTag->delete();

        return ['deleted' => true, 'deactivated' => false];
    }

    /**
     * @param  list<array{name: string, category: string, is_active?: bool, sort_order?: int, group_slug?: string|null}>  $rows
     * @return array{upserted: int, skipped: int}
     */
    public function bulkUpsert(array $rows): array
    {
        $prepared = [];
        $skipped = 0;
        $groupsBySlug = OwnTagGroup::query()->get()->keyBy('slug');

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $category = TagType::tryFrom((string) ($row['category'] ?? ''));

            if ($name === '' || $category === null || $category === TagType::Behavior) {
                $skipped++;

                continue;
            }

            $normalized = $this->tags->normalizeName($name);
            $key = $category->value.'|'.$normalized;

            $groupId = null;
            if (array_key_exists('group_slug', $row) && $row['group_slug'] !== null && $row['group_slug'] !== '') {
                $slug = (string) $row['group_slug'];
                $group = $groupsBySlug->get($slug);
                if ($group === null || $group->category !== $category) {
                    $skipped++;

                    continue;
                }
                $groupId = $group->id;
            }

            $prepared[$key] = [
                'name' => $name,
                'name_normalized' => $normalized,
                'category' => $category,
                'group_id' => $groupId,
                'has_group_slug' => array_key_exists('group_slug', $row),
                'is_active' => array_key_exists('is_active', $row)
                    ? (bool) $row['is_active']
                    : true,
                'sort_order' => (int) ($row['sort_order'] ?? 0),
            ];
        }

        if ($prepared === []) {
            return ['upserted' => 0, 'skipped' => $skipped];
        }

        DB::transaction(function () use ($prepared): void {
            $now = now();
            $upsertRows = [];
            foreach ($prepared as $row) {
                $upsertRows[] = [
                    'name' => $row['name'],
                    'name_normalized' => $row['name_normalized'],
                    'type' => $row['category']->value,
                    'group_id' => $row['group_id'],
                    'is_active' => $row['is_active'],
                    'sort_order' => $row['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $updateColumns = ['name', 'is_active', 'sort_order', 'updated_at'];
            $anyHasGroup = collect($prepared)->contains(static fn (array $row): bool => $row['has_group_slug']);
            if ($anyHasGroup) {
                $updateColumns[] = 'group_id';
            }

            OwnTag::query()->upsert(
                $upsertRows,
                ['type', 'name_normalized'],
                $updateColumns,
            );

            foreach ($prepared as $row) {
                if (! $row['has_group_slug']) {
                    continue;
                }

                OwnTag::query()
                    ->where('type', $row['category'])
                    ->where('name_normalized', $row['name_normalized'])
                    ->update(['group_id' => $row['group_id']]);
            }
        });

        return ['upserted' => count($prepared), 'skipped' => $skipped];
    }

    public function listForAdmin(
        ?TagType $category = null,
        ?string $search = null,
        ?bool $isActive = null,
    ): AnonymousResourceCollection {
        $query = OwnTag::query()->with(['group'])->orderBy('sort_order')->orderByDesc('id');

        if ($category !== null) {
            $query->where('type', $category);
        }

        if ($isActive !== null) {
            $query->where('is_active', $isActive);
        }

        if ($search !== null && $search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('name_normalized', 'like', "%{$search}%");
            });
        }

        return OwnTagResource::collection($query->paginate(30));
    }

    private function resolveGroupId(mixed $groupSlug, TagType $category): ?int
    {
        if ($groupSlug === null || $groupSlug === '') {
            return null;
        }

        $group = OwnTagGroup::query()->where('slug', (string) $groupSlug)->first();
        if ($group === null) {
            throw ValidationException::withMessages([
                'group_slug' => ['Unknown own-tag group slug.'],
            ]);
        }

        if ($group->category !== $category) {
            throw ValidationException::withMessages([
                'group_slug' => ['Group category does not match tag category.'],
            ]);
        }

        return $group->id;
    }

    private function assertUniqueName(string $normalized, TagType $category, ?int $ignoreId = null): void
    {
        $query = OwnTag::query()
            ->where('name_normalized', $normalized)
            ->where('type', $category);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => ['A tag with this name and category already exists.'],
            ]);
        }
    }

    private function assertCollectableCategory(TagType $category): void
    {
        if ($category === TagType::Behavior) {
            throw ValidationException::withMessages([
                'category' => ['Behavior is not a valid own-tag category.'],
            ]);
        }
    }
}
