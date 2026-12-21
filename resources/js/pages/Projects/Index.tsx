import { Head, Link, usePage, router } from '@inertiajs/react';
import { ProjectsManager } from '@/modules/Workload/Projects/components/ProjectsManager';
import { useGetWorkspaces } from '@/modules/Workload/Workspaces/hooks/useWorkspaces';
import { useGetProjects } from '@/modules/Workload/Projects/hooks/useProjects';
import { WorkspaceTasksTable } from '@/modules/Workload/Workspaces/components/WorkspaceTasksTable';
import { WorkspaceAnalyticsView } from '@/modules/Workload/Workspaces/components/WorkspaceAnalyticsView';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { index as projectsIndex } from '@/routes/projects';
import { index as workspacesIndex } from '@/routes/workspaces';
import { WorkspaceMembersDialog } from '@/modules/Workload/Workspaces/components/WorkspaceMembersDialog';
import {
    Users,
    FolderKanban,
    CheckSquare,
    BarChart2,
    Layers,
    Briefcase,
    ArrowLeft,
} from 'lucide-react';
import { useWorkspaceIssues } from '@/modules/Workload/Workspaces/hooks/useWorkspaceIssues';
import { useEffect, useState } from 'react';
import axios from '@/lib/axios';
import { toast } from 'sonner';
import { useTranslate } from '@/hooks/useTranslate';
import { usePermission } from '@/hooks/usePermission';

const LAST_WORKSPACE_STORAGE_KEY = 'wlms_last_workspace_id';

