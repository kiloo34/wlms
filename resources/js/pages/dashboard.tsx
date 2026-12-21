import { Deferred, Head, Link, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowRight,
    Calendar,
    CheckCircle2,
    FolderKanban,
    ListTodo,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { extractInitials } from '@/hooks/use-initials';
import { usePermission } from '@/hooks/usePermission';
import { useTranslate } from '@/hooks/useTranslate';
import { cn } from '@/lib/utils';
import { index as issuesIndex } from '@/routes/issues';
import { index as projectsIndex, show as projectShow } from '@/routes/projects';
import { projects as reportsProjects } from '@/routes/reports';

interface DashboardStats {
    active_projects: number;
    total_issues: number;
    completed_issues: number;
    completion_rate: number;
    my_open_tasks: number;
    overdue_tasks: number;
}

interface DashboardTask {
    id: string;
    key: string;
    title: string;
    due_date: string | null;
    urgency: 'overdue' | 'today' | 'upcoming';
    project: {
        id: string;
        name: string;
        key: string;
        workspace_id: string;
    };
    status: {
        name: string;
        category: string;
        color?: string;
    };
    priority: {
        name: string;
        color?: string;
    };
}

interface DashboardActivity {
    id: string;
    action_type: string;
    old_value: string | null;
    new_value: string | null;
    old_label: string | null;
    new_label: string | null;
    created_at: string;
    issue_title: string;
    issue_number: number;
    project_id: string;
    project_key: string;
    project_name: string;
    actor_name: string | null;
}

const ACTIVITY_FIELD_LABELS: Record<string, string> = {
    status_id: 'Status',
    assignee_id: 'Assignee',
};

type UrgencyFilter = 'all' | 'overdue' | 'today' | 'upcoming';

function formatDynamicDate(value: string, locale: string): string {
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return value;
    }

    const localeTag = locale === 'id' ? 'id-ID' : locale || 'en-US';
    return new Intl.DateTimeFormat(localeTag, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(parsed);
}

export default function Dashboard() {
    const { t, locale } = useTranslate();
    const { can } = usePermission();
    const { props } = usePage<{
        stats?: Partial<DashboardStats>;
        my_tasks?: DashboardTask[];
        recent_activities?: DashboardActivity[];
    }>();

    const stats: DashboardStats = {
        active_projects: props.stats?.active_projects ?? 0,
        total_issues: props.stats?.total_issues ?? 0,
        completed_issues: props.stats?.completed_issues ?? 0,
        completion_rate: props.stats?.completion_rate ?? 0,
        my_open_tasks: props.stats?.my_open_tasks ?? 0,
        overdue_tasks: props.stats?.overdue_tasks ?? 0,
    };

    const myTasks: DashboardTask[] = useMemo(
        () => props.my_tasks ?? [],
        [props.my_tasks],
    );
    const recentActivities: DashboardActivity[] = props.recent_activities ?? [];

    const [urgencyFilter, setUrgencyFilter] = useState<UrgencyFilter>('all');

    const urgencyCounts = useMemo(
        () => ({
            all: myTasks.length,
            overdue: myTasks.filter((task) => task.urgency === 'overdue')
                .length,
            today: myTasks.filter((task) => task.urgency === 'today').length,
            upcoming: myTasks.filter((task) => task.urgency === 'upcoming')
                .length,
        }),
        [myTasks],
    );

    const filteredTasks = useMemo(() => {
        if (urgencyFilter === 'all') return myTasks;
        return myTasks.filter((task) => task.urgency === urgencyFilter);
    }, [myTasks, urgencyFilter]);

    const canViewProjects = can('projects:view') || can('workspaces:view');
    const canViewReports = can('reports:view');
    const canViewIssues = can('issues:view') || canViewProjects;

    const filterTabs: { key: UrgencyFilter; label: string; count: number }[] = [
        { key: 'all', label: t('All'), count: urgencyCounts.all },
        { key: 'overdue', label: t('Overdue'), count: urgencyCounts.overdue },
        { key: 'today', label: t('Today'), count: urgencyCounts.today },
        {
            key: 'upcoming',
            label: t('Upcoming'),
            count: urgencyCounts.upcoming,
        },
    ];

    const kpiBaseClass =
        'group bg-card text-card-foreground flex min-w-0 flex-col justify-between gap-2.5 rounded-xl border p-4 shadow-xs transition-colors sm:p-5';
    const kpiInteractiveClass =
        'hover:border-foreground/20 hover:bg-muted/30 focus-visible:ring-ring focus-visible:ring-2 focus-visible:outline-none';

    return (
        <>
            <Head title={t('Dashboard')} />

            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 pb-24 sm:gap-6 sm:p-6 sm:pb-20">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {t('Dashboard')}
                    </h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t(
                            'Overview of your workspace health, personal tasks, and recent activity.',
                        )}
                    </p>
                </div>

                {/* 4 Compact Clickable Executive KPI Cards */}
                <div className="grid gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
                    {canViewProjects ? (
                        <Link
                            href={projectsIndex().url}
                            prefetch
                            className={cn(kpiBaseClass, kpiInteractiveClass)}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground text-sm font-medium">
                                    {t('Active Projects')}
                                </span>
                                <FolderKanban className="text-muted-foreground h-4 w-4 shrink-0" />
                            </div>
                            <div className="text-3xl font-semibold tracking-tight tabular-nums">
                                {stats.active_projects}
                            </div>
                            <div className="text-muted-foreground flex items-center justify-between gap-2 text-xs">
                                <span>{t('In accessible workspaces')}</span>
                                <ArrowRight className="h-3.5 w-3.5 shrink-0 opacity-60 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100" />
                            </div>
                        </Link>
                    ) : (
                        <div className={kpiBaseClass}>
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground text-sm font-medium">
                                    {t('Active Projects')}
                                </span>
                                <FolderKanban className="text-muted-foreground h-4 w-4 shrink-0" />
                            </div>
                            <div className="text-3xl font-semibold tracking-tight tabular-nums">
                                {stats.active_projects}
                            </div>
                            <p className="text-muted-foreground text-xs">
                                {t('In accessible workspaces')}
                            </p>
                        </div>
                    )}

                    {canViewReports ? (
                        <Link
                            href={reportsProjects().url}
                            prefetch
                            className={cn(kpiBaseClass, kpiInteractiveClass)}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground text-sm font-medium">
                                    {t('Completion Rate')}
                                </span>
                                <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                            </div>
                            <div className="text-3xl font-semibold tracking-tight tabular-nums">
                                {stats.completion_rate}%
                            </div>
                            <div
                                className="bg-muted h-1.5 w-full overflow-hidden rounded-full"
                                role="progressbar"
                                aria-label={t('Completion Rate')}
                                aria-valuenow={stats.completion_rate}
                                aria-valuemin={0}
                                aria-valuemax={100}
                            >
                                <div
                                    className="h-full rounded-full bg-emerald-600 transition-all dark:bg-emerald-400"
                                    style={{
                                        width: `${Math.min(100, Math.max(0, stats.completion_rate))}%`,
                                    }}
                                />
                            </div>
                            <div className="text-muted-foreground flex items-center justify-between gap-2 text-xs">
                                <span className="tabular-nums">
                                    {stats.completed_issues}/
                                    {stats.total_issues} {t('completed')}
                                </span>
                                <ArrowRight className="h-3.5 w-3.5 shrink-0 opacity-60 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100" />
                            </div>
                        </Link>
                    ) : (
                        <div className={kpiBaseClass}>
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground text-sm font-medium">
                                    {t('Completion Rate')}
                                </span>
                                <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                            </div>
                            <div className="text-3xl font-semibold tracking-tight tabular-nums">
                                {stats.completion_rate}%
                            </div>
                            <div
                                className="bg-muted h-1.5 w-full overflow-hidden rounded-full"
                                role="progressbar"
                                aria-label={t('Completion Rate')}
                                aria-valuenow={stats.completion_rate}
                                aria-valuemin={0}
                                aria-valuemax={100}
                            >
                                <div
                                    className="h-full rounded-full bg-emerald-600 transition-all dark:bg-emerald-400"
                                    style={{
                                        width: `${Math.min(100, Math.max(0, stats.completion_rate))}%`,
                                    }}
                                />
                            </div>
                            <p className="text-muted-foreground text-xs tabular-nums">
                                {stats.completed_issues}/{stats.total_issues}{' '}
                                {t('completed')}
                            </p>
                        </div>
                    )}

                    {canViewIssues ? (
                        <Link
                            href={issuesIndex().url}
                            prefetch
                            className={cn(kpiBaseClass, kpiInteractiveClass)}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground text-sm font-medium">
                                    {t('My Open Tasks')}
                                </span>
                                <ListTodo className="text-primary h-4 w-4 shrink-0" />
                            </div>
                            <div className="text-3xl font-semibold tracking-tight tabular-nums">
                                {stats.my_open_tasks}
                            </div>
                            <div className="text-muted-foreground flex items-center justify-between gap-2 text-xs">
                                <span>{t('Assigned to you')}</span>
                                <ArrowRight className="h-3.5 w-3.5 shrink-0 opacity-60 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100" />
                            </div>
                        </Link>
                    ) : (
                        <div className={kpiBaseClass}>
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground text-sm font-medium">
                                    {t('My Open Tasks')}
                                </span>
                                <ListTodo className="text-primary h-4 w-4 shrink-0" />
                            </div>
                            <div className="text-3xl font-semibold tracking-tight tabular-nums">
                                {stats.my_open_tasks}
                            </div>
                            <p className="text-muted-foreground text-xs">
                                {t('Assigned to you')}
                            </p>
                        </div>
                    )}

                    <button
                        type="button"
                        onClick={() => setUrgencyFilter('overdue')}
                        className={cn(
                            kpiBaseClass,
                            kpiInteractiveClass,
                            'cursor-pointer text-left',
                            stats.overdue_tasks > 0 &&
                                'border-destructive/40 bg-destructive/5 hover:bg-destructive/10',
                        )}
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-muted-foreground text-sm font-medium">
                                {t('Overdue Tasks')}
                            </span>
                            <AlertTriangle
                                className={cn(
                                    'h-4 w-4 shrink-0',
                                    stats.overdue_tasks > 0
                                        ? 'text-destructive'
                                        : 'text-muted-foreground',
                                )}
                            />
                        </div>
                        <div
                            className={cn(
                                'text-3xl font-semibold tracking-tight tabular-nums',
                                stats.overdue_tasks > 0 && 'text-destructive',
                            )}
                        >
                            {stats.overdue_tasks}
                        </div>
                        <div className="text-muted-foreground flex items-center justify-between gap-2 text-xs">
                            <span>
                                {stats.overdue_tasks > 0
                                    ? t('Require immediate attention')
                                    : t('All tasks on schedule')}
                            </span>
                            <ArrowRight className="h-3.5 w-3.5 shrink-0 opacity-60 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100" />
                        </div>
                    </button>
                </div>

                {/* Main 2-Column Grid (items-start + min-w-0 mencegah stretch void & overflow 390px) */}
                <div className="grid items-start gap-5 sm:gap-6 lg:grid-cols-3">
                    {/* Left 2 Columns: My Assigned Tasks */}
                    <Card className="min-w-0 gap-0 overflow-hidden lg:col-span-2">
                        <div className="flex flex-col justify-between gap-3 border-b p-4 sm:p-5 xl:flex-row xl:items-center">
                            <div className="min-w-0">
                                <h2 className="text-base leading-none font-semibold">
                                    {t('My Assigned Tasks')}
                                </h2>
                                <p className="text-muted-foreground mt-1.5 text-sm">
                                    {t('Your open tasks ordered by due date')}
                                </p>
                            </div>
                            <div
                                role="tablist"
                                aria-label={t('My Assigned Tasks')}
                                className="bg-muted/60 flex flex-wrap items-center gap-1 rounded-lg border p-1"
                            >
                                {filterTabs.map((tab) => {
                                    const active = urgencyFilter === tab.key;
                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            role="tab"
                                            aria-selected={active}
                                            onClick={() =>
                                                setUrgencyFilter(tab.key)
                                            }
                                            className={cn(
                                                'focus-visible:ring-ring inline-flex min-h-10 flex-1 items-center justify-center gap-1.5 rounded-md px-2.5 text-xs font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:outline-none sm:min-h-8 sm:flex-initial',
                                                active
                                                    ? 'bg-background text-foreground shadow-xs'
                                                    : 'text-muted-foreground hover:text-foreground',
                                            )}
                                        >
                                            <span>{tab.label}</span>
                                            {tab.count > 0 && (
                                                <span className="text-muted-foreground font-mono text-[11px] tabular-nums">
                                                    ({tab.count})
                                                </span>
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        {filteredTasks.length === 0 ? (
                            <div className="flex flex-col items-center justify-center px-4 py-10 text-center">
                                <div className="mb-2.5 flex h-10 w-10 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                    <CheckCircle2 className="h-5 w-5" />
                                </div>
                                <p className="text-sm font-medium">
                                    {myTasks.length === 0
                                        ? t('You have no open tasks')
                                        : t(
                                              'No open tasks matching this filter.',
                                          )}
                                </p>
                                <p className="text-muted-foreground mt-1 max-w-sm text-xs">
                                    {myTasks.length === 0
                                        ? t(
                                              'Everything assigned to you is complete.',
                                          )
                                        : t(
                                              'Switch back to All to see your other open tasks.',
                                          )}
                                </p>
                                {canViewIssues && (
                                    <Link
                                        href={issuesIndex().url}
                                        prefetch
                                        className="border-border bg-muted/40 hover:bg-muted mt-4 inline-flex min-h-10 items-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition-colors sm:min-h-8"
                                    >
                                        <span>{t('Browse All Issues')}</span>
                                        <ArrowRight className="h-3.5 w-3.5" />
                                    </Link>
                                )}
                            </div>
                        ) : (
                            <div className="divide-y">
                                {filteredTasks.map((task) => (
                                    <Link
                                        key={task.id}
                                        href={projectShow(task.project.id).url}
                                        prefetch
                                        className="hover:bg-muted/40 focus-visible:bg-muted/50 focus-visible:ring-ring flex flex-col justify-between gap-2.5 p-4 transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset sm:flex-row sm:items-center sm:px-5"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex min-w-0 items-center gap-2">
                                                <Badge
                                                    variant="outline"
                                                    className="shrink-0 font-mono text-[11px]"
                                                >
                                                    {task.key}
                                                </Badge>
                                                <span className="truncate text-sm font-medium">
                                                    {task.title}
                                                </span>
                                            </div>
                                            <div className="text-muted-foreground truncate text-xs">
                                                {task.project.name}
                                            </div>
                                        </div>

                                        <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                                            <Badge
                                                variant="secondary"
                                                className="text-xs font-normal"
                                            >
                                                {task.priority.name}
                                            </Badge>
                                            <Badge
                                                variant="outline"
                                                className="text-xs font-normal"
                                            >
                                                {task.status.name}
                                            </Badge>
                                            {task.due_date && (
                                                <Badge
                                                    variant={
                                                        task.urgency ===
                                                        'overdue'
                                                            ? 'destructive'
                                                            : 'outline'
                                                    }
                                                    className="flex items-center gap-1 text-xs font-normal tabular-nums"
                                                >
                                                    <Calendar className="h-3 w-3" />
                                                    {formatDynamicDate(
                                                        task.due_date,
                                                        locale,
                                                    )}
                                                </Badge>
                                            )}
                                            <ArrowRight className="text-muted-foreground hidden h-4 w-4 sm:inline" />
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </Card>

                    {/* Right 1 Column: Recent Activity */}
                    <Card className="min-w-0 gap-0 overflow-hidden lg:col-span-1">
                        <div className="border-b p-4 sm:p-5">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="text-base leading-none font-semibold">
                                    {t('Recent Activity')}
                                </h2>
                                <Activity className="text-muted-foreground h-4 w-4 shrink-0" />
                            </div>
                            <p className="text-muted-foreground mt-1.5 text-sm">
                                {t('Latest updates across your projects')}
                            </p>
                        </div>

                        <Deferred
                            data="recent_activities"
                            fallback={
                                <div className="divide-y">
                                    {Array.from({ length: 4 }).map(
                                        (_, index) => (
                                            <div
                                                key={index}
                                                className="space-y-2 p-4"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <Skeleton className="h-3.5 w-24" />
                                                    <Skeleton className="h-3 w-16" />
                                                </div>
                                                <Skeleton className="h-3 w-40" />
                                                <Skeleton className="h-3.5 w-3/4" />
                                            </div>
                                        ),
                                    )}
                                </div>
                            }
                        >
                            {recentActivities.length === 0 ? (
                                <div className="text-muted-foreground flex flex-col items-center justify-center px-4 py-10 text-center text-sm">
                                    <Activity className="text-muted-foreground/50 mb-2 h-8 w-8" />
                                    <p>
                                        {t('No recent activity recorded yet.')}
                                    </p>
                                </div>
                            ) : (
                                <div className="divide-y">
                                    {recentActivities.map((act) => {
                                        const actorDisplay =
                                            act.actor_name || t('System');
                                        const fieldLabel =
                                            ACTIVITY_FIELD_LABELS[
                                                act.action_type
                                            ]
                                                ? t(
                                                      ACTIVITY_FIELD_LABELS[
                                                          act.action_type
                                                      ],
                                                  )
                                                : act.action_type.replace(
                                                      /_/g,
                                                      ' ',
                                                  );

                                        return (
                                            <Link
                                                key={act.id}
                                                href={
                                                    projectShow(act.project_id)
                                                        .url
                                                }
                                                prefetch
                                                className="hover:bg-muted/40 focus-visible:bg-muted/50 focus-visible:ring-ring block space-y-1.5 p-4 transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset"
                                            >
                                                <div className="flex items-center justify-between gap-2 text-xs">
                                                    <span className="text-foreground flex min-w-0 items-center gap-1.5 font-semibold">
                                                        <span className="bg-muted text-muted-foreground flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold">
                                                            {extractInitials(
                                                                actorDisplay,
                                                            )}
                                                        </span>
                                                        <span className="truncate">
                                                            {actorDisplay}
                                                        </span>
                                                    </span>
                                                    <time
                                                        dateTime={
                                                            act.created_at
                                                        }
                                                        className="text-muted-foreground shrink-0 tabular-nums"
                                                    >
                                                        {formatDynamicDate(
                                                            act.created_at,
                                                            locale,
                                                        )}
                                                    </time>
                                                </div>
                                                <div className="text-muted-foreground flex flex-wrap items-center gap-1 text-xs">
                                                    <span>{fieldLabel}:</span>
                                                    {act.old_label && (
                                                        <>
                                                            <span className="bg-muted text-foreground rounded px-1.5 py-0.5 text-[11px] font-medium">
                                                                {act.old_label}
                                                            </span>
                                                            <span>→</span>
                                                        </>
                                                    )}
                                                    {act.new_label && (
                                                        <span className="bg-muted text-foreground rounded px-1.5 py-0.5 text-[11px] font-medium">
                                                            {act.new_label}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="text-foreground truncate text-xs font-medium">
                                                    <span className="text-primary mr-1.5 font-mono">
                                                        {act.project_key}-
                                                        {act.issue_number}
                                                    </span>
                                                    {act.issue_title}
                                                </div>
                                            </Link>
                                        );
                                    })}
                                </div>
                            )}
                        </Deferred>
                    </Card>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
    ],
};
