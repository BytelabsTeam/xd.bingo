<?php

namespace App\Services\Observability;

use Illuminate\Support\Str;

class DbQueryAnalyzer
{
    public function operation(string $sql): string
    {
        $verb = strtoupper(substr(ltrim($sql), 0, 6));

        return match (true) {
            str_starts_with($verb, 'SELECT') => 'select',
            str_starts_with($verb, 'INSERT') => 'insert',
            str_starts_with($verb, 'UPDATE') => 'update',
            str_starts_with($verb, 'DELETE') => 'delete',
            default => 'other',
        };
    }

    public function tableGroup(string $sql): string
    {
        $whitelist = config('monitoring.db_table_whitelist', []);

        if (preg_match('/\b(?:from|into|update|join)\s+[`"]?([a-z0-9_]+)[`"]?/i', $sql, $matches) === 1) {
            $table = Str::lower($matches[1]);

            if (in_array($table, $whitelist, true)) {
                return $table;
            }
        }

        return 'other';
    }
}
