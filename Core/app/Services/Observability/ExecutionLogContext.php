<?php

namespace App\Services\Observability;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

class ExecutionLogContext
{
    public function __construct(
        public readonly string $scope = 'console',
        public readonly ?string $endpoint = null,
        public readonly ?string $action = null,
        public readonly ?string $job = null,
        public readonly ?string $queue = null,
    ) {}

    public static function fromHttpRequest(Request $request, string $endpoint): self
    {
        return new self(
            scope: 'http',
            endpoint: $endpoint,
            action: self::resolveRouteAction($request),
        );
    }

    public static function fromQueueJob(string $job, ?string $queue = null): self
    {
        return new self(
            scope: 'queue',
            action: $job.'@handle',
            job: $job,
            queue: $queue,
        );
    }

    /** @return array<string, string> */
    public function toLogContext(): array
    {
        return array_filter([
            'scope' => $this->scope,
            'endpoint' => $this->endpoint,
            'action' => $this->action,
            'job' => $this->job,
            'queue' => $this->queue,
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }

    public static function resolveRouteAction(Request $request): ?string
    {
        $route = $request->route();

        if (! $route instanceof Route) {
            return null;
        }

        $action = $route->getActionName();

        if ($action === 'Closure') {
            return 'closure';
        }

        if (str_contains($action, '@')) {
            [$class, $method] = explode('@', $action, 2);

            return class_basename($class).'@'.$method;
        }

        return class_basename($action);
    }
}
