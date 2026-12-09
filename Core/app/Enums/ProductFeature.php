<?php

namespace App\Enums;

enum ProductFeature: string
{
    case RandomMatch = 'random_match';
    case Discovery = 'discovery';
    case DirectChat = 'direct_chat';
    case AiMatch = 'ai_match';
    case TagPairMatch = 'tag_pair_match';
    case Likes = 'likes';
    case ProfileViews = 'profile_views';
    case AnonymousLink = 'anonymous_link';
    case ChatAiSuggest = 'chat_ai_suggest';
    case Games = 'games';
    case Support = 'support';

    /** @return array<string, bool> */
    public static function defaults(): array
    {
        $defaults = [];

        foreach (self::cases() as $feature) {
            $defaults[$feature->value] = true;
        }

        return $defaults;
    }

    /** @return list<self> */
    public static function all(): array
    {
        return self::cases();
    }
}
