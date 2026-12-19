<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attaches request correlation and tenant/user metadata to Laravel Context
 * for structured logging and queued job tracing.
 */
final class AttachRequestContext
{
    private const HEADER_NAME = 'X-Request-Id';

    private const MAX_REQUEST_ID_LENGTH = 64;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $this->resolveRequestId($request);

        Context::add([
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'ip' => $request->ip(),
        ]);

        if ($request->user() !== null) {
            Context::add('user_id', $request->user()->getAuthIdentifier());
        }

        $route = $request->route();
        if ($route !== null) {
            foreach ([
                'workspace_id' => ['workspaceId', 'workspace', 'workspace_id'],
                'project_id' => ['projectId', 'project', 'project_id'],
            ] as $contextKey => $paramNames) {
                foreach ($paramNames as $paramName) {
                    $value = $route->parameter($paramName);
                    if (is_scalar($value) && (string) $value !== '') {
                        Context::addIf($contextKey, (string) $value);
                        break;
                    }
                }
            }
        }

        $response = $next($request);

        if ($request->user() !== null) {
            Context::addIf('user_id', $request->user()->getAuthIdentifier());
        }

        $response->headers->set(self::HEADER_NAME, $requestId);

        return $response;
    }

    private function resolveRequestId(Request $request): string
    {
        $incoming = $request->header(self::HEADER_NAME);

        if (is_string($incoming) && $incoming !== '') {
            $sanitized = preg_replace('/[^A-Za-z0-9._-]/', '', trim($incoming));
            if (is_string($sanitized) && $sanitized !== '') {
                return substr($sanitized, 0, self::MAX_REQUEST_ID_LENGTH);
            }
        }

        return (string) Str::uuid();
    }
}
