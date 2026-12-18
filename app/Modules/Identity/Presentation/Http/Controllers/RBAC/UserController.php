<?php

namespace App\Modules\Identity\Presentation\Http\Controllers\RBAC;

use App\Modules\Identity\Application\UseCases\RBAC\BulkCreateUsersCommand;
use App\Modules\Identity\Application\UseCases\RBAC\CreateUserCommand;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        $users = UserModel::select([
            'id',
            'uuid',
            'name',
            'email',
            'org_unit_id',
            'created_at',
            'updated_at',
        ])
            ->with([
                'orgUnit:id,name',
                'userRoles.role:id,name',
            ])
            ->get()
            ->map(fn (UserModel $user) => [
                'id' => $user->id,
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'org_unit_id' => $user->org_unit_id,
                'org_unit_name' => $user->orgUnit?->name,
                'roles' => $user->userRoles
                    ->map(fn (UserRoleModel $ur) => $ur->role?->name)
                    ->filter()
                    ->values(),
                'user_roles' => $user->userRoles
                    ->toBase()
                    ->filter(fn (UserRoleModel $ur) => $ur->role !== null)
                    ->map(fn (UserRoleModel $ur) => [
                        'role_id' => (string) $ur->role_id,
                        'role_name' => (string) $ur->role?->name,
                        'context_type' => $ur->context_type,
                        'context_id' => $ur->context_id,
                    ])
                    ->values()
                    ->all(),
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
            ]);

        return response()->json(['data' => $users]);
    }

    public function store(Request $request, CreateUserCommand $command): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'org_unit_id' => 'nullable|exists:org_units,id',
        ]);

        $user = $command->execute(
            (string) $validated['name'],
            (string) $validated['email'],
            (string) $validated['password'],
            isset($validated['org_unit_id']) ? (string) $validated['org_unit_id'] : null
        );

        return response()->json(['data' => $user], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = UserModel::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,'.$user->id,
            'org_unit_id' => 'nullable|exists:org_units,id',
        ]);

        $user->update($validated);

        return response()->json(['data' => $user]);
    }

    public function bulkStore(Request $request, BulkCreateUsersCommand $command): JsonResponse
    {
        $validated = $request->validate([
            'users' => 'required|array|min:1|max:200',
            'users.*.name' => 'required|string|max:255',
            'users.*.email' => 'required|string|email|max:255',
            'users.*.password' => 'nullable|string|min:8',
            'users.*.org_unit_id' => 'nullable|exists:org_units,id',
            'users.*.role_id' => 'nullable|exists:roles,id',
            'default_password' => 'nullable|string|min:8',
            'default_org_unit_id' => 'nullable|exists:org_units,id',
            'default_role_id' => 'nullable|exists:roles,id',
            'skip_duplicates' => 'nullable|boolean',
        ]);

        /** @var array<int, array<string, mixed>> $userItems */
        $userItems = is_array($validated['users']) ? $validated['users'] : [];

        $result = $command->execute(
            $userItems,
            (string) ($validated['default_password'] ?? 'Password123!'),
            isset($validated['default_org_unit_id']) ? (string) $validated['default_org_unit_id'] : null,
            isset($validated['default_role_id']) ? (string) $validated['default_role_id'] : null,
            (bool) ($validated['skip_duplicates'] ?? true)
        );

        if (isset($result['duplicate_error'])) {
            return response()->json($result['duplicate_error'], 422);
        }

        return response()->json([
            'data' => $result['data'],
        ], 201);
    }
}
