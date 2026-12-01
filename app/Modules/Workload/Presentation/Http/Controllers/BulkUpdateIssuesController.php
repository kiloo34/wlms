<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Application\UseCases\BulkUpdateIssuesUseCase;
use App\Modules\Workload\Domain\Exceptions\InvalidTransitionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BulkUpdateIssuesController
{
    public function __construct(
        private readonly BulkUpdateIssuesUseCase $bulkUpdateUseCase,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'issue_ids' => ['required', 'array', 'min:1'],
            'issue_ids.*' => ['required', 'string'],
            'status_id' => ['nullable', 'string'],
            'assignee_id' => ['nullable'],
        ]);

        $user = $request->user();
        if (! $user) {
            abort(403, 'Unauthorized.');
        }
        $actorId = (string) $user->id;

        $checkTransition = ! empty($validated['status_id']);
        $hasAssignee = array_key_exists('assignee_id', $validated);

        foreach ($validated['issue_ids'] as $issueId) {
            $denyReason = WorkloadAccessChecker::denyIssueActionReason(
                userId: $user->id,
                issueId: (string) $issueId,
                checkTransition: $checkTransition,
                checkAssign: $hasAssignee,
                projectDenyMessage: 'Unauthorized access to target issue project.',
                assignDenyMessage: 'Unauthorized. Only Workspace Owners can assign issues for now.',
            );
            if ($denyReason !== null) {
                abort(403, $denyReason);
            }
        }

        try {
            $this->bulkUpdateUseCase->execute(
                issueIds: $validated['issue_ids'],
                actorId: $actorId,
                statusId: $checkTransition ? (string) $validated['status_id'] : null,
                hasAssignee: $hasAssignee,
                assigneeId: $hasAssignee ? $validated['assignee_id'] : null,
            );
        } catch (InvalidTransitionException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'INVALID_TRANSITION',
            ], 422);
        }

        return response()->json(['message' => 'Issues updated successfully']);
    }
}
