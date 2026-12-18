<?php

namespace App\Modules\Identity\Presentation\Http\Controllers\RBAC;

use App\Modules\Identity\Application\UseCases\RBAC\CreateRoleCommand;
use App\Modules\Identity\Application\UseCases\RBAC\DeleteRoleCommand;
use App\Modules\Identity\Application\UseCases\RBAC\UpdateRoleCommand;
use App\Modules\Identity\Application\UseCases\RBAC\UpdateRoleMenusCommand;
use App\Modules\Identity\Application\UseCases\RBAC\UpdateRolePermissionsCommand;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Shared\Presentation\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = RoleModel::with(['permissions', 'menus'])->limit(500)->get();

        return response()->json(['data' => $roles]);
    }

    public function store(Request $request, CreateRoleCommand $command): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50|unique:roles,name',
            'scope' => 'required|string|in:GLOBAL,WORKSPACE,PROJECT',
        ]);

        $role = $command->execute(
            (string) $validated['name'],
            (string) $validated['scope']
        );

        return response()->json(['data' => $role], 201);
    }

    public function show(string $id): JsonResponse
    {
        $role = RoleModel::with(['permissions', 'menus'])->findOrFail($id);

        return response()->json(['data' => $role]);
    }

    public function update(Request $request, string $id, UpdateRoleCommand $command): JsonResponse
    {
        $role = RoleModel::findOrFail($id);

        if (strtolower($role->name) === 'superadmin' && strtolower((string) ($request->input('name') ?? '')) !== 'superadmin') {
            return response()->json(['message' => 'Cannot rename Superadmin system role.'], 422);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:50|unique:roles,name,'.$role->id,
            'scope' => 'required|string|in:GLOBAL,WORKSPACE,PROJECT',
        ]);

        $command->execute($role, $validated);

        return response()->json(['data' => $role]);
    }

    public function destroy(string $id, DeleteRoleCommand $command): JsonResponse
    {
        $role = RoleModel::findOrFail($id);

        if (strtolower($role->name) === 'superadmin') {
            return response()->json(['message' => 'Cannot delete Superadmin system role.'], 422);
        }

        $command->execute($role);

        HandleInertiaRequests::bumpGlobalPermissionsVersion();

        return response()->json(null, 204);
    }

    public function syncPermissions(Request $request, string $id, UpdateRolePermissionsCommand $command): JsonResponse
    {
        try {
            $validated = $request->validate([
                'permission_ids' => 'required|array',
                'permission_ids.*' => 'exists:permissions,id',
            ]);

            $command->execute($id, $validated['permission_ids']);
            HandleInertiaRequests::bumpGlobalPermissionsVersion();
            HandleInertiaRequests::bumpGlobalPermissionsVersion();

            return response()->json(['message' => 'Permissions synced successfully']);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Validasi gagal', 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            Log::error("Failed to sync permissions for role {$id}: ".$e->getMessage());

            return response()->json(['message' => 'Gagal sync permissions.'], 500);
        }
    }

    public function syncMenus(Request $request, string $id, UpdateRoleMenusCommand $command): JsonResponse
    {
        try {
            $validated = $request->validate([
                'menu_ids' => 'required|array',
                'menu_ids.*' => 'exists:menus,id',
            ]);

            $command->execute($id, $validated['menu_ids']);
            HandleInertiaRequests::bumpGlobalPermissionsVersion();
            HandleInertiaRequests::bumpGlobalPermissionsVersion();

            return response()->json(['message' => 'Menus synced successfully']);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Validasi gagal', 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            Log::error("Failed to sync menus for role {$id}: ".$e->getMessage());

            return response()->json(['message' => 'Gagal sync menus.'], 500);
        }
    }
}
