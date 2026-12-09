<?php

namespace App\Services\Tags;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Collapse the dual vocabulary (tags + own_tags) into one static catalog.
 *
 * Canonical IDs stay own_tags.id. Matching tag_user.tag_id values are remapped.
 * AI-only vocabulary rows are promoted as is_active=false so assignments survive.
 */
class UnifyTagsCatalogMigrator
{
    public function run(): void
    {
        if (! Schema::hasTable('own_tags') || ! Schema::hasColumn('own_tags', 'tag_id')) {
            return;
        }

        $this->addTranslationsToOwnTags();
        $map = $this->promoteAndBuildMap();
        $this->expandOwnTagUserPivot();
        $copied = $this->copyTagUserAssignments($map);
        $jsonRemapped = $this->remapDesiredTagIds($map);
        $this->assertNoOrphanAssignments($map);

        Log::info('tags.unify_catalog', [
            'map_size' => count($map),
            'assignments_copied' => $copied,
            'queue_rows_remapped' => $jsonRemapped,
        ]);

        $this->swapTables();
    }

    private function addTranslationsToOwnTags(): void
    {
        if (Schema::hasColumn('own_tags', 'translations')) {
            return;
        }

        Schema::table('own_tags', function (Blueprint $table): void {
            $table->json('translations')->nullable();
        });
    }

    /**
     * @return array<int, int> old tags.id => own_tags.id
     */
    private function promoteAndBuildMap(): array
    {
        $now = now();
        $map = [];

        $existingLinks = DB::table('own_tags')->whereNotNull('tag_id')->get(['id', 'tag_id', 'translations']);
        foreach ($existingLinks as $row) {
            $oldId = (int) $row->tag_id;
            if ($oldId <= 0) {
                continue;
            }
            if (! isset($map[$oldId])) {
                $map[$oldId] = (int) $row->id;
            }
        }

        $legacyTags = DB::table('tags')->orderBy('id')->get();
        $promoted = 0;
        $collisions = 0;

        foreach ($legacyTags as $legacy) {
            $oldId = (int) $legacy->id;
            if (isset($map[$oldId])) {
                $ownId = $map[$oldId];
                if ($this->translationsEmpty($ownId) && $legacy->translations !== null) {
                    DB::table('own_tags')->where('id', $ownId)->update([
                        'translations' => $legacy->translations,
                    ]);
                }

                continue;
            }

            $type = (string) $legacy->type;
            $normalized = (string) $legacy->name_normalized;

            $existing = DB::table('own_tags')
                ->where('category', $type)
                ->where('name_normalized', $normalized)
                ->orderBy('id')
                ->first();

            if ($existing !== null) {
                $map[$oldId] = (int) $existing->id;
                $collisions++;
                if ($this->translationsEmpty((int) $existing->id) && $legacy->translations !== null) {
                    DB::table('own_tags')->where('id', $existing->id)->update([
                        'translations' => $legacy->translations,
                    ]);
                }

                continue;
            }

            $payload = [
                'name' => (string) $legacy->name,
                'name_normalized' => $normalized,
                'category' => $type,
                'tag_id' => $oldId,
                'is_active' => false,
                'sort_order' => 0,
                'translations' => $legacy->translations,
                'created_at' => $legacy->created_at ?? $now,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn('own_tags', 'group_id')) {
                $payload['group_id'] = null;
            }

            $newId = DB::table('own_tags')->insertGetId($payload);
            $map[$oldId] = $newId;
            $promoted++;
        }

        Log::info('tags.unify_catalog.promote', [
            'legacy_tags' => $legacyTags->count(),
            'promoted_inactive' => $promoted,
            'name_collisions_reused' => $collisions,
            'linked_existing' => count($map) - $promoted,
        ]);

        return $map;
    }

    private function translationsEmpty(int $ownTagId): bool
    {
        $value = DB::table('own_tags')->where('id', $ownTagId)->value('translations');

        return $value === null || $value === '' || $value === '[]' || $value === '{}';
    }

    private function expandOwnTagUserPivot(): void
    {
        if (! Schema::hasColumn('own_tag_user', 'assignment_type')) {
            Schema::table('own_tag_user', function (Blueprint $table): void {
                $table->string('assignment_type', 32)->default(TagAssignmentType::Self->value);
                $table->string('source', 32)->nullable();
            });
        }

        DB::table('own_tag_user')->whereNull('source')->update([
            'source' => TagSource::UserOwn->value,
        ]);

        $this->replaceOwnTagUserUnique();
    }

