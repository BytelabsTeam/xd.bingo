<?php

namespace App\Http\Requests\Api\MiniApp\Location;

use Illuminate\Foundation\Http\FormRequest;

class ListCitiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'province_id' => ['required', 'integer'],
        ];
    }

    public function provinceId(): int
    {
        return (int) $this->query('province_id');
    }
}
