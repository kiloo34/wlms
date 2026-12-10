<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Queries;

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class GetAccessibleChatContextsQuery
{
    /**
     * @return array{
     *   workspaces: array<int, array{id: string, name: string}>,
     *   projects: array<int, array{id: string, key: string, name: string, workspace_id: string}>
     * }
     */
    public function execute(int $userId): array
    {
        if (WorkloadAccessChecker::isSuperAdmin($userId)) {
            $workspaces = DB::table('workspaces')
                ->whereNull('deleted_at')
                ->where('status', 'ACTIVE')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (object $ws): array => [
                    'id' => (string) $ws->id,
                    'name' => (string) $ws->name,
                ])
                ->all();

            $projects = DB::table('projects')
                ->join('workspaces', 'workspaces.id', '=', 'projects.workspace_id')
                ->whereNull('projects.deleted_at')
                ->where('projects.status', 'ACTIVE')
                ->whereNull('workspaces.deleted_at')
                ->where('workspaces.status', 'ACTIVE')
                ->orderBy('projects.name')
                ->get([
                    'projects.id',
                    'projects.key',
                    'projects.name',
                    'projects.workspace_id',
                ])
                ->map(fn (object $project): array => [
                    'id' => (string) $project->id,
                    'key' => (string) $project->key,
                    'name' => (string) $project->name,
                    'workspace_id' => (string) $project->workspace_id,
                ])
                ->all();

            return [
                'workspaces' => $workspaces,
                'projects' => $projects,
            ];
        }

        $user = DB::table('users')
            ->where('id', $userId)
            ->first(['id', 'org_unit_id']);

        if (! $user) {
            return ['workspaces' => [], 'projects' => []];
        }

        $memberWorkspaceIds = DB::table('workspace_members')
            ->where('user_id', $userId)
            ->pluck('workspace_id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        $roleRows = DB::table('user_roles')
            ->where('user_id', $userId)
            ->get(['context_type', 'context_id']);

        $hasAnyRole = $roleRows->isNotEmpty();
        $scopedWorkspaceIds = [];
        $scopedProjectIds = [];

        foreach ($roleRows as $roleRow) {
            $contextType = strtoupper((string) ($roleRow->context_type ?? ''));
            $contextId = (string) ($roleRow->context_id ?? '');
            if ($contextId === '') {
                continue;
            }
            if ($contextType === 'WORKSPACE') {
                $scopedWorkspaceIds[] = $contextId;
            } elseif ($contextType === 'PROJECT') {
                $scopedProjectIds[] = $contextId;
            }
        }

        $directProjectRows = DB::table('projects')
            ->whereNull('deleted_at')
            ->where(function ($q) use ($userId): void {
                $q->where('lead_id', $userId)
                    ->orWhereExists(function ($sub) use ($userId): void {
                        $sub->select(DB::raw(1))
                            ->from('issues')
                            ->whereColumn('issues.project_id', 'projects.id')
                            ->whereNull('issues.deleted_at')
                            ->where('issues.assignee_id', $userId);
                    });
            })
            ->get(['id', 'workspace_id']);

        $directProjectIds = $directProjectRows->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $directProjectWorkspaceIds = $directProjectRows->pluck('workspace_id')->map(fn ($id): string => (string) $id)->all();

        $scopedProjectWorkspaceIds = $scopedProjectIds === []
            ? []
            : DB::table('projects')
                ->whereNull('deleted_at')
                ->whereIn('id', $scopedProjectIds)
                ->pluck('workspace_id')
                ->map(fn ($id): string => (string) $id)
                ->all();

        $orgBypassWorkspaceIds = $this->resolveOrgBypassWorkspaceIds(
            $userId,
            $user->org_unit_id !== null ? (string) $user->org_unit_id : null,
            $hasAnyRole,
        );

        $fullWorkspaceIds = array_values(array_unique([
            ...$memberWorkspaceIds,
            ...$scopedWorkspaceIds,
            ...$orgBypassWorkspaceIds,
        ]));

        $visibleWorkspaceIds = array_values(array_unique([
            ...$fullWorkspaceIds,
            ...$directProjectWorkspaceIds,
            ...$scopedProjectWorkspaceIds,
        ]));

        $explicitProjectIds = array_values(array_unique([
            ...$directProjectIds,
            ...$scopedProjectIds,
        ]));

        $workspaces = $visibleWorkspaceIds === []
            ? []
            : DB::table('workspaces')
                ->whereNull('deleted_at')
                ->where('status', 'ACTIVE')
                ->whereIn('id', $visibleWorkspaceIds)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (object $ws): array => [
                    'id' => (string) $ws->id,
                    'name' => (string) $ws->name,
                ])
                ->all();

        $projects = ($fullWorkspaceIds === [] && $explicitProjectIds === [])
            ? []
            : DB::table('projects')
                ->join('workspaces', 'workspaces.id', '=', 'projects.workspace_id')
                ->whereNull('projects.deleted_at')
                ->where('projects.status', 'ACTIVE')
                ->whereNull('workspaces.deleted_at')
                ->where('workspaces.status', 'ACTIVE')
                ->where(function ($q) use ($fullWorkspaceIds, $explicitProjectIds): void {
                    if ($fullWorkspaceIds !== []) {
                        $q->orWhereIn('projects.workspace_id', $fullWorkspaceIds);
                    }
                    if ($explicitProjectIds !== []) {
                        $q->orWhereIn('projects.id', $explicitProjectIds);
                    }
                })
                ->orderBy('projects.name')
                ->get([
                    'projects.id',
                    'projects.key',
                    'projects.name',
                    'projects.workspace_id',
                ])
                ->map(fn (object $project): array => [
                    'id' => (string) $project->id,
                    'key' => (string) $project->key,
                    'name' => (string) $project->name,
                    'workspace_id' => (string) $project->workspace_id,
                ])
                ->all();

        return [
            'workspaces' => $workspaces,
            'projects' => $projects,
        ];
    }

    /**
     * @return list<string>
     */
    private function resolveOrgBypassWorkspaceIds(int $userId, ?string $userOrgUnitId, bool $hasAnyRole): array
    {
        if ($userOrgUnitId === null || $userOrgUnitId === '') {
            return [];
        }

        $hasClosures = Schema::hasTable('org_unit_closures');

        $descendantUnits = $hasClosures
            ? DB::table('org_unit_closures')
                ->where('ancestor_id', $userOrgUnitId)
                ->pluck('descendant_id')
                ->map(fn ($id): string => (string) $id)
                ->all()
            : [];

        $ownerOrDescendantUnitIds = array_values(array_unique([$userOrgUnitId, ...$descendantUnits]));

        $ancestorUnitIds = $hasClosures
            ? DB::table('org_unit_closures')
                ->where('descendant_id', $userOrgUnitId)
                ->pluck('ancestor_id')
                ->map(fn ($id): string => (string) $id)
                ->all()
            : [];

        if ($hasAnyRole) {
            $allowedOwnerGroupIds = [];
            if (WorkloadAccessChecker::hasUnscopedPermission($userId, ['workspaces:manage', 'workspaces:edit', 'workspaces:delete'])) {
                $allowedOwnerGroupIds = [...$allowedOwnerGroupIds, ...$ownerOrDescendantUnitIds];
            }
            if ($ancestorUnitIds !== [] && WorkloadAccessChecker::hasUnscopedPermission($userId, ['workspaces:manage'])) {
                $allowedOwnerGroupIds = [...$allowedOwnerGroupIds, ...$ancestorUnitIds];
            }

            $allowedOwnerGroupIds = array_values(array_unique($allowedOwnerGroupIds));
            if ($allowedOwnerGroupIds === []) {
                return [];
            }

            return array_values(
                DB::table('workspaces')
                    ->whereNull('deleted_at')
                    ->where('status', 'ACTIVE')
                    ->whereIn('owner_group_id', $allowedOwnerGroupIds)
                    ->pluck('id')
                    ->map(fn ($id): string => (string) $id)
                    ->all()
            );
        }

        $candidateUnitIds = array_values(array_unique([
            ...$ownerOrDescendantUnitIds,
            ...$ancestorUnitIds,
        ]));

        return array_values(
            DB::table('workspaces')
                ->whereNull('deleted_at')
                ->where('status', 'ACTIVE')
                ->whereIn('owner_group_id', $candidateUnitIds)
                ->get(['id', 'owner_group_id'])
                ->filter(fn (object $ws): bool => WorkloadAccessChecker::isUnmanagedRawFixture(
                    $userId,
                    (string) $ws->id,
                    (string) $ws->owner_group_id,
                    false,
                ))
                ->pluck('id')
                ->map(fn ($id): string => (string) $id)
                ->all()
        );
    }
}
