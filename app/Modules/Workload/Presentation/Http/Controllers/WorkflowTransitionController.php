<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Queries\ManageWorkflowTransitionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class WorkflowTransitionController extends Controller
{
    public function __construct(
        private readonly ManageWorkflowTransitionService $service,
    ) {}

    public function store(Request $request, string $workflowId): JsonResponse
    {
        if (! request()->user()->can('manage-rbac')) {
            abort(403);
        }
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'from_status_id' => ['nullable', 'uuid'],
            'to_status_id' => ['required', 'uuid'],
        ]);

        $transition = $this->service->create(
            $workflowId,
            (string) $validated['name'],
            $validated['from_status_id'] ?? null,
            (string) $validated['to_status_id'],
        );

        return response()->json($transition, 201);
    }

    public function destroy(string $workflowId, string $transitionId): JsonResponse
    {
        if (! request()->user()->can('manage-rbac')) {
            abort(403);
        }

        $this->service->delete($workflowId, $transitionId);

        return response()->json(null, 204);
    }
}
