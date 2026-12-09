<?php

namespace App\Services\Profile;

use App\Enums\Drinking;
use App\Enums\Education;
use App\Enums\Exercise;
use App\Enums\Smoking;
use BackedEnum;

class ProfileMoreInfoOptionsService
{
    public const JOB_MAX_LENGTH = 20;

    public const FIELD_OF_STUDY_MAX_LENGTH = 20;

    /**
     * Catalog for platforms — FA labels only; clients must not hardcode option ids.
     *
     * @return array{
     *     education: array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>},
     *     exercise: array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>},
     *     drinking: array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>},
     *     smoking: array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>},
     *     text_fields: array{
     *         job: array{max_length: int, nullable: bool},
     *         field_of_study: array{max_length: int, nullable: bool}
     *     }
     * }
     */
    public function catalog(): array
    {
        return [
            'education' => $this->enumGroup(Education::cases()),
            'exercise' => $this->enumGroup(Exercise::cases()),
            'drinking' => $this->enumGroup(Drinking::cases()),
            'smoking' => $this->enumGroup(Smoking::cases()),
            'text_fields' => [
                'job' => [
                    'max_length' => self::JOB_MAX_LENGTH,
                    'nullable' => true,
                ],
                'field_of_study' => [
                    'max_length' => self::FIELD_OF_STUDY_MAX_LENGTH,
                    'nullable' => true,
                ],
            ],
        ];
    }

    /**
     * @param  list<BackedEnum&object{label(): string}>  $cases
     * @return array{selection_mode: string, nullable: bool, options: list<array{id: string, label: string}>}
     */
    private function enumGroup(array $cases): array
    {
        $options = [];
        foreach ($cases as $case) {
            $options[] = [
                'id' => $case->value,
                'label' => $case->label(),
            ];
        }

        return [
            'selection_mode' => 'single',
            'nullable' => true,
            'options' => $options,
        ];
    }
}
