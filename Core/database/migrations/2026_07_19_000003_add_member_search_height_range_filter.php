<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_search_filter_types')) {
            return;
        }

        $now = now();
        $typeId = DB::table('member_search_filter_types')->where('code', 'HeightRange')->value('id');

        if ($typeId === null) {
            $typeId = DB::table('member_search_filter_types')->insertGetId([
                'code' => 'HeightRange',
                'label' => 'Height range filter',
                'is_billable' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('member_search_filter_types')->where('id', $typeId)->update([
                'label' => 'Height range filter',
                'is_billable' => true,
                'updated_at' => $now,
            ]);
        }

        $effectiveFrom = $now->copy()->subDay();
        $existing = DB::table('member_search_filter_prices')
            ->where('filter_type_id', $typeId)
            ->where('effective_from', $effectiveFrom)
            ->first();

        $payload = [
            'coin_cost' => 5,
            'effective_until' => null,
            'is_active' => true,
            'updated_at' => $now,
        ];

        if ($existing === null) {
            DB::table('member_search_filter_prices')->insert(array_merge($payload, [
                'filter_type_id' => $typeId,
                'effective_from' => $effectiveFrom,
                'created_at' => $now,
            ]));
        } else {
            DB::table('member_search_filter_prices')->where('id', $existing->id)->update($payload);
        }

        Cache::forget('member_search:pricing');
    }

    public function down(): void
    {
        if (! Schema::hasTable('member_search_filter_types')) {
            return;
        }

        $typeId = DB::table('member_search_filter_types')->where('code', 'HeightRange')->value('id');
        if ($typeId === null) {
            return;
        }

        DB::table('member_search_filter_prices')->where('filter_type_id', $typeId)->delete();
        DB::table('member_search_filter_types')->where('id', $typeId)->delete();

        Cache::forget('member_search:pricing');
    }
};
