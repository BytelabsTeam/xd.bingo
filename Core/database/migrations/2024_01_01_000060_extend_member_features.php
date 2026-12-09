<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->foreignId('initiator_id')->nullable()->after('member_two_id')->constrained('users')->nullOnDelete();
            $table->foreignId('recipient_id')->nullable()->after('initiator_id')->constrained('users')->nullOnDelete();
            $table->string('request_status', 32)->nullable()->after('status');
            $table->timestamp('request_expires_at')->nullable()->after('request_status');
            $table->string('guest_sender_token', 64)->nullable()->after('request_expires_at');
            $table->string('anonymous_alias', 64)->nullable()->after('guest_sender_token');
            $table->json('metadata')->nullable()->after('anonymous_alias');

            $table->index(['product_line', 'request_status']);
            $table->index(['recipient_id', 'product_line']);
            $table->index('guest_sender_token');
        });

        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->string('guest_sender_token', 64)->nullable()->after('sender_id');
            $table->timestamp('seen_at')->nullable()->after('system_event');
            $table->timestamp('liked_at')->nullable()->after('seen_at');
            $table->string('anonymous_alias', 64)->nullable()->after('liked_at');

            $table->index('guest_sender_token');
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=off');
            DB::statement('CREATE TABLE chat_messages_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                session_id INTEGER NOT NULL,
                sender_id INTEGER NULL,
                guest_sender_token VARCHAR(64) NULL,
                content_type VARCHAR(32) NOT NULL,
                body TEXT NULL,
                media_ref VARCHAR(255) NULL,
                system_event VARCHAR(64) NULL,
                seen_at DATETIME NULL,
                liked_at DATETIME NULL,
                anonymous_alias VARCHAR(64) NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY(session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE,
                FOREIGN KEY(sender_id) REFERENCES users(id) ON DELETE CASCADE
            )');
            DB::statement('INSERT INTO chat_messages_new SELECT id, session_id, sender_id, guest_sender_token, content_type, body, media_ref, system_event, seen_at, liked_at, anonymous_alias, created_at FROM chat_messages');
            DB::statement('DROP TABLE chat_messages');
            DB::statement('ALTER TABLE chat_messages_new RENAME TO chat_messages');
            DB::statement('CREATE INDEX chat_messages_session_id_created_at_index ON chat_messages (session_id, created_at)');
            DB::statement('CREATE INDEX chat_messages_sender_id_created_at_index ON chat_messages (sender_id, created_at)');
            DB::statement('CREATE INDEX chat_messages_guest_sender_token_index ON chat_messages (guest_sender_token)');
            DB::statement('PRAGMA foreign_keys=on');
        } else {
            DB::statement('ALTER TABLE chat_messages MODIFY sender_id BIGINT UNSIGNED NULL');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('referred_by_id')->nullable()->after('referral_code')->constrained('users')->nullOnDelete();
            $table->string('referral_status', 32)->nullable()->after('referred_by_id');
            $table->timestamp('referral_qualified_at')->nullable()->after('referral_status');
            $table->timestamp('referral_rewarded_at')->nullable()->after('referral_qualified_at');
            $table->string('anonymous_link_slug', 32)->nullable()->unique()->after('referral_rewarded_at');
            $table->json('member_preferences')->nullable()->after('anonymous_link_slug');
            $table->string('national_id_hash', 64)->nullable()->after('member_preferences');
            $table->date('verification_birth_date')->nullable()->after('national_id_hash');
            $table->timestamp('verification_rejected_at')->nullable()->after('verification_birth_date');
            $table->boolean('profile_hidden')->default(false)->after('verification_rejected_at');

            $table->index('referred_by_id');
        });

        Schema::create('member_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('blocked_guest_token', 64)->nullable();
            $table->string('scope', 32);
            $table->timestamps();

            $table->unique(['blocker_id', 'blocked_user_id', 'scope']);
            $table->index(['blocker_id', 'scope']);
        });

        Schema::create('member_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 64);
            $table->json('payload')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_notifications');
        Schema::dropIfExists('member_blocks');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['referred_by_id']);
            $table->dropColumn([
                'referred_by_id',
                'referral_status',
                'referral_qualified_at',
                'referral_rewarded_at',
                'anonymous_link_slug',
                'member_preferences',
                'national_id_hash',
                'verification_birth_date',
                'verification_rejected_at',
                'profile_hidden',
            ]);
        });

        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropColumn(['guest_sender_token', 'seen_at', 'liked_at', 'anonymous_alias']);
        });

        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->dropForeign(['initiator_id']);
            $table->dropForeign(['recipient_id']);
            $table->dropColumn([
                'initiator_id',
                'recipient_id',
                'request_status',
                'request_expires_at',
                'guest_sender_token',
                'anonymous_alias',
                'metadata',
            ]);
        });
    }
};
