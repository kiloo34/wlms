<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\RBAC;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use Illuminate\Support\Facades\DB;

final class DeleteRoleCommand
{
    public function execute(RoleModel $role): void
    {
        DB::transaction(static function () use ($role): void {
            $role->permissions()->detach();
            // User roles might need to be detached as well based on business rules
            DB::table('user_roles')->where('role_id', $role->id)->delete();
            $role->delete();
        });
    }
}
