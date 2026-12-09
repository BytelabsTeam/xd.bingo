<?php

use App\Services\Tags\UnifyTagsCatalogMigrator;
use Illuminate\Database\Migrations\Migration;

/**
 * Collapse the dual vocabulary (tags + own_tags) into one static catalog.
 *
 * Canonical IDs stay own_tags.id. Matching tag_user.tag_id values are remapped.
 * AI-only vocabulary rows are promoted as is_active=false so assignments survive.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new UnifyTagsCatalogMigrator)->run();
    }

    public function down(): void
    {
        throw new \RuntimeException('Cannot reverse unify_tags_catalog; restore from backup.');
    }
};
