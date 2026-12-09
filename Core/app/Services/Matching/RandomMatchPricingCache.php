<?php

namespace App\Services\Matching;

use App\Models\RandomMatchFilterPrice;
use App\Models\RandomMatchFilterType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class RandomMatchPricingCache
{
    public const string CACHE_KEY = 'random_match:pricing';

    /**
     * @return Collection<string, array{id: int, label: string, is_billable: bool, coin_cost: int}>
     */
    public function typesByCode(): Collection
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return collect($cached);
        }

        $now = now();
        $types = RandomMatchFilterType::query()
            ->with(['prices' => function ($query) use ($now): void {
                $query->where('is_active', true)
                    ->where('effective_from', '<=', $now)
                    ->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>', $now))
                    ->orderByDesc('effective_from');
            }])
            ->get();

        $mapped = $types->mapWithKeys(function (RandomMatchFilterType $type): array {
            $price = $type->prices->first();

            return [
                $type->code->value => [
                    'id' => (int) $type->id,
                    'label' => (string) $type->label,
                    'is_billable' => (bool) $type->is_billable,
                    'coin_cost' => $type->is_billable ? (int) ($price?->coin_cost ?? 0) : 0,
                ],
            ];
        })->all();

        Cache::forever(self::CACHE_KEY, $mapped);

        return collect($mapped);
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
