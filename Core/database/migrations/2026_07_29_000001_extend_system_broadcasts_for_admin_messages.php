<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_broadcasts', function (Blueprint $table): void {
            $table->string('media_ref')->nullable()->after('body');
            $table->string('media_kind', 32)->nullable()->after('media_ref');
            $table->string('media_mime', 128)->nullable()->after('media_kind');
            $table->unsignedInteger('recipient_count')->default(0)->after('status');
            $table->unsignedInteger('sent_count')->default(0)->after('recipient_count');
            $table->unsignedInteger('failed_count')->default(0)->after('sent_count');
            $table->foreignId('created_by')->nullable()->after('failed_count')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('system_broadcasts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn([
                'media_ref',
                'media_kind',
                'media_mime',
                'recipient_count',
                'sent_count',
                'failed_count',
            ]);
        });
    }
};
