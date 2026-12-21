import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { index as issuesIndex } from '@/routes/issues';
import { index as workspacesIndex } from '@/routes/workspaces';
import { useGetWorkspaces } from '@/modules/Workload/Workspaces/hooks/useWorkspaces';
import { useGetProjects } from '@/modules/Workload/Projects/hooks/useProjects';
import { WorkspaceTasksTable } from '@/modules/Workload/Workspaces/components/WorkspaceTasksTable';
import { useTranslate } from '@/hooks/useTranslate';
import { usePermission } from '@/hooks/usePermission';

export default function IssuesIndex() {
    const { t } = useTranslate();
    const { can } = usePermission();
    const { url, props } = usePage<any>();

    const urlParams = new URLSearchParams(url.split('?')[1] || '');
    const { data: workspaces = [], isLoading } = useGetWorkspaces();

    const workspaceId =
        urlParams.get('workspace_id') ||
        props.workspace_id ||
        workspaces[0]?.id ||
        '';
    const { data: projects = [] } = useGetProjects(workspaceId || undefined);

    const handleWorkspaceChange = (value: string) => {
        router.visit(issuesIndex({ query: { workspace_id: value } }).url, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title={t('My Tasks & Global Issues')} />

            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 pb-24 sm:gap-6 sm:p-6 sm:pb-20">
                <div className="flex flex-col items-start justify-between gap-4 lg:flex-row lg:items-center">
                    <div className="min-w-0">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {t('My Tasks & Global Issues')}
                        </h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'View, filter, and update tasks across your workspaces.',
                            )}
                        </p>
                    </div>

                    <div className="flex w-full flex-col gap-1.5 sm:w-auto sm:flex-row sm:items-center sm:gap-3">
                        <span className="text-muted-foreground text-xs font-medium whitespace-nowrap sm:text-sm">
                            {t('Active Workspace')}:
                        </span>
                        <div className="w-full sm:w-64">
                            <Combobox
                                options={workspaces.map((ws: any) => ({
                                    value: ws.id,
                                    label: ws.name,
                                }))}
                                value={workspaceId}
                                onChange={handleWorkspaceChange}
                                disabled={isLoading}
                                placeholder={t('Select Workspace...')}
                            />
                        </div>
                    </div>
                </div>

                {!workspaceId ? (
                    <Card className="mt-4">
                        <CardHeader>
                            <CardTitle>{t('No Workspace Selected')}</CardTitle>
                            <CardDescription>
                                {t(
                                    'Please select or create a workspace to view and manage your tasks.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Button asChild variant="outline">
                                <Link href={workspacesIndex().url} prefetch>
                                    {t('Go to Workspaces Directory')}
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <WorkspaceTasksTable
                        workspaceId={workspaceId}
                        projects={projects}
                        lookups={props.lookups}
                        currentUserId={props.auth?.user?.id}
                        canManageIssues={can('issues:manage')}
                        initialAssigneeFilter="assigned_to_me"
                    />
                )}
            </div>
        </>
    );
}

IssuesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Issues',
            href: issuesIndex(),
        },
    ],
};
