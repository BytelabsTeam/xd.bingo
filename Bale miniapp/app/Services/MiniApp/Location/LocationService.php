<?php

namespace App\Services\MiniApp\Location;

use App\Contracts\Core\ProfileClientInterface;
use App\Services\MiniApp\Support\MemberResponseMapper;

class LocationService
{
    public function __construct(
        private readonly ProfileClientInterface $profile,
        private readonly MemberResponseMapper $mapper,
    ) {}

    public function provinces(): array
    {
        $response = $this->profile->listProvinces();
        $extracted = $this->mapper->extractPaginatedList(is_array($response) ? $response : []);

        return $this->mapper->mapProvinces($extracted['items']);
    }

    public function cities(int $provinceId): array
    {
        $response = $this->profile->listCities($provinceId);
        $extracted = $this->mapper->extractPaginatedList(is_array($response) ? $response : []);

        return $this->mapper->mapCities($extracted['items']);
    }
}
