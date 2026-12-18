<?php

namespace App\Modules\Identity\Presentation\Http\Controllers\RBAC;

use App\Modules\Identity\Application\UseCases\RBAC\AssignRoleToUserCommand;
use App\Modules\Identity\Application\UseCases\RBAC\RevokeRoleFromUserCommand;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Shared\Presentation\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class UserRoleController extends Controller
{
    public function assign(Request $request, AssignRoleToUserCommand $command): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'role_id' => 'required|exists:roles,id',
            'context_type' => 'nullable|string|in:workspace,project,global,WORKSPACE,PROJECT,GLOBAL',
            'context_id' => 'nullable|string',
        ]);

        $contextType = ! empty($validated['context_type']) ? strtoupper((string) $validated['context_type']) : null;

        $command->execute(
            (string) $validated['user_id'],
            (string) $validated['role_id'],
            $contextType,
            $validated['context_id'] ?? null
        );

        HandleInertiaRequests::forgetUserPermissions($validated['user_id']);
        WorkloadAccessChecker::flushRequestCache();

        return response()->json(['message' => 'Role assigned to user successfully']);
    }

    public function revoke(Request $request, RevokeRoleFromUserCommand $command): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'role_id' => 'required|exists:roles,id',
            'context_type' => 'nullable|string',
            'context_id' => 'nullable|string',
        ]);

        $command->execute(
            $validated['user_id'],
            (string) $validated['role_id'],
            array_key_exists('context_type', $validated),
            isset($validated['context_type']) ? (string) $validated['context_type'] : null,
            array_key_exists('context_id', $validated),
            isset($validated['context_id']) ? (string) $validated['context_id'] : null,
        );

        HandleInertiaRequests::forgetUserPermissions($validated['user_id']);
        WorkloadAccessChecker::flushRequestCache();

        return response()->json(['message' => 'Role revoked successfully'], 204);
    }
}
