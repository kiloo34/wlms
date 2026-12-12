import { Head, router } from '@inertiajs/react';
import {
    useGetWorkspaces,
    useUpdateWorkspace,
    useArchiveWorkspace,
} from '@/modules/Workload/Workspaces/hooks/useWorkspaces';
import { WorkspaceList } from '@/modules/Workload/Workspaces/components/WorkspaceList';
import { WorkspaceAvailabilityPanel } from '@/modules/Workload/Workspaces/components/WorkspaceAvailabilityPanel';
import { CreateWorkspaceModal } from '@/modules/Workload/Workspaces/components/CreateWorkspaceModal';
import { Button } from '@/components/ui/button';
import { Plus } from 'lucide-react';
import { index as projectsIndex } from '@/routes/projects';
import { toast } from 'sonner';
import { useTranslate } from '@/hooks/useTranslate';
import { usePermission } from '@/hooks/usePermission';

export default function WorkspacesIndex() {
    const { t } = useTranslate();
    const { data: workspaces = [], isLoading, error } = useGetWorkspaces();
    const { mutateAsync: updateWorkspace } = useUpdateWorkspace();
    const { mutateAsync: archiveWorkspace } = useArchiveWorkspace();
    const { can } = usePermission();

    const hasManagePermission = can('workspaces:manage');

    const handleUpdate = async (id: string, name: string) => {
        try {
            await updateWorkspace({ id, payload: { name } });
            toast.success(t('Workspace updated successfully'));
        } catch (err: any) {
            toast.error(
                err.response?.data?.message || t('Failed to update workspace'),
            );
            throw err;
        }
    };

    const handleArchive = async (id: string) => {
        try {
            await archiveWorkspace(id);
            toast.success(t('Workspace archived successfully'));
        } catch (err: any) {
            toast.error(
                err.response?.data?.message || t('Failed to archive workspace'),
            );
            throw err;
        }
    };

    return (
        <>
            <Head title={t('Workspaces')} />

            <div className="flex h-full w-full flex-col gap-6 p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {t('Workspaces')}
                        </h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'Manage workspaces and monitor weekly team capacity',
                            )}
                        </p>
                    </div>

                    {hasManagePermission && (
                        <CreateWorkspaceModal>
                            <Button className="shrink-0 bg-blue-600 text-white hover:bg-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500">
                                <Plus
                                    className="mr-2 h-4 w-4"
                                    strokeWidth={1.5}
                                />
                                {t('New Workspace')}
                            </Button>
                        </CreateWorkspaceModal>
                    )}
                </div>

                {error ? (
                    <div className="border-destructive/50 bg-destructive/10 text-destructive rounded-lg border p-4 text-sm">
                        {t(
                            'Failed to load workspaces. Please try again later.',
                        )}
                    </div>
                ) : (
                    <>
                        {/* Rekap jam tersedia tiap anggota, di atas detail ruang kerja (revisi UX). */}
                        {!isLoading && workspaces.length > 0 && (
                            <WorkspaceAvailabilityPanel
                                workspaces={workspaces}
                            />
                        )}

                        <section className="space-y-4">
                            <div className="flex items-center justify-between border-b pb-3">
                                <div className="flex items-center gap-2">
                                    <h2 className="text-base font-medium">
                                        {t('Workspace Directory')}
                                    </h2>
                                    {!isLoading && (
                                        <span className="text-muted-foreground font-mono text-xs tabular-nums">
                                            {workspaces.length}
                                        </span>
                                    )}
                                </div>
                                <span className="text-muted-foreground hidden text-xs sm:inline">
                                    {t(
                                        'Select a workspace to open its projects',
                                    )}
                                </span>
                            </div>

                            <WorkspaceList
                                workspaces={workspaces}
                                isLoading={isLoading}
                                onSelectWorkspace={(id) =>
                                    router.visit(
                                        projectsIndex({
                                            query: { workspace_id: id },
                                        }).url,
                                    )
                                }
                                onUpdateWorkspace={handleUpdate}
                                onArchiveWorkspace={handleArchive}
                                canManage={hasManagePermission}
                            />
                        </section>
                    </>
                )}
            </div>
        </>
    );
}
