<?php

namespace App\Http\Resources;

use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Tag */
class TagResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $translations = is_array($this->translations) ? $this->translations : [];
        $locale = $this->resolveLocale($request);
        $canonical = (string) config('nahsenas.canonical_tag_locale', 'fa');

        $localizedName = $locale === $canonical
            ? $this->name
            : (string) ($translations[$locale] ?? $this->name);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'localized_name' => $localizedName,
            'translations' => $translations,
            'type' => $this->type->value,
        ];
    }

    private function resolveLocale(Request $request): string
    {
        $header = strtolower(substr((string) $request->header('Accept-Language', 'fa'), 0, 2));
        $locales = array_map(static fn ($l): string => (string) $l, (array) config('nahsenas.locales', ['fa', 'en']));

        return in_array($header, $locales, true) ? $header : (string) config('nahsenas.canonical_tag_locale', 'fa');
    }
}
