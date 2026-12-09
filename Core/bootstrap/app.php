<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\AssignRequestPlatform;
use App\Http\Middleware\AuthenticateMember;
use App\Http\Middleware\AuthenticatePlatformIntegration;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureIsAdmin;
use App\Http\Middleware\EnsureMemberApiTokenScope;
use App\Http\Middleware\MemberHttpRetired;
use App\Http\Middleware\RecordHttpMetrics;
use App\Http\Middleware\SetLocaleFromAcceptLanguage;
use App\Http\Middleware\TrustArvanRealIp;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToGroup('api', SetLocaleFromAcceptLanguage::class);

        $middleware->alias([
            'admin' => EnsureIsAdmin::class,
            'account.active' => EnsureAccountActive::class,
            'auth.member' => AuthenticateMember::class,
            'auth.integration' => AuthenticatePlatformIntegration::class,
            'member.api' => EnsureMemberApiTokenScope::class,
            'member.http.retired' => MemberHttpRetired::class,
            'request.platform' => AssignRequestPlatform::class,
        ]);

        if (($_ENV['APP_ENV'] ?? env('APP_ENV')) !== 'testing') {
            $middleware->append([
                AssignRequestContext::class,
                RecordHttpMetrics::class,
            ]);
        }

        $trustedProxies = env('TRUSTED_PROXIES');
        if ($trustedProxies) {
            $middleware->prepend(TrustArvanRealIp::class);

            $middleware->trustProxies(
                at: array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))),
                headers: Request::HEADER_X_FORWARDED_FOR |
                    Request::HEADER_X_FORWARDED_HOST |
                    Request::HEADER_X_FORWARDED_PORT |
                    Request::HEADER_X_FORWARDED_PROTO,
            );
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->render(function (BusinessRuleException $e, Request $request) {
            if ($request->is('api/*')) {
                $payload = ['message' => $e->getMessage()];
                if ($e->errorCode !== null) {
                    $payload['code'] = $e->errorCode;
                }
                if ($e->params !== []) {
                    $payload['params'] = $e->params;
                }

                $status = match ($e->errorCode) {
                    ApiErrorCode::FeatureDisabled->value => 503,
                    ApiErrorCode::OnboardingFullRestartForbidden->value => 403,
                    ApiErrorCode::PlanAccessDenied->value => 403,
                    ApiErrorCode::PlanQuotaExceeded->value => 429,
                    ApiErrorCode::AdminFaceDetectionScanInProgress->value => 409,
                    default => 422,
                };

                return response()->json($payload, $status);
            }
        });
    })->create();
