<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkflowModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkflowTransitionModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageWorkflowTransitionService
{
    public function create(string $workflowId, string $name, ?string $fromStatusId, string $toStatusId): WorkflowTransitionModel
    {
        return DB::transaction(function () use ($workflowId, $name, $fromStatusId, $toStatusId): WorkflowTransitionModel {
            $workflow = WorkflowModel::findOrFail($workflowId);

            return WorkflowTransitionModel::create([
                'id' => (string) Str::uuid(),
                'workflow_id' => $workflow->id,
                'name' => $name,
                'from_status_id' => $fromStatusId,
                'to_status_id' => $toStatusId,
            ]);
        });
    }

    public function delete(string $workflowId, string $transitionId): void
    {
        DB::transaction(function () use ($workflowId, $transitionId): void {
            $transition = WorkflowTransitionModel::where('workflow_id', $workflowId)
                ->where('id', $transitionId)
                ->firstOrFail();

            $transition->delete();
        });
    }
}
