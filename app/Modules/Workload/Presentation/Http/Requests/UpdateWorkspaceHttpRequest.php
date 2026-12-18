<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Requests;

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateWorkspaceHttpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $workspaceId = (string) ($this->route('id') ?? $this->route('workspaceId') ?? '');
        if ($workspaceId !== '') {
            if (! WorkloadAccessChecker::workspaceExists($workspaceId, false)) {
                return WorkloadAccessChecker::isSuperAdmin($user->id) || $user->hasPermission('workspaces:manage') || $user->hasPermission('workspaces:edit');
            }

            return WorkloadAccessChecker::canManageWorkspace($user->id, $workspaceId);
        }

        return $user->hasPermission('workspaces:manage') || $user->hasPermission('workspaces:edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'settings' => ['nullable', 'array'],
        ];
    }

    public function getActorId(): string
    {
        return (string) auth()->id();
    }
}
