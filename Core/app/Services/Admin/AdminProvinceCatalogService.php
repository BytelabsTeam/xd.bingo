<?php

namespace App\Services\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Admin\AdminProvinceResource;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\User;
use App\Services\Location\LocationService;
use App\Support\ApiErrorCode;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminProvinceCatalogService
{
    public const AI_CREATED_SORT_ORDER = 999;

    public function __construct(
        private readonly LocationService $locations,
    ) {}

    public function listForAdmin(
        ?int $countryId = null,
        ?string $search = null,
        ?bool $aiCreated = null,
    ): AnonymousResourceCollection {
        $query = Province::query()
            ->select('provinces.*')
            ->selectRaw(
                '(select count(*) from cities where cities.province_id = provinces.id) as city_count',
            )
            ->selectRaw(
                '(select count(*) from users where users.province_id = provinces.id) as user_count',
            )
            ->with(['country'])
            ->orderBy('provinces.sort_order')
            ->orderBy('provinces.name');

        if ($countryId !== null) {
            $query->where('provinces.country_id', $countryId);
        }

        if ($aiCreated === true) {
            $query->where('provinces.sort_order', self::AI_CREATED_SORT_ORDER);
        } elseif ($aiCreated === false) {
            $query->where('provinces.sort_order', '!=', self::AI_CREATED_SORT_ORDER);
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%'.mb_strtolower(trim($search), 'UTF-8').'%';
            $query->where(function ($q) use ($term): void {
                $q->whereRaw('lower(provinces.name) like ?', [$term])
                    ->orWhereRaw('lower(provinces.slug) like ?', [$term]);
            });
        }

        return AdminProvinceResource::collection($query->paginate(30));
    }

    /**
     * @param  array{country_id: int, name: string, sort_order?: int}  $data
     */
    public function create(array $data): Province
    {
        $name = trim($data['name']);
        $countryId = (int) $data['country_id'];
        $country = Country::query()->findOrFail($countryId);

        $this->assertUniqueNameInCountry($name, $countryId);

        $province = Province::query()->create([
            'country_id' => $countryId,
            'name' => $name,
            'slug' => $this->uniqueProvinceSlug($name, $country),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        $this->locations->forgetAll();

        return $this->hydrate($province);
    }

    /**
     * @param  array{name: string, sort_order?: int}  $data
     */
    public function update(Province $province, array $data): Province
    {
        $name = trim($data['name']);
        $countryId = (int) ($province->country_id ?? 0);

        $this->assertUniqueNameInCountry($name, $countryId, (int) $province->id);

        $payload = [
            'name' => $name,
        ];

        if ($province->name !== $name) {
            $country = $province->country ?? Country::query()->find($countryId);
            if ($country !== null) {
                $payload['slug'] = $this->uniqueProvinceSlug($name, $country, (int) $province->id);
            }
        }

        if (array_key_exists('sort_order', $data)) {
            $payload['sort_order'] = (int) $data['sort_order'];
        }

        $province->update($payload);
        $this->locations->forgetAll();

        return $this->hydrate($province->fresh() ?? $province);
    }

    public function delete(Province $province): void
    {
        // MySQL rejects ON DELETE SET NULL when province→cities CASCADE and users
        // hold both province_id + city_id (multi-path FK). Clear child FKs first.
        DB::transaction(function () use ($province): void {
            $cityIds = City::query()
                ->where('province_id', $province->id)
                ->pluck('id')
                ->all();

            if ($cityIds !== []) {
                User::query()->whereIn('city_id', $cityIds)->update(['city_id' => null]);
                DB::table('random_match_queue_entries')
                    ->whereIn('filter_city_id', $cityIds)
                    ->update(['filter_city_id' => null]);
            }

            User::query()->where('province_id', $province->id)->update(['province_id' => null]);
            DB::table('random_match_queue_entries')
                ->where('filter_province_id', $province->id)
                ->update(['filter_province_id' => null]);

            $province->delete();
        });

        $this->locations->forgetAll();
    }

    public function hydrate(Province $province): Province
    {
        return Province::query()
            ->select('provinces.*')
            ->selectRaw(
                '(select count(*) from cities where cities.province_id = provinces.id) as city_count',
            )
            ->selectRaw(
                '(select count(*) from users where users.province_id = provinces.id) as user_count',
            )
            ->with(['country'])
            ->where('provinces.id', $province->id)
            ->firstOrFail();
    }

    private function assertUniqueNameInCountry(string $name, int $countryId, ?int $exceptId = null): void
    {
        $normalized = $this->normalizeName($name);

        $query = Province::query()->where('country_id', $countryId);
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        foreach ($query->get(['id', 'name']) as $existing) {
            if ($this->normalizeName($existing->name) === $normalized) {
                throw new BusinessRuleException(
                    'A province with this name already exists in this country.',
                    ApiErrorCode::AdminProvinceDuplicateName,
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

    private function uniqueProvinceSlug(string $provinceName, Country $country, ?int $exceptId = null): string
    {
        $baseSlug = Str::slug($country->slug.'-'.$provinceName);
        if ($baseSlug === '') {
            $baseSlug = $country->slug.'-province';
        }

        $slug = $baseSlug;
        $suffix = 1;

        while (
            Province::query()
                ->where('slug', $slug)
                ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
                ->exists()
        ) {
            $slug = $baseSlug.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
