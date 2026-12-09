<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->index(
                ['recipient_id', 'product_line', 'request_status', 'created_at'],
                'chat_sessions_incoming_requests_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->dropIndex('chat_sessions_incoming_requests_idx');
        });
    }
};
