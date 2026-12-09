<?php

namespace App\Services\Realtime;

use App\Models\User;
use App\Support\MemberRequestAttributes;
use App\Support\MemberRpcPathPolicy;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Invoke a member API route as an internal HTTP request (same controllers/middleware),
 * authenticated as the Reverb-connected user.
 */
class RealtimeMemberHttpInvoker
{
    /**
     * @param  array<string, mixed>  $params
     * @param  string|null  $platform  Optional X-Platform equivalent (omit / blank → Web via request.platform).
     */
    public function invoke(User $user, string $method, string $path, array $params = [], ?string $platform = null): Response
    {
        $path = MemberRpcPathPolicy::normalizePath($path);
        $method = strtoupper($method);

        $uri = '/api/'.$path;
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'fa',
        ];

        $content = null;
        $query = [];

        if (in_array($method, ['GET', 'HEAD', 'DELETE'], true)) {
            $query = $this->stringifyParams($params);
        } else {
            $server['CONTENT_TYPE'] = 'application/json';
            $content = json_encode($params, JSON_THROW_ON_ERROR);
        }

        $request = Request::create($uri, $method, $query, [], [], $server, $content);
        $request->headers->set('Accept', 'application/json');
        if ($platform !== null && trim($platform) !== '') {
            $request->headers->set('X-Platform', $platform);
        }
        $request->attributes->set(MemberRequestAttributes::REALTIME_RPC, true);

        Auth::guard('sanctum')->setUser($user);
        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);

        /** @var HttpKernel $kernel */
        $kernel = app(HttpKernel::class);

        try {
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);

            return $response;
        } catch (Throwable $e) {
            Auth::forgetUser();
            Auth::guard('sanctum')->forgetUser();

            throw $e;
        } finally {
            Auth::forgetUser();
            Auth::guard('sanctum')->forgetUser();
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function stringifyParams(array $params): array
    {
        $out = [];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }
}
