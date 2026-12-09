<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Models\UserMoreInfo;

/**
 * Optional lifestyle / education extras nested under profile surfaces as `more_info`.
 */
class UserMoreInfoResource
{
    /**
     * @return array{
     *     job: string|null,
     *     education: string|null,
     *     field_of_study: string|null,
     *     exercise: string|null,
     *     drinking: string|null,
     *     smoking: string|null
     * }
     */
    public static function fromUser(User $user): array
    {
        $info = $user->relationLoaded('moreInfo')
            ? $user->moreInfo
            : $user->moreInfo()->first();

        return self::fromModel($info);
    }

    /**
     * @return array{
     *     job: string|null,
     *     education: string|null,
     *     field_of_study: string|null,
     *     exercise: string|null,
     *     drinking: string|null,
     *     smoking: string|null
     * }
     */
    public static function fromModel(?UserMoreInfo $info): array
    {
        return [
            'job' => $info?->job,
            'education' => $info?->education?->value,
            'field_of_study' => $info?->field_of_study,
            'exercise' => $info?->exercise?->value,
            'drinking' => $info?->drinking?->value,
            'smoking' => $info?->smoking?->value,
        ];
    }
}