export default function ProjectsIndex() {
    const { t } = useTranslate();
    const { can } = usePermission();
    const { url, props } = usePage<any>();
    const urlParams = new URLSearchParams(url.split('?')[1] || '');
    const workspaceId = urlParams.get('workspace_id');
    const tabParam = urlParams.get('tab') as
        | 'overview'
        | 'tasks'
        | 'analytics'
        | null;

    const canViewAnalytics = can('analytics:view');

    const [activeTab, setActiveTab] = useState<
        'overview' | 'tasks' | 'analytics'
    >(
        tabParam === 'tasks'
            ? 'tasks'
            : tabParam === 'analytics' && canViewAnalytics
              ? 'analytics'
              : 'overview',
    );

    const { data: workspaces = [], isLoading } = useGetWorkspaces();
    const { data: projects = [] } = useGetProjects(workspaceId || undefined);
    // Query yang sama dengan WorkspaceTasksTable (cache dipakai bersama) —
    // untuk menampilkan total tugas di tab "Semua Tugas".
    const { data: workspaceIssues = [] } = useWorkspaceIssues(
        workspaceId || undefined,
    );

    const { auth, lookups } = props;
    const priorities = lookups?.priorities || [];
    const workspaceScope = workspaceId ? { workspaceId } : undefined;
    const hasManagePermission = can('workspaces:manage', workspaceScope);
    const canManageProjects = can('projects:manage', workspaceScope);
    const canManageIssues = can('issues:manage', workspaceScope);
    const [membersOpen, setMembersOpen] = useState(false);
    const [enableSprints, setEnableSprints] = useState<boolean>(
        lookups?.settings?.enable_sprints !== false,
    );
    const [isTogglingSprints, setIsTogglingSprints] = useState(false);

    useEffect(() => {
        if (lookups?.settings?.enable_sprints !== undefined) {
            setEnableSprints(lookups.settings.enable_sprints !== false);
        }
    }, [lookups?.settings?.enable_sprints]);

    const activeWorkspace = workspaces.find((w: any) => w.id === workspaceId);

    // Halaman Proyek selalu berada di bawah satu Ruang Kerja. Tanpa workspace_id
    // (mis. klik menu "Proyek" di sidebar), otomatis buka ruang kerja terakhir
    // yang dipakai, atau ruang kerja pertama yang bisa diakses.
    useEffect(() => {
        if (workspaceId || isLoading) return;

        const selectable = workspaces.filter(
            (w: any) => w.status !== 'ARCHIVED',
        );
        if (selectable.length === 0) return;

        let lastUsed: string | null = null;
        try {
            lastUsed = localStorage.getItem(LAST_WORKSPACE_STORAGE_KEY);
        } catch {
            lastUsed = null;
        }

        const target =
            selectable.find((w: any) => w.id === lastUsed) ?? selectable[0];

        router.visit(
            projectsIndex({
                query: { workspace_id: target.id, tab: activeTab },
            }).url,
            { replace: true, preserveState: true },
        );
    }, [workspaceId, isLoading, workspaces, activeTab]);

    useEffect(() => {
        if (!workspaceId) return;
        try {
            localStorage.setItem(LAST_WORKSPACE_STORAGE_KEY, workspaceId);
        } catch {
            // localStorage tidak tersedia (private mode); abaikan.
        }
    }, [workspaceId]);

    const handleToggleWorkspaceSprints = async () => {
        if (!workspaceId) return;
        const next = !enableSprints;
        try {
            setIsTogglingSprints(true);
            await axios.put(`/api/workspaces/${workspaceId}/settings`, {
                enable_sprints: next,
            });
            setEnableSprints(next);
            toast.success(
                next
                    ? t('Mode Sprint (Scrum) diaktifkan untuk workspace ini.')
                    : t(
                          'Mode Kanban murni diaktifkan untuk workspace ini (tanpa Sprint/Backlog).',
                      ),
            );
        } catch {
            toast.error(t('Gagal memperbarui pengaturan workspace.'));
        } finally {
            setIsTogglingSprints(false);
        }
    };

    const handleTabChange = (tab: 'overview' | 'tasks' | 'analytics') => {
        if (tab === 'analytics' && !canViewAnalytics) return;
        setActiveTab(tab);
        if (workspaceId) {
            router.visit(
                projectsIndex({ query: { workspace_id: workspaceId, tab } })
                    .url,
                {
                    preserveState: true,
                    preserveScroll: true,
                },
            );
        }
    };

    const handleWorkspaceChange = (nextWorkspaceId: string) => {
        if (!nextWorkspaceId || nextWorkspaceId === workspaceId) return;
        router.visit(
            projectsIndex({
                query: { workspace_id: nextWorkspaceId, tab: activeTab },
            }).url,
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    const selectableWorkspaces = workspaces.filter(
        (w: any) => w.status !== 'ARCHIVED',
    );

    return (
        <>
            <Head title={t('Projects')} />

            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 pb-24 sm:gap-6 sm:p-6 sm:pb-20">
                <div className="-mb-2">
                    <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className="text-muted-foreground -ml-2 min-h-10 sm:min-h-8"
                    >
                        <Link href={workspacesIndex().url} prefetch>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            {t('Back to Workspaces')}
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-col items-start justify-between gap-4 lg:flex-row lg:items-center">
                    <div className="min-w-0">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {t('Projects')}
                        </h1>
                        <div className="text-muted-foreground mt-1.5 flex flex-wrap items-center gap-2 text-sm">
                            {activeWorkspace ? (
                                <>
                                    <span className="inline-flex items-center gap-1.5">
                                        <Briefcase className="h-4 w-4 shrink-0" />
                                        {t('Workspace')}:
                                    </span>
                                    {selectableWorkspaces.length > 1 ? (
                                        <div className="w-60 max-w-full">
                                            <Combobox
                                                options={selectableWorkspaces.map(
                                                    (ws: any) => ({
                                                        value: ws.id,
                                                        label: ws.name,
                                                    }),
                                                )}
                                                value={workspaceId || ''}
                                                onChange={handleWorkspaceChange}
                                                disabled={isLoading}
                                                placeholder={t(
                                                    'Select Workspace...',
                                                )}
                                            />
                                        </div>
                                    ) : (
                                        <span className="text-foreground font-medium">
                                            {activeWorkspace.name}
                                        </span>
                                    )}
                                </>
                            ) : (
                                t(
                                    'Manage projects and workflow within your workspace.',
                                )
                            )}
                        </div>
                    </div>

                    <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                        {workspaceId &&
                            activeWorkspace &&
                            hasManagePermission && (
                                <>
                                    <Button
                                        variant={
                                            enableSprints
                                                ? 'secondary'
                                                : 'outline'
                                        }
                                        className="flex min-h-11 flex-1 shrink-0 items-center justify-center gap-1.5 px-3 sm:min-h-9 sm:flex-initial"
                                        disabled={isTogglingSprints}
                                        onClick={handleToggleWorkspaceSprints}
                                        aria-label={
                                            enableSprints
                                                ? t('Scrum Mode')
                                                : t('Kanban Mode')
                                        }
                                        title={t(
                                            'Toggle Scrum (Sprint) / Pure Kanban Mode untuk seluruh proyek di Workspace ini',
                                        )}
                                    >
                                        <Layers className="h-4 w-4" />
                                        <span className="text-xs">
                                            {enableSprints
                                                ? t('Scrum Mode')
                                                : t('Kanban Mode')}
                                        </span>
                                    </Button>
                                    <Button
                                        variant="outline"
                                        className="flex min-h-11 flex-1 shrink-0 items-center justify-center gap-2 px-3 sm:min-h-9 sm:flex-initial"
                                        onClick={() => setMembersOpen(true)}
                                        aria-label={t(
                                            'Manage Workspace Members',
                                        )}
                                        title={t('Manage Workspace Members')}
                                    >
                                        <Users className="h-4 w-4" />
                                        <span className="text-xs">
                                            {t('Members')}
                                        </span>
                                    </Button>
                                    <WorkspaceMembersDialog
                                        workspaceId={activeWorkspace.id}
                                        workspaceName={activeWorkspace.name}
                                        open={membersOpen}
                                        onOpenChange={setMembersOpen}
                                    />
                                </>
                            )}
                    </div>
                </div>

                {!workspaceId ? (
                    <Card className="mt-4">
                        <CardHeader>
                            <CardTitle>{t('No Workspace Selected')}</CardTitle>
                            <CardDescription>
                                {isLoading
                                    ? t('Loading...')
                                    : t(
                                          'Open a workspace from the Workspaces page to view its projects.',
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
                    <div className="min-w-0 space-y-5 sm:space-y-6">
                        {/* Segmented Top View Tab Switcher */}
                        <div
                            role="tablist"
                            aria-label={t('Projects')}
                            className="flex flex-wrap items-center gap-2 border-b pb-3"
                        >
                            <Button
                                role="tab"
                                aria-selected={activeTab === 'overview'}
                                variant={
                                    activeTab === 'overview'
                                        ? 'default'
                                        : 'ghost'
                                }
                                size="sm"
                                className="min-h-10 flex-1 gap-2 text-xs font-medium sm:min-h-9 sm:flex-initial"
                                onClick={() => handleTabChange('overview')}
                            >
                                <FolderKanban className="h-4 w-4 shrink-0" />
                                <span>{t('Overview Projects')}</span>
                                <span className="bg-background/20 ml-0.5 rounded-full px-1.5 py-0.5 font-mono text-[10px] tabular-nums">
                                    {projects.length}
                                </span>
                            </Button>

                            <Button
                                role="tab"
                                aria-selected={activeTab === 'tasks'}
                                variant={
                                    activeTab === 'tasks' ? 'default' : 'ghost'
                                }
                                size="sm"
                                className="min-h-10 flex-1 gap-2 text-xs font-medium sm:min-h-9 sm:flex-initial"
                                onClick={() => handleTabChange('tasks')}
                            >
                                <CheckSquare className="h-4 w-4 shrink-0" />
                                <span>{t('All Tasks')}</span>
                                <span className="bg-background/20 ml-0.5 rounded-full px-1.5 py-0.5 font-mono text-[10px] tabular-nums">
                                    {workspaceIssues.length}
                                </span>
                            </Button>

                            {canViewAnalytics && (
                                <Button
                                    role="tab"
                                    aria-selected={activeTab === 'analytics'}
                                    variant={
                                        activeTab === 'analytics'
                                            ? 'default'
                                            : 'ghost'
                                    }
                                    size="sm"
                                    className="min-h-10 flex-1 gap-2 text-xs font-medium sm:min-h-9 sm:flex-initial"
                                    onClick={() => handleTabChange('analytics')}
                                >
                                    <BarChart2 className="h-4 w-4 shrink-0" />
                                    <span>{t('Analytics')}</span>
                                </Button>
                            )}
                        </div>

                        {/* Active Tab Content */}
                        {activeTab === 'overview' && (
                            <ProjectsManager
                                workspaceId={workspaceId}
                                priorities={priorities}
                                canManage={canManageProjects}
                            />
                        )}

                        {activeTab === 'tasks' && (
                            <WorkspaceTasksTable
                                workspaceId={workspaceId}
                                projects={projects}
                                lookups={lookups}
                                currentUserId={auth?.user?.id}
                                canManageIssues={canManageIssues}
                            />
                        )}

                        {activeTab === 'analytics' && canViewAnalytics && (
                            <WorkspaceAnalyticsView workspaceId={workspaceId} />
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

ProjectsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Projects',
            href: projectsIndex(),
        },
    ],
};
