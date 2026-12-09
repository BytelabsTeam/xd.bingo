<?php

namespace App\Models;

use App\Enums\MatchPreference;
use App\Enums\RandomMatchQueueStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RandomMatchQueueEntry extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'match_preference',
        'age_min',
        'age_max',
        'filter_province_id',
        'filter_city_id',
        'desired_tag_ids',
        'total_filter_cost_coins',
        'base_join_cost_coins',
        'joined_at',
        'last_ping_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => RandomMatchQueueStatus::class,
            'match_preference' => MatchPreference::class,
            'desired_tag_ids' => 'array',
            'joined_at' => 'datetime',
            'last_ping_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function filterProvince(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'filter_province_id');
    }

    public function filterCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'filter_city_id');
    }

    public function appliedFilters(): HasMany
    {
        return $this->hasMany(RandomMatchQueueFilter::class, 'queue_entry_id');
    }

    public function hasQueueFilters(): bool
    {
        return $this->match_preference !== null
            || $this->age_min !== null
            || $this->age_max !== null
            || $this->filter_province_id !== null
            || $this->filter_city_id !== null
            || ($this->desired_tag_ids !== null && $this->desired_tag_ids !== []);
    }
}
