import { usePage } from '@inertiajs/react';

export interface PermissionContext {
    workspaceId?: string | null;
    projectId?: string | null;
}

function matchesPermissionList(list: string[], permission: string): boolean {
    if (list.includes(permission)) {
        return true;
    }

    // Sub-aksi otomatis tercakup oleh :manage (contoh: analytics:manage mencakup analytics:view)
    const [module] = permission.split(':');
    return list.includes(`${module}:manage`);
}

export function evaluatePermission(
    permissions: string[],
    roles: string[],
    scopedPermissions: Record<string, string[]>,
    permission: string,
    context?: PermissionContext,
): boolean {
    if (
        permissions.includes('*') ||
        roles.some((r) => r.toLowerCase() === 'superadmin')
    ) {
        return true;
    }

    if (matchesPermissionList(permissions, permission)) {
        return true;
    }

    if (context?.workspaceId) {
        const wsPerms =
            scopedPermissions[`WORKSPACE:${context.workspaceId}`] ?? [];
        if (matchesPermissionList(wsPerms, permission)) {
            return true;
        }
    }

    if (context?.projectId) {
        const projPerms =
            scopedPermissions[`PROJECT:${context.projectId}`] ?? [];
        if (matchesPermissionList(projPerms, permission)) {
            return true;
        }
    }

    return false;
}

export function usePermission() {
    const { auth } = usePage().props as any;
    const permissions: string[] = auth?.user?.permissions ?? [];
    const scopedPermissions: Record<string, string[]> =
        auth?.user?.scoped_permissions ?? {};
    const roles: string[] = auth?.user?.roles ?? [];

    const can = (permission: string, context?: PermissionContext): boolean =>
        evaluatePermission(
            permissions,
            roles,
            scopedPermissions,
            permission,
            context,
        );

    const hasRole = (roleName: string): boolean =>
        roles.some((r) => r.toLowerCase() === roleName.toLowerCase()) ||
        permissions.includes('*');

    return { can, hasRole, permissions, scopedPermissions, roles };
}
