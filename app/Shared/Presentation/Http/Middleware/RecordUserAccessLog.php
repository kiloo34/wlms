<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lightweight request-level access logger ("CCTV") writing to user_access_logs on terminate.
 *
 * Skips routine 2xx/3xx GET /api/* polling/reads to prevent table bloat while capturing
 * authenticated page views, exports, mutating API actions, and 4xx/5xx access failures.
 */
final class RecordUserAccessLog
{
    private const ATTR_START = '_access_log_start';

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::ATTR_START, microtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->is('up', 'broadcasting/*', 'sanctum/*', '_debugbar/*')) {
            return;
        }

        $status = $response->getStatusCode();
        if ($status < 400 && $request->is('api/admin/access-logs*', 'api/admin/audit-logs*')) {
            return;
        }
        $userId = $request->user()?->getAuthIdentifier();
        $isApi = $request->is('api/*');
        $isMutating = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        $isExport = str_contains($request->path(), '/export');

        if ($isApi && ! $isMutating && $status < 400 && ! $isExport) {
            return;
        }

        if (! $isApi && $userId === null && $status !== 403) {
            return;
        }

        $startedAt = $request->attributes->get(self::ATTR_START);
        $durationMs = is_float($startedAt)
            ? max(0, (int) round((microtime(true) - $startedAt) * 1000))
            : null;

        $routeName = $request->route()?->getName();
        $rawReferer = $request->headers->get('referer');
        $refererPath = null;
        if (is_string($rawReferer) && $rawReferer !== '') {
            $refererPath = mb_substr(explode('?', $rawReferer, 2)[0], 0, 500);
        }

        $sessionId = null;
        if ($request->hasSession()) {
            $sid = (string) $request->session()->getId();
            if ($sid !== '') {
                $sessionId = mb_substr($sid, 0, 100);
            }
        }

        try {
            DB::table('user_access_logs')->insert([
                'user_id' => is_numeric($userId) ? (int) $userId : null,
                'method' => mb_substr($request->method(), 0, 10),
                'url' => mb_substr('/'.ltrim($request->path(), '/'), 0, 500),
                'route_name' => is_string($routeName) && $routeName !== '' ? mb_substr($routeName, 0, 150) : null,
                'response_code' => $status,
                'duration_ms' => $durationMs,
                'ip_address' => $request->ip() !== null ? mb_substr($request->ip(), 0, 45) : null,
                'user_agent' => $request->userAgent(),
                'referer' => $refererPath,
                'session_id' => $sessionId,
                'accessed_at' => now(),
            ]);
        } catch (\Throwable) {
            // Access logging must never break application responses.
        }
    }
}
