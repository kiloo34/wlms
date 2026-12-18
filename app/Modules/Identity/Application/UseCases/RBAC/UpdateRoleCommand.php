<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\RBAC;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use Illuminate\Support\Facades\DB;

final class UpdateRoleCommand
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(RoleModel $role, array $attributes): void
    {
        DB::transaction(static function () use ($role, $attributes): void {
            $role->update($attributes);
        });
    }
}
