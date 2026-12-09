<?php

namespace App\Http\Middleware;

use App\Contracts\Core\AccountClientInterface;
use App\Exceptions\CoreApiException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks access to every Mini App feature route until the member has finished
 * AI onboarding (PLATFORM_INTEGRATION.md §2.1 — discovery/random-match are 422'd
 * by Core itself until then, but the product requirement here is stricter: the
 * *whole* Mini App stays on the onboarding screen until `onboarding_completed`).
 *
 * Must run after `miniapp.auth` (needs `external_user_id` request attribute) and
 * must NOT be applied to the onboarding routes themselves.
 */
class EnsureMiniAppOnboardingCompleted
{
    public function __construct(
        private readonly AccountClientInterface $account,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $externalUserId = (string) $request->attributes->get('external_user_id');

        try {
            $member = $this->account->me($externalUserId);
        } catch (CoreApiException $e) {
            return $this->jsonError($e->getMessage(), $e->statusCode >= 400 ? $e->statusCode : 502);
        } catch (\Throwable $e) {
            return $this->jsonError('ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.', 502);
        }

        if (! ($member['onboarding_completed'] ?? false)) {
            return $this->jsonError(
                'برای استفاده از این بخش، ابتدا مراحل آشنایی با دستیار را تکمیل کنید.',
                409,
                ['onboarding_completed' => false],
            );
        }

        return $next($request);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function jsonError(string $message, int $status, array $data = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => [],
            'data' => $data,
        ], $status);
    }
}
