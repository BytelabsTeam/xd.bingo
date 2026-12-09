<?php

namespace App\Http\Middleware;

use App\Enums\AccountStatus;
use App\Support\ApiErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $status = $user?->account_status ?? AccountStatus::Active;

        if ($user !== null && $status !== AccountStatus::Active) {
            $code = match ($status) {
                AccountStatus::Suspended => ApiErrorCode::AccountSuspended,
                AccountStatus::Banned => ApiErrorCode::AccountBanned,
                AccountStatus::Deleted => ApiErrorCode::AccountDeleted,
                default => ApiErrorCode::AccountSuspended,
            };

            $message = match ($status) {
                AccountStatus::Suspended => 'Your account has been suspended.',
                AccountStatus::Banned => 'Your account has been banned.',
                AccountStatus::Deleted => 'Your account has been deleted.',
                default => 'Your account is not active.',
            };

            return response()->json([
                'message' => $message,
                'code' => $code->value,
                'account_status' => $status->value,
            ], 403);
        }

        return $next($request);
    }
}
