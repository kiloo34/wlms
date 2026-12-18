<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Superadmin read query for HTTP access logs (user_access_logs) and domain audit events (audit_logs).
 */
final class GetAccessAuditReportQuery
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function accessLogs(array $filters = [], int $maxPerPage = 100): array
    {
        $perPage = max(1, min($maxPerPage, (int) ($filters['per_page'] ?? 25)));
        $requestedPage = max(1, (int) ($filters['page'] ?? 1));

        $since = CarbonImmutable::now()->subDay()->toDateTimeString();
        $summaryRow = DB::table('user_access_logs')
            ->where('accessed_at', '>=', $since)
            ->selectRaw(
                'COUNT(*) as total_24h,
                COUNT(DISTINCT user_id) as unique_users_24h,
                SUM(CASE WHEN response_code = 403 THEN 1 ELSE 0 END) as forbidden_24h,
                AVG(duration_ms) as avg_duration_ms_24h'
            )
            ->first();

        $baseQuery = DB::table('user_access_logs')
            ->leftJoin('users', 'users.id', '=', 'user_access_logs.user_id');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $pattern = '%'.strtolower($search).'%';
            $baseQuery->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(user_access_logs.url) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(user_access_logs.route_name, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(user_access_logs.ip_address, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(users.name, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE ?", [$pattern]);
            });
        }

        $method = isset($filters['method']) ? strtoupper(trim((string) $filters['method'])) : '';
        if (in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $baseQuery->where('user_access_logs.method', $method);
        }

        $statusGroup = isset($filters['status_group']) ? strtolower(trim((string) $filters['status_group'])) : 'all';
        if ($statusGroup === 'forbidden') {
            $baseQuery->where('user_access_logs.response_code', 403);
        } elseif ($statusGroup === 'error') {
            $baseQuery->where('user_access_logs.response_code', '>=', 400);
        }

        if (! empty($filters['from'])) {
            $baseQuery->where('user_access_logs.accessed_at', '>=', CarbonImmutable::parse((string) $filters['from'])->startOfDay()->toDateTimeString());
        }
        if (! empty($filters['to'])) {
            $baseQuery->where('user_access_logs.accessed_at', '<=', CarbonImmutable::parse((string) $filters['to'])->endOfDay()->toDateTimeString());
        }

        $total = (clone $baseQuery)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($requestedPage, $lastPage);

        $rows = $baseQuery
            ->select([
                'user_access_logs.id',
                'user_access_logs.user_id',
                'users.name as user_name',
                'users.email as user_email',
                'user_access_logs.method',
                'user_access_logs.url',
                'user_access_logs.route_name',
                'user_access_logs.response_code',
                'user_access_logs.duration_ms',
                'user_access_logs.ip_address',
                'user_access_logs.accessed_at',
            ])
            ->orderByDesc('user_access_logs.accessed_at')
            ->orderByDesc('user_access_logs.id')
            ->forPage($page, $perPage)
            ->get();

        $items = $rows->map(static fn (\stdClass $row): array => [
            'id' => (int) $row->id,
            'user' => $row->user_id !== null ? [
                'id' => (int) $row->user_id,
                'name' => $row->user_name !== null ? (string) $row->user_name : null,
                'email' => $row->user_email !== null ? (string) $row->user_email : null,
            ] : null,
            'method' => (string) $row->method,
            'url' => (string) $row->url,
            'route_name' => $row->route_name !== null ? (string) $row->route_name : null,
            'response_code' => $row->response_code !== null ? (int) $row->response_code : null,
            'duration_ms' => $row->duration_ms !== null ? (int) $row->duration_ms : null,
            'ip_address' => $row->ip_address !== null ? (string) $row->ip_address : null,
            'accessed_at' => CarbonImmutable::parse((string) $row->accessed_at)->toIso8601String(),
        ])->values()->all();

        return [
            'summary' => [
                'total_24h' => (int) ($summaryRow->total_24h ?? 0),
                'unique_users_24h' => (int) ($summaryRow->unique_users_24h ?? 0),
                'forbidden_24h' => (int) ($summaryRow->forbidden_24h ?? 0),
                'avg_duration_ms_24h' => $summaryRow?->avg_duration_ms_24h !== null
                    ? (int) round((float) $summaryRow->avg_duration_ms_24h)
                    : 0,
            ],
            'items' => $items,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function auditLogs(array $filters = [], int $maxPerPage = 100): array
    {
        $perPage = max(1, min($maxPerPage, (int) ($filters['per_page'] ?? 25)));
        $requestedPage = max(1, (int) ($filters['page'] ?? 1));

        $baseQuery = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $pattern = '%'.strtolower($search).'%';
            $baseQuery->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(audit_logs.event) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(audit_logs.auditable_type) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(CAST(audit_logs.auditable_id AS TEXT), '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(users.name, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE ?", [$pattern]);
            });
        }

        $event = isset($filters['event']) ? trim((string) $filters['event']) : '';
        if ($event !== '') {
            $baseQuery->where('audit_logs.event', $event);
        }

        if (! empty($filters['from'])) {
            $baseQuery->where('audit_logs.created_at', '>=', CarbonImmutable::parse((string) $filters['from'])->startOfDay()->toDateTimeString());
        }
        if (! empty($filters['to'])) {
            $baseQuery->where('audit_logs.created_at', '<=', CarbonImmutable::parse((string) $filters['to'])->endOfDay()->toDateTimeString());
        }

        $total = (clone $baseQuery)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($requestedPage, $lastPage);

        $rows = $baseQuery
            ->select([
                'audit_logs.id',
                'audit_logs.actor_id',
                'users.name as actor_name',
                'users.email as actor_email',
                'audit_logs.auditable_type',
                'audit_logs.auditable_id',
                'audit_logs.event',
                'audit_logs.old_values',
                'audit_logs.new_values',
                'audit_logs.ip_address',
                'audit_logs.url',
                'audit_logs.created_at',
            ])
            ->orderByDesc('audit_logs.created_at')
            ->forPage($page, $perPage)
            ->get();

        $items = $rows->map(static fn (\stdClass $row): array => [
            'id' => (string) $row->id,
            'actor' => $row->actor_id !== null ? [
                'id' => (int) $row->actor_id,
                'name' => $row->actor_name !== null ? (string) $row->actor_name : null,
                'email' => $row->actor_email !== null ? (string) $row->actor_email : null,
            ] : null,
            'auditable_type' => (string) $row->auditable_type,
            'auditable_id' => $row->auditable_id !== null ? (string) $row->auditable_id : null,
            'event' => (string) $row->event,
            'old_values' => $row->old_values !== null ? json_decode((string) $row->old_values, true) : null,
            'new_values' => $row->new_values !== null ? json_decode((string) $row->new_values, true) : null,
            'ip_address' => $row->ip_address !== null ? (string) $row->ip_address : null,
            'url' => $row->url !== null ? (string) $row->url : null,
            'created_at' => CarbonImmutable::parse((string) $row->created_at)->toIso8601String(),
        ])->values()->all();

        return [
            'items' => $items,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }
}
