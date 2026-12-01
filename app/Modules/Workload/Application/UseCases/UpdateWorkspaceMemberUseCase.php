<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\UseCases;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateWorkspaceMemberUseCase
{
    public function execute(string $workspaceId, int $userId, ?string $role = null, ?int $dailyCapacityHours = null): void
    {
        DB::transaction(function () use ($workspaceId, $userId, $role, $dailyCapacityHours): void {
            if ($role !== null && ! in_array($role, ['admin', 'owner'], true)) {
                $currentMember = DB::table('workspace_members')
                    ->where('workspace_id', $workspaceId)
                    ->where('user_id', $userId)
                    ->lockForUpdate()
                    ->first();

                if ($currentMember !== null && in_array($currentMember->role, ['admin', 'owner'], true)) {
                    $otherAdminsCount = DB::table('workspace_members')
                        ->where('workspace_id', $workspaceId)
                        ->where('user_id', '!=', $userId)
                        ->whereIn('role', ['admin', 'owner'])
                        ->lockForUpdate()
                        ->count();

                    if ($otherAdminsCount === 0) {
                        throw ValidationException::withMessages([
                            'role' => 'Cannot demote the last remaining admin or owner in the workspace.',
                        ]);
                    }
                }
            }

            $updateData = [];
            if ($role !== null) {
                $updateData['role'] = $role;
            }
            if ($dailyCapacityHours !== null) {
                $updateData['daily_capacity_hours'] = $dailyCapacityHours;
            }

            if ($updateData !== []) {
                $updateData['updated_at'] = now();
                DB::table('workspace_members')
                    ->where('workspace_id', $workspaceId)
                    ->where('user_id', $userId)
                    ->update($updateData);
            }
        });
    }
}
