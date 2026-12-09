<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('member_chat_inbox', 'muted_at')) {
            return;
        }

        Schema::table('member_chat_inbox', function (Blueprint $table) {
            $table->timestamp('muted_at')->nullable()->after('pinned_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('member_chat_inbox', 'muted_at')) {
            return;
        }

        Schema::table('member_chat_inbox', function (Blueprint $table) {
            $table->dropColumn('muted_at');
        });
    }
};
