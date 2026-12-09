<?php

namespace App\Http\Controllers\Api\MiniApp;

use App\Http\Controllers\Api\ApiController;
use App\Services\MiniApp\Profile\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telegram-only profile helpers. Profile CRUD goes directly to Core.
 */
class ProfileController extends ApiController
{
    public function __construct(
        private readonly ProfileService $service,
    ) {}

    public function randomSearchIncompleteAck(Request $request): JsonResponse
    {
        return $this->respond(fn () => $this->service->randomSearchIncompleteAck($this->externalUserId($request)));
    }
}
