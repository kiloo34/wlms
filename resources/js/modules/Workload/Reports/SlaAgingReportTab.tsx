import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import {
    AlertOctagon,
    AlertTriangle,
    Clock,
    Hourglass,
    ListTodo,
} from 'lucide-react';
import axios from '@/lib/axios';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useTranslate } from '@/hooks/useTranslate';
import { formatDisplayDate } from '@/modules/Workload/shared/schedule';

interface SlaAgingSummary {
    total_open: number;
    breached_count: number;
    at_risk_count: number;
    stale_count: number;
    avg_days_in_status: number;
    max_days_in_status: number;
}

interface AgingBucket {
    bucket: string;
    count: number;
}

interface StatusAgingRow {
    status_id: string;
    status_name: string;
    status_category: string;
    status_color: string;
    count: number;
    avg_days: number;
    max_days: number;
    breached_count: number;
}

interface SlaAgingItem {
    id: string;
    key: string;
    title: string;
    project_id: string;
    project_key: string;
    project_name: string;
    status: {
        id: string;
        name: string;
        category: string;
        color: string;
    };
    priority: {
        name: string;
        level: number;
        color: string;
    } | null;
    assignee: {
        id: number;
        name: string | null;
    } | null;
    due_date: string | null;
    entered_status_at: string | null;
    days_in_status: number;
    days_overdue: number;
    days_until_due: number | null;
    is_breached: boolean;
    is_at_risk: boolean;
    is_stale: boolean;
}

interface SlaAgingReportData {
    generated_at: string;
    today: string;
    stale_threshold_days: number;
    summary: SlaAgingSummary;
    aging_buckets: AgingBucket[];
    by_status: StatusAgingRow[];
    total_items: number;
    items: SlaAgingItem[];
}

type IssueFilter = 'all' | 'breached' | 'at_risk' | 'stale';

const STALE_OPTIONS = [3, 7, 14] as const;

