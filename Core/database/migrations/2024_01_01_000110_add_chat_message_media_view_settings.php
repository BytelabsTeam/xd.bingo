<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->string('media_view_mode', 32)->default('Normal')->after('media_kind');
            $table->unsignedSmallInteger('media_view_duration_seconds')->nullable()->after('media_view_mode');
        });

        Schema::create('chat_message_media_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->foreignId('viewer_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->unique(['message_id', 'viewer_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_message_media_views');

        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropColumn(['media_view_mode', 'media_view_duration_seconds']);
        });
    }
};
