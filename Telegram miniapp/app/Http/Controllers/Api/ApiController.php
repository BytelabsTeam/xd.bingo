<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\CoreApiException;
use App\Exceptions\FeatureDisabledException;
use App\Exceptions\PlanGateException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateMiniApp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    /**
     * The acting member's external id, set by {@see AuthenticateMiniApp}.
     */
    protected function externalUserId(Request $request): string
    {
        return (string) $request->attributes->get('external_user_id');
    }

    protected function success(mixed $data = null, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
        ], $status);
    }

    protected function error(
        string $message,
        int $status = 400,
        array $errors = [],
        mixed $debug = null,
        ?string $code = null,
        ?array $params = null,
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ];

        if ($code !== null) {
            $payload['code'] = $code;
        }

        if ($params !== null) {
            $payload['params'] = $params;
        }

        if (config('app.debug') && $debug !== null) {
            $payload['debug'] = $debug;
        }

        return response()->json($payload, $status);
    }

    /**
     * @param  callable(): mixed  $callback
     */
    protected function respond(callable $callback): JsonResponse
    {
        try {
            return $this->success($callback());
        } catch (PlanGateException $e) {
            $message = $e->errorCode === 'plan.quota_exceeded'
                ? 'سهمیه این قابلیت در پلن فعلی‌ات تمام شده. برای ادامه، پلن را ارتقا بده.'
                : 'پلن فعلی‌ات این قابلیت را ندارد. برای ادامه، پلن را ارتقا بده.';

            return $this->error(
                message: $message,
                status: $e->status,
                errors: ['feature' => [$e->feature() ?? '']],
                code: $e->errorCode,
                params: $e->params,
            );
        } catch (BusinessRuleException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (FeatureDisabledException $e) {
            return $this->error(
                message: $e->getMessage(),
                status: 503,
                code: 'feature.disabled',
                params: ['feature' => $e->feature],
            );
        } catch (CoreApiException $e) {
            // A 4xx from Core is client-actionable → pass it through. A 5xx (or
            // non-HTTP failure) is an upstream fault → surface a clean 502 Bad
            // Gateway instead of leaking core internals (e.g. SQL) to the client.
            if ($e->statusCode >= 400 && $e->statusCode < 500) {
                return $this->error($e->getMessage(), $e->statusCode);
            }

            return $this->error('سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.', 502, [], $e->getMessage());
        } catch (ConnectionException $e) {
            return $this->error('سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.', 502, [], $e->getMessage());
        }
    }
}
