<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Enums\TagAssignmentType;
use App\Enums\TagType;

final class OnboardingPhase
{
    public const BASE_DATA_DISPLAY_NAME = 'base_data_display_name';

    public const BASE_DATA_GENDER = 'base_data_gender';

    public const BASE_DATA_BIRTH_DATE = 'base_data_birth_date';

    public const LOCATION = 'location';

    public const LOCATION_CONFIRM = 'location_confirm';

    public const LOOKING_FOR = 'looking_for';

    public const OWN_TAG_APPEARANCE = 'self_appearance';

    public const MATCH_PREVIEW = 'match_preview';

    public const PHOTO = 'photo';

    public const BEHAVIOR_SYNTHESIS = 'behavior_synthesis';

    public const CONFIRM = 'confirm';

    /** @var list<string> */
    public const BASE_DATA_PHASES = [
        self::BASE_DATA_DISPLAY_NAME,
        self::BASE_DATA_GENDER,
        self::BASE_DATA_BIRTH_DATE,
    ];

    /** @var list<string> */
    public const BASE_DATA_REQUIREMENT_KEYS = [
        'display_name',
        'gender',
        'birth_date',
    ];

    public static function selfTags(TagType $type): string
    {
        return "self_tags_{$type->value}";
    }

    public static function desiredTags(TagType $type): string
    {
        return "desired_tags_{$type->value}";
    }

    public static function isTagPhase(string $phase): bool
    {
        return str_starts_with($phase, 'self_tags_') || str_starts_with($phase, 'desired_tags_');
    }

    public static function isBaseDataPhase(string $phase): bool
    {
        return in_array($phase, self::BASE_DATA_PHASES, true);
    }

    public static function isLookingForPhase(string $phase): bool
    {
        return $phase === self::LOOKING_FOR;
    }

    public static function isOwnTagAppearancePhase(string $phase): bool
    {
        return $phase === self::OWN_TAG_APPEARANCE;
    }

    public static function tagTypeValue(string $phase): ?string
    {
        if (str_starts_with($phase, 'self_tags_')) {
            return substr($phase, strlen('self_tags_'));
        }

        if (str_starts_with($phase, 'desired_tags_')) {
            return substr($phase, strlen('desired_tags_'));
        }

        return null;
    }

    public static function assignmentTypeForPhase(string $phase): ?TagAssignmentType
    {
        if (str_starts_with($phase, 'self_tags_')) {
            return TagAssignmentType::Self;
        }

        if (str_starts_with($phase, 'desired_tags_')) {
            return TagAssignmentType::Desired;
        }

        return null;
    }

    public static function baseDataPhaseForRequirement(string $requirement): ?string
    {
        return match ($requirement) {
            'display_name' => self::BASE_DATA_DISPLAY_NAME,
            'gender' => self::BASE_DATA_GENDER,
            'birth_date' => self::BASE_DATA_BIRTH_DATE,
            default => null,
        };
    }
}
