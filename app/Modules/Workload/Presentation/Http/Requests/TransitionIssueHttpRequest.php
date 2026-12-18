<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Requests;

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Foundation\Http\FormRequest;

final class TransitionIssueHttpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        if (WorkloadAccessChecker::isSuperAdmin($user->id)) {
            return true;
        }

        $issueId = (string) $this->route('id');
        if ($issueId === '') {
            return false;
        }

        return WorkloadAccessChecker::denyIssueActionReason($user->id, $issueId, true, false) === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['to_status_id' => ['required', 'uuid']];
    }

    public function getActorId(): string
    {
        return (string) $this->user()->id;
    }
}
