<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Workload\Infrastructure\Config\WorkloadSettings;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\IssueTypeModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\PriorityModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\StatusModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkflowModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkflowTransitionModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Pragmatic CQRS: Query khusus untuk mengambil master data (lookups)
 * yang dibutuhkan oleh halaman Project.
 */
final class GetProjectLookupsQuery
{
    /**
     * @return array<string, mixed>
     */
    public function getLookupsForProject(string $workspaceId, ?string $workflowId, ?string $projectId = null): array
    {
        $issueTypes = self::cachedIssueTypes();
        $priorities = self::cachedPriorities();

        if (! $workflowId) {
            $defaultWorkflow = WorkflowModel::where('is_default', true)->first();
            $workflowId = $defaultWorkflow?->id;
        }

        $statusIds = [];
        if ($workflowId) {
            $transitions = WorkflowTransitionModel::where('workflow_id', $workflowId)->get();
            foreach ($transitions as $t) {
                if ($t->from_status_id) {
                    $statusIds[] = $t->from_status_id;
                }
                if ($t->to_status_id) {
                    $statusIds[] = $t->to_status_id;
                }
            }
            $statusIds = array_unique($statusIds);
        }

        if (! empty($statusIds)) {
            $statuses = StatusModel::select('id', 'name', 'category', 'slug', 'color')->whereIn('id', $statusIds)->get();
        } else {
            $statuses = self::cachedStatuses();
        }

        $users = UserModel::select('users.id', 'users.name')
            ->join('workspace_members', 'users.id', '=', 'workspace_members.user_id')
            ->where('workspace_members.workspace_id', $workspaceId)
            ->where('users.status', 'ACTIVE')
            ->distinct()
            ->get();

        return [
            'issueTypes' => $issueTypes,
            'priorities' => $priorities,
            'statuses' => $statuses,
            'users' => $users,
            'settings' => [
                ...WorkloadSettings::all(),
                'enable_sprints' => WorkloadSettings::isSprintsEnabled($workspaceId),
            ],
        ];
    }

    /**
     * @return array{priorities: list<array<string, mixed>>}
     */
    public function getPrioritiesOnly(): array
    {
        return ['priorities' => self::cachedPriorities()];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function cachedIssueTypes(): array
    {
        return self::rememberArray(
            'lookups:issue_types',
            static fn (): array => array_values(IssueTypeModel::select('id', 'name', 'slug', 'icon', 'color')->get()->toArray())
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function cachedPriorities(): array
    {
        return self::rememberArray(
            'lookups:priorities',
            static fn (): array => array_values(
                PriorityModel::select('id', 'name', 'slug', 'level', 'icon', 'color')
                    ->where('is_active', true)
                    ->orderBy('level')
                    ->get()
                    ->toArray()
            )
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function cachedStatuses(): array
    {
        return self::rememberArray(
            'lookups:statuses',
            static fn (): array => array_values(StatusModel::select('id', 'name', 'category', 'slug', 'color')->get()->toArray())
        );
    }

    /**
     * Cache plain arrays only so config/cache.php serializable_classes=false never produces __PHP_Incomplete_Class.
     *
     * @param  \Closure(): list<array<string, mixed>>  $loader
     * @return list<array<string, mixed>>
     */
    private static function rememberArray(string $key, \Closure $loader): array
    {
        /** @var mixed $value */
        $value = Cache::flexible($key, [1800, 3600], $loader);

        if (! self::isValidPlainArray($value)) {
            Cache::forget($key);
            Cache::forget('illuminate:cache:flexible:created:'.$key);

            $fresh = $loader();
            Cache::flexible($key, [1800, 3600], static fn (): array => $fresh);

            return $fresh;
        }

        /** @var list<array<string, mixed>> $normalized */
        $normalized = array_values($value);

        return $normalized;
    }

    private static function isValidPlainArray(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_array($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return Collection<int, PriorityModel>
     */
    public function getAllPriorities(): Collection
    {
        return PriorityModel::select('id', 'name', 'slug', 'level')
            ->orderBy('level')
            ->get();
    }
}
