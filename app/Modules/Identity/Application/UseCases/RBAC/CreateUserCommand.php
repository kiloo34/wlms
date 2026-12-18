<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\RBAC;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class CreateUserCommand
{
    public function execute(string $name, string $email, string $password, ?string $orgUnitId = null): UserModel
    {
        return DB::transaction(static function () use ($name, $email, $password, $orgUnitId): UserModel {
            return UserModel::create([
                'uuid' => Str::uuid()->toString(),
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'org_unit_id' => $orgUnitId,
            ]);
        });
    }
}
