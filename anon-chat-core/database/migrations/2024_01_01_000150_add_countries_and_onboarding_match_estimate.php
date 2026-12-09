<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('sort_order');
        });

        Schema::table('provinces', function (Blueprint $table): void {
            $table->foreignId('country_id')->nullable()->after('id')->constrained('countries')->nullOnDelete();
        });

        $iranId = DB::table('countries')->insertGetId([
            'name' => 'ایران',
            'slug' => 'iran',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('provinces')->whereNull('country_id')->update(['country_id' => $iranId]);

        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->unsignedSmallInteger('nearby_match_estimate')->nullable()->after('missing_requirements');
        });
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->dropColumn('nearby_match_estimate');
        });

        Schema::table('provinces', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('country_id');
        });

        Schema::dropIfExists('countries');
    }
};
