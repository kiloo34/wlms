<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Requests;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Foundation\Http\FormRequest;

final class DeleteIssueHttpRequest extends FormRequest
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
            ['issues:delete', 'issues:manage'],
            $workspaceId,
            $projectId
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
