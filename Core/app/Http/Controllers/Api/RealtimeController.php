<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Realtime\RealtimeConfigBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RealtimeController extends Controller
{
    public function __construct(
        private readonly RealtimeConfigBuilder $configBuilder,
    ) {}

    public function config(Request $request): JsonResponse
    {
        return response()->json($this->configBuilder->forUser($request->user()));
    }
}
