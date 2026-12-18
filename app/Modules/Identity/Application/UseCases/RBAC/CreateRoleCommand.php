<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\RBAC;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateRoleCommand
{
    public function execute(string $name, string $scope): RoleModel
    {
        return DB::transaction(static function () use ($name, $scope): RoleModel {
            return RoleModel::create([
                'id' => Str::uuid()->toString(),
                'name' => $name,
                'scope' => $scope,
            ]);
        });
    }
}
