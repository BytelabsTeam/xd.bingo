<?php

namespace App\Services\MiniApp\Support;

use Illuminate\Support\Facades\Log;

trait SafelyResolves
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|array{}
     */
    protected function safe(callable $callback, mixed $default = [])
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            Log::warning('MiniApp bootstrap partial failure', ['message' => $e->getMessage()]);

            return $default;
        }
    }
}
