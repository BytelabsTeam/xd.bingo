<?php

namespace App\Http\Controllers\Api\MiniApp;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\MiniApp\AiOnboarding\ImportTelegramPhotoRequest;
use App\Services\MiniApp\AiOnboarding\AiOnboardingService;
use App\Support\AiOnboardingLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telegram-only onboarding helpers (Bot API photo import).
 * Base-data + AI onboarding JSON go to Core via Mini App WS RPC (contract 5.0.0).
 */
class AiOnboardingController extends ApiController
{
    public function __construct(
        private readonly AiOnboardingService $service,
    ) {}

    public function importTelegramPhoto(ImportTelegramPhotoRequest $request): JsonResponse
    {
        $isPrimary = $request->isPrimary();
        $externalUserId = $this->externalUserId($request);
        $locale = $this->locale($request);

        if ($request->has('indices') || $request->hasFile('photos')) {
            $indices = array_map('intval', (array) $request->input('indices', []));
            $uploadedFiles = $request->file('photos', []);
            if (! is_array($uploadedFiles)) {
                $uploadedFiles = [$uploadedFiles];
            }

            $totalCount = count(array_unique($indices)) + count($uploadedFiles);
            if ($totalCount < 1) {
                return $this->error('حداقل یک عکس برای آپلود لازم است.', 422, [
                    'photos' => ['حداقل یک عکس برای آپلود لازم است.'],
                ]);
            }

            // Absolute ceiling matches Core's admin max for ai_onboarding_max_photos.
            // The real per-tenant cap is enforced by Core (`profile.max_photos_reached`).
            if ($totalCount > ImportTelegramPhotoRequest::ABSOLUTE_MAX_PHOTOS) {
                $maxLabel = ImportTelegramPhotoRequest::ABSOLUTE_MAX_PHOTOS;

                return $this->error("حداکثر {$maxLabel} عکس می‌توانید انتخاب یا آپلود کنید.", 422, [
                    'photos' => ["حداکثر {$maxLabel} عکس می‌توانید انتخاب یا آپلود کنید."],
                ]);
            }

            return $this->respond(fn () => $this->service->importTelegramPhoto(
                $externalUserId,
                $isPrimary,
                $locale,
                $indices,
                $uploadedFiles,
            ));
        }

        return $this->respond(fn () => $this->service->importTelegramPhoto(
            $externalUserId,
            $isPrimary,
            $locale,
        ));
    }

    public function checkTelegramPhoto(Request $request): JsonResponse
    {
        return $this->respond(fn () => $this->service->checkTelegramPhoto(
            $this->externalUserId($request),
            $this->locale($request),
        ));
    }

    private function locale(Request $request): string
    {
        return AiOnboardingLocale::resolveFromRequest($request);
    }
}
