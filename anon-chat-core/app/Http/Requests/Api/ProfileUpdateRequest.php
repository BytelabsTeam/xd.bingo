<?php

namespace App\Http\Requests\Api;

use App\DTO\Profile\ProfileUpdateData;
use App\Enums\Drinking;
use App\Enums\Education;
use App\Enums\Exercise;
use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Enums\Smoking;
use App\Rules\DisplayNameFormat;
use App\Services\Profile\ProfileMoreInfoOptionsService;
use App\Support\DisplayName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /** @var list<string> */
    private const MORE_INFO_KEYS = [
        'job',
        'education',
        'field_of_study',
        'exercise',
        'drinking',
        'smoking',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('display_name') && is_string($this->input('display_name'))) {
            $this->merge(['display_name' => trim($this->input('display_name'))]);
        }

        $this->flattenNestedMoreInfo();
    }

    /**
     * Platforms often send `{ "more_info": { "job": "…" } }` matching the response shape.
     * Promote nested keys to top-level; existing top-level keys win on conflict.
     */
    private function flattenNestedMoreInfo(): void
    {
        $nested = $this->input('more_info');
        if (! is_array($nested)) {
            return;
        }

        $merge = [];
        foreach (self::MORE_INFO_KEYS as $key) {
            if (! array_key_exists($key, $nested)) {
                continue;
            }
            if ($this->exists($key)) {
                continue;
            }
            $merge[$key] = $nested[$key];
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'display_name' => [
                'sometimes',
                'string',
                'min:'.DisplayName::MIN_LENGTH,
                'max:'.DisplayName::MAX_LENGTH,
                new DisplayNameFormat,
            ],
            'gender' => ['sometimes', Rule::enum(Gender::class)],
            'looking_for' => ['sometimes', Rule::enum(LookingFor::class)],
            'birth_date' => [
                'sometimes',
                'date',
                'before:today',
                'before_or_equal:'.now()->subYears(16)->format('Y-m-d'),
            ],
            'province_id' => ['sometimes', 'integer', 'exists:provinces,id'],
            'city_id' => ['sometimes', 'integer', 'exists:cities,id'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'avatar_path' => ['sometimes', 'nullable', 'string', 'max:500'],
            'height' => ['sometimes', 'nullable', 'integer', 'min:100', 'max:250'],
            'own_tag_ids' => ['sometimes', 'array'],
            'own_tag_ids.*' => ['integer', 'distinct', 'exists:tags,id'],
            'more_info' => ['sometimes', 'array'],
            'job' => [
                'sometimes',
                'nullable',
                'string',
                'max:'.ProfileMoreInfoOptionsService::JOB_MAX_LENGTH,
            ],
            'education' => ['sometimes', 'nullable', Rule::enum(Education::class)],
            'field_of_study' => [
                'sometimes',
                'nullable',
                'string',
                'max:'.ProfileMoreInfoOptionsService::FIELD_OF_STUDY_MAX_LENGTH,
            ],
            'exercise' => ['sometimes', 'nullable', Rule::enum(Exercise::class)],
            'drinking' => ['sometimes', 'nullable', Rule::enum(Drinking::class)],
            'smoking' => ['sometimes', 'nullable', Rule::enum(Smoking::class)],
        ];
    }

    public function toDto(): ProfileUpdateData
    {
        $validated = $this->validated();

        return new ProfileUpdateData(
            displayName: $validated['display_name'] ?? null,
            gender: isset($validated['gender']) ? Gender::from($validated['gender']) : null,
            lookingFor: isset($validated['looking_for']) ? LookingFor::from($validated['looking_for']) : null,
            birthDate: isset($validated['birth_date']) ? (string) $validated['birth_date'] : null,
            provinceId: $validated['province_id'] ?? null,
            cityId: $validated['city_id'] ?? null,
            bio: array_key_exists('bio', $validated) ? $validated['bio'] : null,
            avatarPath: array_key_exists('avatar_path', $validated) ? $validated['avatar_path'] : null,
            height: array_key_exists('height', $validated)
                ? ($validated['height'] !== null ? (int) $validated['height'] : null)
                : null,
            updateHeight: array_key_exists('height', $validated),
            ownTagIds: array_key_exists('own_tag_ids', $validated)
                ? array_values(array_map('intval', $validated['own_tag_ids'] ?? []))
                : null,
            job: array_key_exists('job', $validated)
                ? ($validated['job'] !== null ? (string) $validated['job'] : null)
                : null,
            updateJob: array_key_exists('job', $validated),
            education: array_key_exists('education', $validated) && $validated['education'] !== null
                ? Education::from($validated['education'])
                : null,
            updateEducation: array_key_exists('education', $validated),
            fieldOfStudy: array_key_exists('field_of_study', $validated)
                ? ($validated['field_of_study'] !== null ? (string) $validated['field_of_study'] : null)
                : null,
            updateFieldOfStudy: array_key_exists('field_of_study', $validated),
            exercise: array_key_exists('exercise', $validated) && $validated['exercise'] !== null
                ? Exercise::from($validated['exercise'])
                : null,
            updateExercise: array_key_exists('exercise', $validated),
            drinking: array_key_exists('drinking', $validated) && $validated['drinking'] !== null
                ? Drinking::from($validated['drinking'])
                : null,
            updateDrinking: array_key_exists('drinking', $validated),
            smoking: array_key_exists('smoking', $validated) && $validated['smoking'] !== null
                ? Smoking::from($validated['smoking'])
                : null,
            updateSmoking: array_key_exists('smoking', $validated),
        );
    }
}
