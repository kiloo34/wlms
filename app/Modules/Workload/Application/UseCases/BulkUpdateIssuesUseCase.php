<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\UseCases;

use App\Modules\Workload\Application\DTOs\AssignIssueInput;
use App\Modules\Workload\Application\DTOs\TransitionIssueInput;
use Illuminate\Support\Facades\DB;

final class BulkUpdateIssuesUseCase
{
    public function __construct(
        private readonly AssignIssueUseCase $assignUseCase,
        private readonly TransitionIssueStatusUseCase $transitionUseCase,
    ) {}

    /**
     * @param  array<int, string>  $issueIds
     */
    public function execute(
        array $issueIds,
        string $actorId,
        ?string $statusId,
        bool $hasAssignee,
        mixed $assigneeId,
    ): void {
        DB::transaction(function () use ($issueIds, $actorId, $statusId, $hasAssignee, $assigneeId): void {
            foreach ($issueIds as $issueId) {
                if ($statusId !== null && $statusId !== '') {
                    $this->transitionUseCase->execute(new TransitionIssueInput(
                        issueId: (string) $issueId,
                        toStatusId: $statusId,
                        actorUserId: $actorId,
                    ));
                }

                if ($hasAssignee) {
                    $this->assignUseCase->execute(new AssignIssueInput(
                        issueId: (string) $issueId,
                        assigneeId: ($assigneeId !== null && $assigneeId !== 'unassigned') ? (string) $assigneeId : null,
                        actorUserId: $actorId,
                    ));
                }
            }
        });
    }
}