    private function replaceOwnTagUserUnique(): void
    {
        // MySQL may back the user_id FK with the composite unique (leftmost
        // prefix). Dropping that unique then fails with error 1553 unless
        // dedicated single-column indexes already exist for the FKs.
        $this->ensureSingleColumnIndex('own_tag_user', 'user_id');
        $this->ensureSingleColumnIndex('own_tag_user', 'own_tag_id');

        // Production MySQL kept the old (user_id, own_tag_id) unique when
        // Blueprint::dropUnique was swallowed — Self+Desired on one tag then 1062s.
        $this->dropMatchingUniqueIndexes('own_tag_user', ['user_id', 'own_tag_id']);
        $this->dropUniqueSafely('own_tag_user', ['user_id', 'own_tag_id']);
        $this->dropUniqueByName('own_tag_user', 'own_tag_user_user_id_own_tag_id_unique');

        if ($this->hasExactUniqueIndex('own_tag_user', ['user_id', 'own_tag_id'])) {
            throw new RuntimeException(
                'Cannot expand own_tag_user: unique (user_id, own_tag_id) still exists; Self and Desired cannot coexist.',
            );
        }

        if (! $this->hasExactUniqueIndex('own_tag_user', ['user_id', 'own_tag_id', 'assignment_type'])) {
            Schema::table('own_tag_user', function (Blueprint $table): void {
                $table->unique(['user_id', 'own_tag_id', 'assignment_type']);
            });
        }

        if (! $this->hasExactUniqueIndex('own_tag_user', ['user_id', 'own_tag_id', 'assignment_type'])) {
            throw new RuntimeException(
                'Cannot expand own_tag_user: failed to create unique (user_id, own_tag_id, assignment_type).',
            );
        }
    }

