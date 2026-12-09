<?php

namespace App\Models;

use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use Illuminate\Database\Eloquent\Model;

class AiOnboardingStep extends Model
{
    protected $fillable = [
        'key',
        'title',
        'kind',
        'tag_type',
        'tag_types',
        'assignment_type',
        'enabled',
        'sort_order',
        'prompts',
        'hardcoded_messages',
        'extraction_config',
    ];

    protected function casts(): array
    {
        return [
            'kind' => AiOnboardingStepKind::class,
            'tag_type' => TagType::class,
            'tag_types' => 'array',
            'assignment_type' => TagAssignmentType::class,
            'enabled' => 'boolean',
            'sort_order' => 'integer',
            'title' => 'array',
            'prompts' => 'array',
            'hardcoded_messages' => 'array',
            'extraction_config' => 'array',
        ];
    }
}
