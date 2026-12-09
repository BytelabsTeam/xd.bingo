<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Miniapp\MiniappBootstrapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MiniappBootstrapController extends Controller
{
    public function __construct(
        private readonly MiniappBootstrapService $bootstrap,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->bootstrap->forUser($request->user()));
    }
}