    private function ensureSingleColumnIndex(string $table, string $column): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        if ($this->hasExactIndex($table, [$column])) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column): void {
            $blueprint->index([$column]);
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasExactIndex(string $table, array $columns): bool
    {
        $wanted = $this->normalizeIndexColumns($columns);

        foreach ($this->listIndexes($table) as $info) {
            if ($this->normalizeIndexColumns($info['columns'] ?? []) === $wanted) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, int>  $map
     */
    private function copyTagUserAssignments(array $map): int
    {
        $copied = 0;
        $skipped = 0;

        DB::table('tag_user')->orderBy('id')->chunkById(500, function ($rows) use ($map, &$copied, &$skipped): void {
            foreach ($rows as $row) {
                $oldTagId = (int) $row->tag_id;
                $catalogId = $map[$oldTagId] ?? null;
                if ($catalogId === null) {
                    throw new RuntimeException("Orphan tag_user row id={$row->id} tag_id={$oldTagId} has no catalog map.");
                }

                $exists = DB::table('own_tag_user')
                    ->where('user_id', $row->user_id)
                    ->where('own_tag_id', $catalogId)
                    ->where('assignment_type', $row->assignment_type)
                    ->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                DB::table('own_tag_user')->insert([
                    'user_id' => $row->user_id,
                    'own_tag_id' => $catalogId,
                    'assignment_type' => $row->assignment_type,
                    'source' => $row->source,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
                $copied++;
            }
        });

        Log::info('tags.unify_catalog.copy_assignments', [
            'copied' => $copied,
            'skipped_existing' => $skipped,
        ]);

        return $copied;
    }

    /**
     * @param  array<int, int>  $map
     */
    private function remapDesiredTagIds(array $map): int
    {
        $remapped = 0;
        $entries = DB::table('random_match_queue_entries')
            ->whereNotNull('desired_tag_ids')
            ->orderBy('id')
            ->get(['id', 'desired_tag_ids']);

        foreach ($entries as $entry) {
            $raw = $entry->desired_tag_ids;
            $ids = is_string($raw) ? json_decode($raw, true) : $raw;
            if (! is_array($ids) || $ids === []) {
                continue;
            }

            $next = [];
            foreach ($ids as $id) {
                $oldId = (int) $id;
                if ($oldId <= 0) {
                    continue;
                }
                $catalogId = $map[$oldId] ?? null;
                if ($catalogId === null) {
                    continue;
                }
                $next[] = $catalogId;
            }
            $next = array_values(array_unique($next));

            DB::table('random_match_queue_entries')->where('id', $entry->id)->update([
                'desired_tag_ids' => json_encode($next),
            ]);
            $remapped++;
        }

        return $remapped;
    }

    /**
     * @param  array<int, int>  $map
     */
    private function assertNoOrphanAssignments(array $map): void
    {
        $orphan = DB::table('tag_user')
            ->whereNotIn('tag_id', array_keys($map) === [] ? [0] : array_keys($map))
            ->count();

        if ($orphan > 0) {
            throw new RuntimeException("Cannot drop legacy tags: {$orphan} tag_user rows have no catalog map.");
        }
    }

    private function swapTables(): void
    {
        Schema::disableForeignKeyConstraints();

        $this->dropForeignSafely('own_tags', 'tag_id');
        $this->dropForeignSafely('own_tag_user', 'own_tag_id');
        $this->dropForeignSafely('own_tag_user', 'user_id');
        $this->dropForeignSafely('tag_user', 'tag_id');
        $this->dropForeignSafely('tag_user', 'user_id');

        Schema::table('own_tags', function (Blueprint $table): void {
            $table->dropColumn('tag_id');
        });

        $this->renameOwnTagsCategoryToType();

        Schema::dropIfExists('tag_user');
        Schema::dropIfExists('tags');

        Schema::rename('own_tags', 'tags');
        Schema::rename('own_tag_user', 'tag_user');

        Schema::table('tag_user', function (Blueprint $table): void {
            $table->renameColumn('own_tag_id', 'tag_id');
        });

        Schema::table('tag_user', function (Blueprint $table): void {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('tag_id')->references('id')->on('tags')->cascadeOnDelete();
            $table->index(['tag_id', 'assignment_type']);
            $table->index(['user_id', 'assignment_type']);
        });

        Schema::enableForeignKeyConstraints();
    }

    private function renameOwnTagsCategoryToType(): void
    {
        $this->dropUniqueSafely('own_tags', ['category', 'name_normalized']);

        if ($this->hasIndex('own_tags', 'own_tags_is_active_category_sort_order_index')) {
            try {
                Schema::table('own_tags', function (Blueprint $table): void {
                    $table->dropIndex(['is_active', 'category', 'sort_order']);
                });
            } catch (Throwable) {
                // SQLite table rebuild may have already dropped it.
            }
        }

        Schema::table('own_tags', function (Blueprint $table): void {
            $table->renameColumn('category', 'type');
        });

        try {
            Schema::table('own_tags', function (Blueprint $table): void {
                $table->unique(['type', 'name_normalized']);
                $table->index(['is_active', 'type', 'sort_order']);
            });
        } catch (Throwable) {
            // Indexes already exist after a table rebuild.
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function dropUniqueSafely(string $table, array $columns): void
    {
        try {
            Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
                $blueprint->dropUnique($columns);
            });
        } catch (Throwable) {
            // SQLite / missing index name.
        }
    }

    /**
     * Drop every unique index whose column set equals $columns (order-insensitive).
     *
     * @param  list<string>  $columns
     */
    private function dropMatchingUniqueIndexes(string $table, array $columns): void
    {
        $wanted = $this->normalizeIndexColumns($columns);

        foreach ($this->listIndexes($table) as $info) {
            if (! ($info['unique'] ?? false)) {
                continue;
            }

            $cols = $this->normalizeIndexColumns($info['columns'] ?? []);
            if ($cols !== $wanted) {
                continue;
            }

            $name = (string) ($info['name'] ?? '');
            if ($name === '' || $name === 'primary') {
                continue;
            }

            $this->dropUniqueByName($table, $name);
        }
    }

    private function dropUniqueByName(string $table, string $indexName): void
    {
        if ($indexName === '') {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($indexName): void {
                $blueprint->dropUnique($indexName);
            });
        } catch (Throwable) {
            // Fall through to raw DDL for MySQL.
        }

        if (! $this->hasIndex($table, $indexName)) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            try {
                DB::statement(sprintf(
                    'ALTER TABLE `%s` DROP INDEX `%s`',
                    str_replace('`', '``', $table),
                    str_replace('`', '``', $indexName),
                ));
            } catch (Throwable $e) {
                // Error 1553: index still backs a foreign key — ensure dedicated
                // column indexes exist, then retry once.
                if (! str_contains($e->getMessage(), '1553')) {
                    throw $e;
                }

                foreach ($this->indexColumns($table, $indexName) as $column) {
                    $this->ensureSingleColumnIndex($table, $column);
                }

                DB::statement(sprintf(
                    'ALTER TABLE `%s` DROP INDEX `%s`',
                    str_replace('`', '``', $table),
                    str_replace('`', '``', $indexName),
                ));
            }
        }
    }

    /**
     * @return list<string>
     */
    private function indexColumns(string $table, string $indexName): array
    {
        foreach ($this->listIndexes($table) as $info) {
            if (($info['name'] ?? '') !== $indexName) {
                continue;
            }

            return array_values(array_map(
                static fn (mixed $column): string => (string) $column,
                $info['columns'] ?? [],
            ));
        }

        return [];
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasExactUniqueIndex(string $table, array $columns): bool
    {
        $wanted = $this->normalizeIndexColumns($columns);

        foreach ($this->listIndexes($table) as $info) {
            if (! ($info['unique'] ?? false)) {
                continue;
            }

            if ($this->normalizeIndexColumns($info['columns'] ?? []) === $wanted) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function normalizeIndexColumns(array $columns): array
    {
        $normalized = array_values(array_map(
            static fn (mixed $column): string => strtolower((string) $column),
            $columns,
        ));
        sort($normalized);

        return $normalized;
    }

    /**
     * @return list<array{name?: string, columns?: list<string>, unique?: bool}>
     */
    private function listIndexes(string $table): array
    {
        try {
            /** @var list<array{name?: string, columns?: list<string>, unique?: bool}> $indexes */
            $indexes = Schema::getConnection()->getSchemaBuilder()->getIndexes($table);

            return $indexes;
        } catch (Throwable) {
            return [];
        }
    }

    private function dropForeignSafely(string $table, string $column): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                $blueprint->dropForeign([$column]);
            });
        } catch (Throwable) {
            // SQLite / missing FK name — table rebuild or already dropped.
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        foreach ($this->listIndexes($table) as $info) {
            if (($info['name'] ?? '') === $index) {
                return true;
            }
        }

        return false;
    }
}
