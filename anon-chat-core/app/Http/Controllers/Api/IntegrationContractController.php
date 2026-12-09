<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\IntegrationContractResource;
use Illuminate\Http\JsonResponse;

class IntegrationContractController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(new IntegrationContractResource(null));
    }
}
