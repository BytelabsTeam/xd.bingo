<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_platforms', function (Blueprint $table): void {
            $table->string('platform_display_name')->nullable()->after('external_user_id');
            $table->string('platform_avatar_ref', 512)->nullable()->after('platform_display_name');
            $table->json('profile_snapshot')->nullable()->after('platform_avatar_ref');
        });
    }

    public function down(): void
    {
        Schema::table('user_platforms', function (Blueprint $table): void {
            $table->dropColumn(['platform_display_name', 'platform_avatar_ref', 'profile_snapshot']);
        });
    }
};
