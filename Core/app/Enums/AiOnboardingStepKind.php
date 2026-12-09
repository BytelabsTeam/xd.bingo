<?php

namespace App\Enums;

enum AiOnboardingStepKind: string
{
    case BaseDataDisplayName = 'base_data_display_name';
    case BaseDataGender = 'base_data_gender';
    case BaseDataBirthDate = 'base_data_birth_date';
    case Location = 'location';
    case LookingFor = 'looking_for';
    case OwnTagAppearance = 'own_tag_appearance';
    case TagCollection = 'tag_collection';
    case MatchPreview = 'match_preview';
    case Photo = 'photo';
    case BehaviorSynthesis = 'behavior_synthesis';
    case Confirm = 'confirm';
    case HardcodedMessage = 'hardcoded_message';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $kind) => $kind->value, self::cases());
    }

    public function isBuiltIn(): bool
    {
        return $this !== self::HardcodedMessage;
    }

    public function usesTagType(): bool
    {
        return match ($this) {
            self::TagCollection, self::HardcodedMessage => true,
            default => false,
        };
    }
}
