<?php

namespace App\Http\Requests\Api;

use App\DTO\Geo\UpsertUserGeoData;
use Illuminate\Foundation\Http\FormRequest;

class UpsertUserGeoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'recorded_at' => ['nullable', 'date'],
        ];
    }

    public function toDto(): UpsertUserGeoData
    {
        $recordedAt = $this->validated('recorded_at');

        return new UpsertUserGeoData(
            lat: (float) $this->validated('lat'),
            lng: (float) $this->validated('lng'),
            accuracy: $this->validated('accuracy') !== null
                ? (float) $this->validated('accuracy')
                : null,
            recordedAt: $recordedAt !== null ? $this->date('recorded_at') : null,
        );
    }
}
