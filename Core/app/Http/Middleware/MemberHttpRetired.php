<?php

namespace App\Http\Middleware;

use App\Support\ApiErrorCode;
use App\Support\MemberRequestAttributes;
use App\Support\MemberRpcPathPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contract 5.0.0 — member product HTTP is retired; use WebSocket client-member-rpc.
 * Synthetic realtime RPC requests set MemberRequestAttributes::REALTIME_RPC and pass through.
 */
class MemberHttpRetired
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get(MemberRequestAttributes::REALTIME_RPC) === true) {
            return $next($request);
        }

        if (! config('nahsenas.member_http_retired', true)) {
            return $next($request);
        }

        $path = MemberRpcPathPolicy::normalizePath($request->path());

        return response()->json([
            'message' => 'This member HTTP endpoint was retired in contract 5.0.0. Use WebSocket client-member-rpc.',
            'code' => ApiErrorCode::HttpMemberRetired->value,
            'path' => $path,
            'hint' => [
                'event' => 'client-member-rpc',
                'channel' => 'private-user.{id}',
                'fields' => ['request_id', 'method', 'path', 'params'],
            ],
        ], 410);
    }
}
