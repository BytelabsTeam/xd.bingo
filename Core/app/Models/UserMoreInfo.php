<?php

namespace App\Models;

use App\Enums\Drinking;
use App\Enums\Education;
use App\Enums\Exercise;
use App\Enums\Smoking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserMoreInfo extends Model
{
    protected $fillable = [
        'user_id',
        'job',
        'education',
        'field_of_study',
        'exercise',
        'drinking',
        'smoking',
    ];

    protected function casts(): array
    {
        return [
            'education' => Education::class,
            'exercise' => Exercise::class,
            'drinking' => Drinking::class,
            'smoking' => Smoking::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
