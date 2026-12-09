<?php

namespace App\DTO\Geo;

readonly class UpsertUserGeoData
{
    public function __construct(
        public float $lat,
        public float $lng,
        public ?float $accuracy = null,
        public ?\DateTimeInterface $recordedAt = null,
    ) {}
}
