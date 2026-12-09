<?php

namespace App\DTO\Profile;

use App\Enums\Drinking;
use App\Enums\Education;
use App\Enums\Exercise;
use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Enums\Smoking;

readonly class ProfileUpdateData
{
    /**
     * @param  list<int>|null  $ownTagIds  null = do not update own tags
     */
    public function __construct(
        public ?string $displayName = null,
        public ?Gender $gender = null,
        public ?LookingFor $lookingFor = null,
        public ?string $birthDate = null,
        public ?int $provinceId = null,
        public ?int $cityId = null,
        public ?string $bio = null,
        public ?string $avatarPath = null,
        public ?int $height = null,
        public bool $updateHeight = false,
        public ?array $ownTagIds = null,
        public ?string $job = null,
        public bool $updateJob = false,
        public ?Education $education = null,
        public bool $updateEducation = false,
        public ?string $fieldOfStudy = null,
        public bool $updateFieldOfStudy = false,
        public ?Exercise $exercise = null,
        public bool $updateExercise = false,
        public ?Drinking $drinking = null,
        public bool $updateDrinking = false,
        public ?Smoking $smoking = null,
        public bool $updateSmoking = false,
    ) {}

    /** @return array<string, mixed> */
    public function toModelAttributes(): array
    {
        $attrs = [];

        if ($this->displayName !== null) {
            $attrs['display_name'] = $this->displayName;
        }
        if ($this->gender !== null) {
            $attrs['gender'] = $this->gender;
        }
        if ($this->lookingFor !== null) {
            $attrs['looking_for'] = $this->lookingFor;
        }
        if ($this->birthDate !== null) {
            $attrs['birth_date'] = $this->birthDate;
        }
        if ($this->provinceId !== null) {
            $attrs['province_id'] = $this->provinceId;
        }
        if ($this->cityId !== null) {
            $attrs['city_id'] = $this->cityId;
        }
        if ($this->bio !== null) {
            $attrs['bio'] = $this->bio;
        }
        if ($this->avatarPath !== null) {
            $attrs['avatar_path'] = $this->avatarPath;
        }
        if ($this->updateHeight) {
            $attrs['height'] = $this->height;
        }

        return $attrs;
    }

    public function hasMoreInfoUpdates(): bool
    {
        return $this->updateJob
            || $this->updateEducation
            || $this->updateFieldOfStudy
            || $this->updateExercise
            || $this->updateDrinking
            || $this->updateSmoking;
    }

    /** @return array<string, mixed> */
    public function toMoreInfoAttributes(): array
    {
        $attrs = [];

        if ($this->updateJob) {
            $attrs['job'] = $this->job;
        }
        if ($this->updateEducation) {
            $attrs['education'] = $this->education;
        }
        if ($this->updateFieldOfStudy) {
            $attrs['field_of_study'] = $this->fieldOfStudy;
        }
        if ($this->updateExercise) {
            $attrs['exercise'] = $this->exercise;
        }
        if ($this->updateDrinking) {
            $attrs['drinking'] = $this->drinking;
        }
        if ($this->updateSmoking) {
            $attrs['smoking'] = $this->smoking;
        }

        return $attrs;
    }
}
