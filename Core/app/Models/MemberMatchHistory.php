<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberMatchHistory extends Model
{
    protected $table = 'member_match_history';

    public $timestamps = false;

    protected $fillable = ['user_a_id', 'user_b_id', 'matched_at'];

    protected function casts(): array
    {
        return [
            'matched_at' => 'datetime',
        ];
    }

    public function userA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_a_id');
    }

    public function userB(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_b_id');
    }
}
