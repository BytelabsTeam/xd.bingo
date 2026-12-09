<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramCallbackToken extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'token';

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'token',
        'external_user_id',
        'action',
        'payload',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
