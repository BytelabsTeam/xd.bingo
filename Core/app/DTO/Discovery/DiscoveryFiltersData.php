<?php

namespace App\DTO\Discovery;

readonly class DiscoveryFiltersData
{
    public function __construct(
        public ?int $ageMin = null,
        public ?int $ageMax = null,
        public ?int $provinceId = null,
        public ?int $cityId = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->ageMin === null
            && $this->ageMax === null
            && $this->provinceId === null
            && $this->cityId === null;
    }

    public function hasAgeFilter(): bool
    {
        return $this->ageMin !== null && $this->ageMax !== null;
    }

    public function fingerprint(): string
    {
        if ($this->isEmpty()) {
            return 'none';
        }

        return hash('sha256', json_encode([
            'age_min' => $this->ageMin,
            'age_max' => $this->ageMax,
            'province_id' => $this->provinceId,
            'city_id' => $this->cityId,
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array{age_min: int|null, age_max: int|null, province_id: int|null, city_id: int|null}|null */
    public function toArray(): ?array
    {
        if ($this->isEmpty()) {
            return null;
        }

        return [
            'age_min' => $this->ageMin,
            'age_max' => $this->ageMax,
            'province_id' => $this->provinceId,
            'city_id' => $this->cityId,
        ];
    }

    /** @param  array<string, mixed>|null  $data */
    public static function fromArray(?array $data): self
    {
        if ($data === null || $data === []) {
            return new self;
        }

        $ageMin = array_key_exists('age_min', $data) && $data['age_min'] !== null
            ? (int) $data['age_min']
            : null;
        $ageMax = array_key_exists('age_max', $data) && $data['age_max'] !== null
            ? (int) $data['age_max']
            : null;
        $provinceId = array_key_exists('province_id', $data) && $data['province_id'] !== null
            ? (int) $data['province_id']
            : null;
        $cityId = array_key_exists('city_id', $data) && $data['city_id'] !== null
            ? (int) $data['city_id']
            : null;

        if ($provinceId !== null && $provinceId <= 0) {
            $provinceId = null;
        }

        if ($cityId !== null && $cityId <= 0) {
            $cityId = null;
        }

        if ($cityId !== null && $provinceId === null) {
            $cityId = null;
        }

        return new self($ageMin, $ageMax, $provinceId, $cityId);
    }

    /** @param  array<string, mixed>  $prefs */
    public static function fromStoredPreferences(array $prefs): self
    {
        $raw = $prefs['discovery_filters'] ?? null;

        return self::fromArray(is_array($raw) ? $raw : null);
    }
}
