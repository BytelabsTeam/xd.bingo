<?php

namespace App\Services\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Admin\AdminCityResource;
use App\Models\City;
use App\Services\Location\LocationService;
use App\Support\ApiErrorCode;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class AdminCityCatalogService
{
    public const AI_CREATED_SORT_ORDER = 999;

    public function __construct(
        private readonly LocationService $locations,
    ) {}

    public function listForAdmin(
        ?int $provinceId = null,
        ?int $countryId = null,
        ?string $search = null,
        ?bool $aiCreated = null,
    ): AnonymousResourceCollection {
        $query = City::query()
            ->select('cities.*')
            ->selectRaw(
                '(select count(*) from users where users.city_id = cities.id) as user_count',
            )
            ->with(['province.country'])
            ->orderBy('cities.sort_order')
            ->orderBy('cities.name');

        if ($provinceId !== null) {
            $query->where('cities.province_id', $provinceId);
        }

        if ($countryId !== null) {
            $query->whereHas('province', fn ($q) => $q->where('country_id', $countryId));
        }

        if ($aiCreated === true) {
            $query->where('cities.sort_order', self::AI_CREATED_SORT_ORDER);
        } elseif ($aiCreated === false) {
            $query->where('cities.sort_order', '!=', self::AI_CREATED_SORT_ORDER);
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%'.mb_strtolower(trim($search), 'UTF-8').'%';
            $query->where(function ($q) use ($term): void {
                $q->whereRaw('lower(cities.name) like ?', [$term])
                    ->orWhereRaw('lower(cities.slug) like ?', [$term]);
            });
        }

        return AdminCityResource::collection($query->paginate(30));
    }

    /**
     * @param  array{province_id: int, name: string, latitude?: float|null, longitude?: float|null, sort_order?: int}  $data
     */
    public function create(array $data): City
    {
        $name = trim($data['name']);
        $provinceId = (int) $data['province_id'];

        $this->assertUniqueNameInProvince($name, $provinceId);

        $city = City::query()->create([
            'province_id' => $provinceId,
            'name' => $name,
            'slug' => $this->uniqueCitySlug($name, $provinceId),
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        $this->locations->forgetAll();

        return $this->hydrate($city);
    }

    /**
     * @param  array{name: string, latitude?: float|null, longitude?: float|null, sort_order?: int}  $data
     */
    public function update(City $city, array $data): City
    {
        $name = trim($data['name']);
        $this->assertUniqueNameInProvince($name, (int) $city->province_id, (int) $city->id);

        $payload = [
            'name' => $name,
        ];

        if ($city->name !== $name) {
            $payload['slug'] = $this->uniqueCitySlug($name, (int) $city->province_id, (int) $city->id);
        }

        if (array_key_exists('latitude', $data)) {
            $payload['latitude'] = $data['latitude'];
        }
        if (array_key_exists('longitude', $data)) {
            $payload['longitude'] = $data['longitude'];
        }
        if (array_key_exists('sort_order', $data)) {
            $payload['sort_order'] = (int) $data['sort_order'];
        }

        $city->update($payload);
        $this->locations->forgetAll();

        return $this->hydrate($city->fresh() ?? $city);
    }

    public function delete(City $city): void
    {
        $city->delete();
        $this->locations->forgetAll();
    }

    public function hydrate(City $city): City
    {
        return City::query()
            ->select('cities.*')
            ->selectRaw(
                '(select count(*) from users where users.city_id = cities.id) as user_count',
            )
            ->with(['province.country'])
            ->where('cities.id', $city->id)
            ->firstOrFail();
    }

    private function assertUniqueNameInProvince(string $name, int $provinceId, ?int $exceptId = null): void
    {
        $normalized = $this->normalizeName($name);

        $query = City::query()->where('province_id', $provinceId);
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        foreach ($query->get(['id', 'name']) as $existing) {
            if ($this->normalizeName($existing->name) === $normalized) {
                throw new BusinessRuleException(
                    'A city with this name already exists in this province.',
                    ApiErrorCode::AdminCityDuplicateName,
                );
            }
        }
    }

    private function normalizeName(string $value): string
    {
        $value = trim($value);
        $value = str_replace(['ي', 'ك', 'ۀ', 'ة'], ['ی', 'ک', 'ه', 'ه'], $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return mb_strtolower($value, 'UTF-8');
    }

    private function uniqueCitySlug(string $cityName, int $provinceId, ?int $exceptId = null): string
    {
        $base = Str::slug($cityName);
        if ($base === '') {
            $base = 'city';
        }

        $slug = $base;
        $suffix = 1;

        while (
            City::query()
                ->where('province_id', $provinceId)
                ->where('slug', $slug)
                ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
                ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
