<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateSettingsRequest;
use App\Services\Settings\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function get(Request $request): JsonResponse
    {
        $result = $this->settings->get($request->user());

        return response()->json($result instanceof \Illuminate\Http\Resources\Json\JsonResource ? $result : $result);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        return response()->json($this->settings->update($request->user(), $request->toDto()));
    }
}
