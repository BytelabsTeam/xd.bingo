<?php

namespace Tests\Feature\Database;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Runs every migration file (not the sqlite schema dump shortcut).
 * Catches missing migrations that RefreshDatabase + :memory: might mask in other suites.
 */
class RequiredSchemaTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * unify_tags_catalog cannot roll back; skip migrate:rollback on teardown.
     */
    public function runDatabaseMigrations(): void
    {
        $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        $this->app[Kernel::class]->setArtisan(null);
    }

    /** @return array<int, string> */
    private function requiredTables(): array
    {
        return [
            'users',
            'user_platforms',
            'phone_verifications',
            'plans',
            'member_subscriptions',
            'chat_sessions',
            'chat_messages',
            'member_chat_inbox',
            'chat_message_reactions',
            'member_notifications',
            'personal_access_tokens',
        ];
    }

    public function test_required_tables_exist_after_migrations(): void
    {
        foreach ($this->requiredTables() as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Missing table [{$table}]. Run: make migrate (or make migrate-fresh --seed)"
            );
        }
    }

    public function test_user_platforms_has_integration_snapshot_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('user_platforms', 'platform_display_name'));
        $this->assertTrue(Schema::hasColumn('user_platforms', 'platform_avatar_ref'));
        $this->assertTrue(Schema::hasColumn('user_platforms', 'profile_snapshot'));
    }

    public function test_tags_catalog_has_static_columns(): void
    {
        $this->assertTrue(Schema::hasTable('tags'));
        $this->assertTrue(Schema::hasColumn('tags', 'is_active'));
        $this->assertTrue(Schema::hasColumn('tags', 'group_id'));
        $this->assertTrue(Schema::hasColumn('tags', 'sort_order'));
        $this->assertTrue(Schema::hasColumn('tags', 'type'));
        $this->assertFalse(Schema::hasTable('own_tags'));
        $this->assertFalse(Schema::hasTable('own_tag_user'));
        $this->assertTrue(Schema::hasColumn('tag_user', 'assignment_type'));
        $this->assertTrue(Schema::hasColumn('tag_user', 'source'));
        $this->assertFalse(Schema::hasColumn('tags', 'tag_id'));
    }

    public function test_chat_messages_has_reply_to_column(): void
    {
        $this->assertTrue(Schema::hasColumn('chat_messages', 'reply_to_message_id'));
    }

    public function test_member_chat_inbox_has_read_and_reaction_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('member_chat_inbox', 'last_read_message_id'));
        $this->assertTrue(Schema::hasColumn('member_chat_inbox', 'unread_count'));
        $this->assertTrue(Schema::hasColumn('member_chat_inbox', 'partner_last_read_message_id'));
        $this->assertTrue(Schema::hasColumn('member_chat_inbox', 'last_message_reactions_summary'));
    }
}
