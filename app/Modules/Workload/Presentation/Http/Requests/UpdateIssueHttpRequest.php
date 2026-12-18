<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Requests;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Domain\Enums\WorkType;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\IssueModel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateIssueHttpRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var UserModel|null $user */
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $issueId = (string) $this->route('id');
        $projectId = $issueId !== ''
            ? WorkloadAccessChecker::findProjectIdForIssue($issueId)
            : null;
        $workspaceId = $projectId !== null
            ? WorkloadAccessChecker::findWorkspaceIdForProject($projectId)
            : null;

        if ($projectId !== null && ! WorkloadAccessChecker::canViewProject($user->id, $projectId, $workspaceId)) {
            return false;
        }

        return WorkloadAccessChecker::hasPermissionInContext(
            $user->id,
            ['issues:edit', 'issues:manage'],
            $workspaceId,
            $projectId
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'issue_type_id' => ['required', 'uuid'],
            'status_id' => ['required', 'uuid'],
            'priority_id' => ['required', 'uuid'],
            'assignee_id' => ['nullable'], // Users table uses integer IDs
            'sprint_id' => ['nullable', 'uuid'],
            'original_estimate_seconds' => ['nullable', 'integer', 'min:0'],
            'remaining_estimate_seconds' => ['nullable', 'integer', 'min:0'],
            'issued_date' => ['nullable', 'date'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'work_type' => ['sometimes', 'nullable', 'string', Rule::in(WorkType::values())],
            'parent_id' => ['nullable', 'uuid', new ValidParentIssue((string) (IssueModel::find((string) $this->route('id'))?->project_id), (string) $this->route('id'))],
        ];
    }
}
