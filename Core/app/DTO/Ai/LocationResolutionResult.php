<?php

namespace App\DTO\Ai;

readonly class LocationResolutionResult
{
    /**
     * @param  array{
     *     country_name?: string,
     *     city_name?: string,
     *     province_name?: string,
     *     province_id?: int,
     *     city_id?: int
     * }  $location
     */
    public function __construct(
        public bool $locationValid = true,
        public array $location = [],
    ) {}
}
