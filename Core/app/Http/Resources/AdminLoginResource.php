<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminLoginResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var \App\Models\User $admin */
        $admin = $this->resource['admin'];

        return [
            'token' => $this->resource['token'],
            'admin' => [
                'id' => $admin->id,
                'display_name' => $admin->display_name,
                'email' => $admin->email,
            ],
        ];
    }
}
