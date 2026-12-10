<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Queries\GetWorkspaceMemberCandidatesQuery;
use App\Modules\Workload\Application\Queries\GetWorkspaceMembersQuery;
use App\Modules\Workload\Application\UseCases\AddWorkspaceMemberUseCase;
use App\Modules\Workload\Application\UseCases\RemoveWorkspaceMemberUseCase;
use App\Modules\Workload\Application\UseCases\UpdateWorkspaceMemberUseCase;
use App\Modules\Workload\Domain\Enums\WorkspaceMemberRole;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkspaceModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

final class WorkspaceMemberController extends Controller
{
    public function __construct(
        private readonly AddWorkspaceMemberUseCase $addWorkspaceMemberUseCase,
        private readonly UpdateWorkspaceMemberUseCase $updateWorkspaceMemberUseCase,
        private readonly RemoveWorkspaceMemberUseCase $removeWorkspaceMemberUseCase,
        private readonly GetWorkspaceMembersQuery $getWorkspaceMembersQuery,
        private readonly GetWorkspaceMemberCandidatesQuery $getWorkspaceMemberCandidatesQuery,
    ) {}

    public function index(Request $request, string $workspaceId): JsonResponse
    {
        $workspace = WorkspaceModel::findOrFail($workspaceId);
        if ($request->user()->cannot('view', $workspace)) {
            abort(403, 'Unauthorized action.');
        }

        $limit = $request->has('limit') ? (int) $request->query('limit') : null;
        $offset = (int) $request->query('offset', 0);

        $members = $this->getWorkspaceMembersQuery->execute($workspaceId, $limit, $offset);

        return response()->json([
            'data' => $members,
        ], 200);
    }

    // Kandidat undangan: lookups.users hanya berisi member, jadi workspace kosong tidak punya kandidat.
    public function candidates(Request $request, string $workspaceId): JsonResponse
    {
        $workspace = WorkspaceModel::findOrFail($workspaceId);
        if ($request->user()->cannot('update', $workspace)) {
            abort(403, 'Unauthorized action.');
        }

        $users = $this->getWorkspaceMemberCandidatesQuery->execute($workspaceId);

        return response()->json(['data' => $users], 200);
    }

    public function store(Request $request, string $workspaceId): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer',
            'role' => ['sometimes', 'filled', 'string', Rule::in(WorkspaceMemberRole::values())],
        ]);

        $workspace = WorkspaceModel::findOrFail($workspaceId);
        if ($request->user()->cannot('update', $workspace)) {
            abort(403, 'Unauthorized action.');
        }

        $this->addWorkspaceMemberUseCase->execute(
            $workspaceId,
            (int) $validated['user_id'],
            $validated['role'] ?? 'member'
        );

        return response()->json([
            'message' => 'Member added successfully',
        ], 201);
    }

    public function update(Request $request, string $workspaceId, int $userId): JsonResponse
    {
        $workspace = WorkspaceModel::findOrFail($workspaceId);
        if ($request->user()->cannot('update', $workspace)) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'role' => ['sometimes', 'filled', 'string', Rule::in(WorkspaceMemberRole::values())],
            'daily_capacity_hours' => ['sometimes', 'filled', 'integer', 'min:0', 'max:24'],
        ]);

        $this->updateWorkspaceMemberUseCase->execute(
            $workspaceId,
            $userId,
            isset($validated['role']) ? (string) $validated['role'] : null,
            isset($validated['daily_capacity_hours']) ? (int) $validated['daily_capacity_hours'] : null,
        );

        return response()->json(['message' => 'Member updated successfully']);
    }

    public function destroy(Request $request, string $workspaceId, int $userId): JsonResponse
    {
        $workspace = WorkspaceModel::findOrFail($workspaceId);
        if ($request->user()->cannot('update', $workspace)) {
            abort(403, 'Unauthorized action.');
        }

        $this->removeWorkspaceMemberUseCase->execute($workspaceId, $userId);

        return response()->json([
            'message' => 'Member removed successfully',
        ], 200);
    }
}
