<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\RBAC;

use Illuminate\Support\Facades\DB;

final class RevokeRoleFromUserCommand
{
    public function execute(
        string|int $userId,
        string $roleId,
        bool $hasContextType = false,
        ?string $contextType = null,
        bool $hasContextId = false,
        ?string $contextId = null,
    ): void {
        $query = DB::table('user_roles')
            ->where('user_id', $userId)
            ->where('role_id', $roleId);

        if ($hasContextType && $contextType !== null) {
            $query->where('context_type', strtoupper($contextType));
            if ($hasContextId) {
                if ($contextId === null || $contextId === '') {
                    $query->whereNull('context_id');
                } else {
                    $query->where('context_id', $contextId);
                }
            }
        }

        $query->delete();
    }
}