export function SlaAgingReportTab({
    workspaceId,
    includeArchived,
    staleDays: controlledStaleDays,
    onStaleDaysChange,
}: {
    workspaceId: string;
    includeArchived: boolean;
    staleDays?: number;
    onStaleDaysChange?: (days: number) => void;
}) {
    const { t, locale } = useTranslate();
    const [internalStaleDays, setInternalStaleDays] = useState<number>(7);
    const staleDays = controlledStaleDays ?? internalStaleDays;
    const setStaleDays = onStaleDaysChange ?? setInternalStaleDays;
    const [filter, setFilter] = useState<IssueFilter>('all');

    const { data, isLoading, isError } = useQuery<SlaAgingReportData>({
        queryKey: [
            'reports',
            'sla-aging',
            workspaceId,
            includeArchived,
            staleDays,
        ],
        queryFn: async () => {
            const { data } = await axios.get('/api/reports/sla-aging', {
                params: {
                    workspace_id:
                        workspaceId === 'all' ? undefined : workspaceId,
                    include_archived: includeArchived ? 1 : 0,
                    stale_days: staleDays,
                },
            });
            return data.data;
        },
    });

    const filteredItems = useMemo(() => {
        const items = data?.items ?? [];
        if (filter === 'breached') {
            return items.filter((item) => item.is_breached);
        }
        if (filter === 'at_risk') {
            return items.filter((item) => item.is_at_risk);
        }
        if (filter === 'stale') {
            return items.filter((item) => item.is_stale);
        }
        return items;
    }, [data, filter]);

    if (isError) {
        return (
            <Card>
                <CardContent className="text-destructive p-6 text-sm">
                    {t('Failed to load the SLA & aging report.')}
                </CardContent>
            </Card>
        );
    }

    if (isLoading || !data) {
        return (
            <div className="space-y-4">
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {Array.from({ length: 4 }).map((_, idx) => (
                        <Skeleton key={idx} className="h-24" />
                    ))}
                </div>
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <Skeleton className="h-56" />
                    <Skeleton className="h-56" />
                </div>
                <Skeleton className="h-72" />
            </div>
        );
    }

    const { summary } = data;
    const maxBucketCount = Math.max(
        1,
        ...data.aging_buckets.map((bucket) => bucket.count),
    );

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="text-muted-foreground text-xs">
                    {t('Stale threshold')}:
                </div>
                <div className="flex items-center gap-1.5">
                    {STALE_OPTIONS.map((days) => (
                        <Button
                            key={days}
                            size="sm"
                            variant={staleDays === days ? 'default' : 'outline'}
                            className="h-7 px-2.5 text-xs"
                            onClick={() => setStaleDays(days)}
                        >
                            {t('≥ :days days', { days })}
                        </Button>
                    ))}
                </div>
            </div>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <SlaStatTile
                    label={t('Open tasks')}
                    value={summary.total_open}
                    hint={t('Avg :days d in status', {
                        days: summary.avg_days_in_status,
                    })}
                    icon={ListTodo}
                />
                <SlaStatTile
                    label={t('SLA breached')}
                    value={summary.breached_count}
                    hint={t('Past due date')}
                    icon={AlertOctagon}
                    tone={summary.breached_count > 0 ? 'danger' : 'default'}
                />
                <SlaStatTile
                    label={t('At risk (≤ 3 days)')}
                    value={summary.at_risk_count}
                    hint={t('Due within 3 days')}
                    icon={AlertTriangle}
                    tone={summary.at_risk_count > 0 ? 'warning' : 'default'}
                />
                <SlaStatTile
                    label={t('Stale tasks')}
                    value={summary.stale_count}
                    hint={t('Max :days d in status', {
                        days: summary.max_days_in_status,
                    })}
                    icon={Hourglass}
                />
            </div>

            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card className="gap-0 py-0">
                    <CardHeader className="border-b p-4">
                        <CardTitle className="text-base">
                            {t('Aging by status')}
                        </CardTitle>
                        <CardDescription>
                            {t(
                                'Average and maximum days open tasks stay in each status.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        {data.by_status.length === 0 ? (
                            <p className="text-muted-foreground p-6 text-center text-sm">
                                {t('No open tasks in scope.')}
                            </p>
                        ) : (
                            <table className="w-full text-xs">
                                <thead className="text-muted-foreground bg-muted/30 border-b text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            {t('Status')}
                                        </th>
                                        <th className="px-2 py-2 text-right font-medium">
                                            {t('Tasks')}
                                        </th>
                                        <th className="px-2 py-2 text-right font-medium">
                                            {t('Avg days')}
                                        </th>
                                        <th className="px-2 py-2 text-right font-medium">
                                            {t('Max days')}
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            {t('Breached')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {data.by_status.map((row) => (
                                        <tr key={row.status_id}>
                                            <td className="px-4 py-2.5">
                                                <span className="inline-flex items-center gap-2 font-medium">
                                                    <span
                                                        className="h-2.5 w-2.5 shrink-0 rounded-full"
                                                        style={{
                                                            backgroundColor:
                                                                row.status_color,
                                                        }}
                                                    />
                                                    {row.status_name}
                                                </span>
                                            </td>
                                            <td className="px-2 py-2.5 text-right tabular-nums">
                                                {row.count}
                                            </td>
                                            <td className="px-2 py-2.5 text-right tabular-nums">
                                                {row.avg_days}d
                                            </td>
                                            <td className="px-2 py-2.5 text-right tabular-nums">
                                                {row.max_days}d
                                            </td>
                                            <td
                                                className={cn(
                                                    'px-4 py-2.5 text-right tabular-nums',
                                                    row.breached_count > 0 &&
                                                        'font-semibold text-red-700 dark:text-red-300',
                                                )}
                                            >
                                                {row.breached_count}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                <Card className="gap-0 py-0">
                    <CardHeader className="border-b p-4">
                        <CardTitle className="text-base">
                            {t('Aging distribution')}
                        </CardTitle>
                        <CardDescription>
                            {t(
                                'How long open tasks have remained in their current status.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3 p-4">
                        {data.aging_buckets.map((bucket) => {
                            const pct = Math.round(
                                (bucket.count / maxBucketCount) * 100,
                            );
                            return (
                                <div key={bucket.bucket} className="space-y-1">
                                    <div className="flex items-center justify-between text-xs">
                                        <span className="font-mono font-medium">
                                            {bucket.bucket}
                                        </span>
                                        <span className="text-muted-foreground tabular-nums">
                                            {t(':count tasks', {
                                                count: bucket.count,
                                            })}
                                        </span>
                                    </div>
                                    <div className="bg-muted h-2 w-full overflow-hidden rounded-full">
                                        <div
                                            className={cn(
                                                'h-full rounded-full transition-all',
                                                bucket.bucket === '>14d'
                                                    ? 'bg-red-500'
                                                    : bucket.bucket === '8-14d'
                                                      ? 'bg-amber-500'
                                                      : 'bg-blue-600',
                                            )}
                                            style={{
                                                width: `${bucket.count === 0 ? 0 : Math.max(4, pct)}%`,
                                            }}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>
            </div>

            <Card className="gap-0 py-0">
                <CardHeader className="gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <CardTitle className="text-base">
                            {t('SLA Breach & Aging Queue')}
                        </CardTitle>
                        <CardDescription>
                            {data.total_items > data.items.length
                                ? t(
                                      'Showing top :shown of :total open tasks.',
                                      {
                                          shown: data.items.length,
                                          total: data.total_items,
                                      },
                                  )
                                : t(
                                      'Sorted by overdue severity and status age.',
                                  )}
                        </CardDescription>
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                        {(
                            [
                                ['all', t('All'), data.items.length],
                                [
                                    'breached',
                                    t('SLA breached'),
                                    summary.breached_count,
                                ],
                                [
                                    'at_risk',
                                    t('At risk'),
                                    summary.at_risk_count,
                                ],
                                ['stale', t('Stale'), summary.stale_count],
                            ] as const
                        ).map(([key, label, count]) => (
                            <Button
                                key={key}
                                size="sm"
                                variant={filter === key ? 'default' : 'outline'}
                                className="h-7 px-2.5 text-xs"
                                onClick={() => setFilter(key)}
                            >
                                {label} ({count})
                            </Button>
                        ))}
                    </div>
                </CardHeader>
                <CardContent className="p-0">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground bg-muted/30 border-b text-left text-xs">
                                <tr>
                                    <th className="px-4 py-2.5 font-medium">
                                        {t('Task')}
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        {t('Status')}
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        {t('Assignee')}
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        {t('Days in status')}
                                    </th>
                                    <th className="px-4 py-2.5 text-right font-medium">
                                        {t('SLA / Due date')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {filteredItems.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="text-muted-foreground p-6 text-center text-sm"
                                        >
                                            {t('No matching tasks.')}
                                        </td>
                                    </tr>
                                ) : (
                                    filteredItems.map((item) => (
                                        <tr
                                            key={item.id}
                                            onClick={() =>
                                                router.visit(
                                                    `/projects/${item.project_id}?issue=${item.id}`,
                                                )
                                            }
                                            className="hover:bg-muted/40 cursor-pointer"
                                        >
                                            <td className="max-w-xs px-4 py-3">
                                                <p className="truncate font-medium">
                                                    <span className="text-muted-foreground mr-1.5 font-mono text-xs">
                                                        {item.key}
                                                    </span>
                                                    {item.title}
                                                </p>
                                                <p className="text-muted-foreground truncate text-xs">
                                                    {item.project_key} ·{' '}
                                                    {item.project_name}
                                                </p>
                                            </td>
                                            <td className="px-3 py-3 text-xs whitespace-nowrap">
                                                <span className="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 font-medium">
                                                    <span
                                                        className="h-2 w-2 rounded-full"
                                                        style={{
                                                            backgroundColor:
                                                                item.status
                                                                    .color,
                                                        }}
                                                    />
                                                    {item.status.name}
                                                </span>
                                            </td>
                                            <td className="text-muted-foreground px-3 py-3 text-xs whitespace-nowrap">
                                                {item.assignee?.name ??
                                                    t('Unassigned')}
                                            </td>
                                            <td className="px-3 py-3 text-right text-xs whitespace-nowrap tabular-nums">
                                                <span
                                                    className={cn(
                                                        'inline-flex items-center gap-1 font-medium',
                                                        item.is_stale &&
                                                            'text-amber-700 dark:text-amber-300',
                                                    )}
                                                >
                                                    <Clock
                                                        className="h-3.5 w-3.5"
                                                        aria-hidden
                                                    />
                                                    {item.days_in_status}d
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-right text-xs whitespace-nowrap">
                                                {item.is_breached ? (
                                                    <span className="inline-flex items-center gap-1 rounded-md border border-red-500/30 bg-red-500/10 px-2 py-0.5 font-medium text-red-700 dark:text-red-300">
                                                        <AlertOctagon
                                                            className="h-3 w-3"
                                                            aria-hidden
                                                        />
                                                        {t(':days d overdue', {
                                                            days: item.days_overdue,
                                                        })}
                                                    </span>
                                                ) : item.is_at_risk ? (
                                                    <span className="inline-flex items-center gap-1 rounded-md border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 font-medium text-amber-700 dark:text-amber-300">
                                                        <AlertTriangle
                                                            className="h-3 w-3"
                                                            aria-hidden
                                                        />
                                                        {t('Due in :days d', {
                                                            days:
                                                                item.days_until_due ??
                                                                0,
                                                        })}
                                                    </span>
                                                ) : item.due_date ? (
                                                    <span className="text-muted-foreground">
                                                        {formatDisplayDate(
                                                            item.due_date,
                                                            locale,
                                                        )}
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        -
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}

function SlaStatTile({
    label,
    value,
    hint,
    icon: Icon,
    tone = 'default',
}: {
    label: string;
    value: string | number;
    hint?: string;
    icon: typeof ListTodo;
    tone?: 'default' | 'danger' | 'warning';
}) {
    return (
        <Card className="gap-0 py-0">
            <CardContent className="flex items-start justify-between gap-3 p-4">
                <div className="min-w-0">
                    <p className="text-muted-foreground text-xs font-medium">
                        {label}
                    </p>
                    <p
                        className={cn(
                            'mt-1 text-2xl font-semibold tabular-nums',
                            tone === 'danger' &&
                                'text-red-700 dark:text-red-300',
                            tone === 'warning' &&
                                'text-amber-700 dark:text-amber-300',
                        )}
                    >
                        {value}
                    </p>
                    {hint && (
                        <p className="text-muted-foreground mt-0.5 truncate text-xs">
                            {hint}
                        </p>
                    )}
                </div>
                <Icon
                    className={cn(
                        'h-5 w-5 shrink-0',
                        tone === 'danger'
                            ? 'text-red-600 dark:text-red-400'
                            : tone === 'warning'
                              ? 'text-amber-600 dark:text-amber-400'
                              : 'text-muted-foreground',
                    )}
                    aria-hidden
                />
            </CardContent>
        </Card>
    );
}
