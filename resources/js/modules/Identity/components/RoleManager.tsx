import { useRoles, useDeleteRole } from '../hooks/use-roles';
import { Loader2 } from 'lucide-react';
import { toast } from 'sonner';
import { RoleList } from './RoleList';
import { useTranslate } from '@/hooks/useTranslate';

// Ini adalah Smart Component
// Tugasnya murni menghandle Server State (React Query) dan interaksi API.
// Tidak ada hardcode UI rumit di sini, UI diserahkan ke Dumb Component.
export function RoleManager() {
    const { t } = useTranslate();
    const { data: roles, isLoading } = useRoles();
    const deleteRole = useDeleteRole();

    if (isLoading) {
        return (
            <div className="flex justify-center p-8">
                <Loader2 className="text-muted-foreground h-8 w-8 animate-spin" />
            </div>
        );
    }

    const handleDelete = async (id: string) => {
        try {
            await deleteRole.mutateAsync(id);
            toast.success(t('Role deleted successfully'));
        } catch {
            toast.error(t('Failed to delete role'));
        }
    };

    return (
        <div className="space-y-4">
            <RoleList roles={roles || []} onDelete={handleDelete} />
        </div>
    );
}
