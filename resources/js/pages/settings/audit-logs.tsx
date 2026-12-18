import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import {
    Activity,
    Clock,
    Download,
    FileSpreadsheet,
    FileText,
    Search,
    ShieldAlert,
    Users,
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useTranslate } from '@/hooks/useTranslate';
import { usePermission } from '@/hooks/usePermission';

interface AccessLogItem {
    id: number;
    user: { id: number; name: string | null; email: string | null } | null;
    method: string;
    url: string;
    route_name: string | null;
    response_code: number | null;
    duration_ms: number | null;
    ip_address: string | null;
    accessed_at: string;
}

interface AccessLogResponse {
    summary: {
        total_24h: number;
        unique_users_24h: number;
        forbidden_24h: number;
        avg_duration_ms_24h: number;
    };
    items: AccessLogItem[];
    meta: {
        page: number;
        per_page: number;
        total: number;
        last_page: number;
    };
}

interface AuditLogItem {
    id: string;
    actor: { id: number; name: string | null; email: string | null } | null;
    auditable_type: string;
    auditable_id: string | null;
    event: string;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    ip_address: string | null;
    url: string | null;
    created_at: string;
}

interface AuditLogResponse {
    items: AuditLogItem[];
    meta: {
        page: number;
        per_page: number;
        total: number;
        last_page: number;
    };
}

type StatusGroup = 'all' | 'forbidden' | 'error';

export default function AuditLogsPage() {
    const { t, locale } = useTranslate();
    const { can } = usePermission();
    const canExport = can('audit:export');
    const [tab, setTab] = useState<'access' | 'audit'>('access');
    const [search, setSearch] = useState('');
    const [statusGroup, setStatusGroup] = useState<StatusGroup>('all');
    const [fromDate, setFromDate] = useState('');
    const [toDate, setToDate] = useState('');
    const [accessPage, setAccessPage] = useState(1);
    const [auditPage, setAuditPage] = useState(1);

    const {
        data: accessData,
        isLoading: loadingAccess,
        isError: accessError,
    } = useQuery<AccessLogResponse>({
        queryKey: [
            'admin',
            'access-logs',
            search,
            statusGroup,
            fromDate,
            toDate,
            accessPage,
        ],
        queryFn: async () => {
            const { data } = await axios.get('/api/admin/access-logs', {
                params: {
                    search: search.trim() || undefined,
                    status_group: statusGroup,
                    from: fromDate || undefined,
                    to: toDate || undefined,
                    page: accessPage,
                    per_page: 25,
                },
            });
            return data.data;
        },
        enabled: tab === 'access',
    });

    const {
        data: auditData,
        isLoading: loadingAudit,
        isError: auditError,
    } = useQuery<AuditLogResponse>({
        queryKey: ['admin', 'audit-logs', search, fromDate, toDate, auditPage],
        queryFn: async () => {
            const { data } = await axios.get('/api/admin/audit-logs', {
                params: {
                    search: search.trim() || undefined,
                    from: fromDate || undefined,
                    to: toDate || undefined,
                    page: auditPage,
                    per_page: 25,
                },
            });
            return data.data;
        },
        enabled: tab === 'audit',
    });

    const formatTimestamp = (iso: string) =>
        new Date(iso).toLocaleString(locale === 'id' ? 'id-ID' : 'en-GB', {
            dateStyle: 'medium',
            timeStyle: 'short',
        });

    const buildExportUrl = (format: 'xlsx' | 'csv') => {
        const params = new URLSearchParams({ format });
        if (search.trim()) {
            params.set('search', search.trim());
        }
        if (fromDate) {
            params.set('from', fromDate);
        }
        if (toDate) {
            params.set('to', toDate);
        }
        if (tab === 'access') {
            params.set('status_group', statusGroup);
            return `/api/admin/access-logs/export?${params.toString()}`;
        }
        return `/api/admin/audit-logs/export?${params.toString()}`;
    };

    const summary = accessData?.summary;

    return (
        <>
            <Head title={t('Audit Logs')} />

            <div className="space-y-6">
                {summary && (
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <StatTile
                            label={t('Requests (24h)')}
                            value={summary.total_24h}
                            icon={Activity}
                        />
                        <StatTile
                            label={t('Active users (24h)')}
                            value={summary.unique_users_24h}
                            icon={Users}
                        />
                        <StatTile
                            label={t('403 Forbidden (24h)')}
                            value={summary.forbidden_24h}
                            icon={ShieldAlert}
                            danger={summary.forbidden_24h > 0}
                        />
                        <StatTile
                            label={t('Avg latency (24h)')}
                            value={`${summary.avg_duration_ms_24h} ms`}
                            icon={Clock}
                        />
                    </div>
                )}

                <Card>
                    <CardHeader className="flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle>{t('Audit Logs')}</CardTitle>
                            <CardDescription>
                                {t(
                                    'Monitor user HTTP access traffic, denied attempts, and business audit trails.',
                                )}
                            </CardDescription>
                        </div>
                        {canExport && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="sm">
                                        <Download className="mr-2 h-4 w-4" />
                                        {t('Export')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem asChild>
                                        <a
                                            href={buildExportUrl('xlsx')}
                                            download
                                        >
                                            <FileSpreadsheet className="mr-2 h-4 w-4" />
                                            {t('Export Excel (.xlsx)')}
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <a
                                            href={buildExportUrl('csv')}
                                            download
                                        >
                                            <FileText className="mr-2 h-4 w-4" />
                                            {t('Export CSV (.csv)')}
                                        </a>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </CardHeader>

                    <CardContent className="space-y-4 pt-4">
                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div className="relative flex-1 lg:max-w-sm">
                                <Search
                                    className="text-muted-foreground absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2"
                                    strokeWidth={1.5}
                                />
                                <Input
                                    value={search}
                                    onChange={(e) => {
                                        setSearch(e.target.value);
                                        setAccessPage(1);
                                        setAuditPage(1);
                                    }}
                                    placeholder={t(
                                        'Search user, IP, path, or event...',
                                    )}
                                    className="pl-9"
                                />
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <Input
                                    type="date"
                                    aria-label="From date"
                                    value={fromDate}
                                    onChange={(e) => {
                                        setFromDate(e.target.value);
                                        setAccessPage(1);
                                        setAuditPage(1);
                                    }}
                                    className="h-9 w-36 text-xs"
                                />
                                <span className="text-muted-foreground text-xs">
                                    –
                                </span>
                                <Input
                                    type="date"
                                    aria-label="To date"
                                    value={toDate}
                                    onChange={(e) => {
                                        setToDate(e.target.value);
                                        setAccessPage(1);
                                        setAuditPage(1);
                                    }}
                                    className="h-9 w-36 text-xs"
                                />
                            </div>
                        </div>

                        <Tabs
                            value={tab}
                            onValueChange={(v) =>
                                setTab(v as 'access' | 'audit')
                            }
                            className="space-y-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <TabsList>
                                    <TabsTrigger value="access">
                                        {t('Access Logs')}
                                    </TabsTrigger>
                                    <TabsTrigger value="audit">
                                        {t('Audit Events')}
                                    </TabsTrigger>
                                </TabsList>

                                {tab === 'access' && (
                                    <div className="flex items-center gap-1.5">
                                        {(
                                            [
                                                ['all', t('All')],
                                                ['forbidden', '403'],
                                                ['error', t('Errors')],
                                            ] as const
                                        ).map(([key, label]) => (
                                            <Button
                                                key={key}
                                                size="sm"
                                                variant={
                                                    statusGroup === key
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                className="h-7 px-2.5 text-xs"
                                                onClick={() => {
                                                    setStatusGroup(key);
                                                    setAccessPage(1);
                                                }}
                                            >
                                                {label}
                                            </Button>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <TabsContent value="access" className="mt-0">
                                {accessError ? (
                                    <p className="text-destructive py-6 text-center text-sm">
                                        {t('Failed to load access logs.')}
                                    </p>
                                ) : loadingAccess || !accessData ? (
                                    <Skeleton className="h-64 w-full" />
                                ) : (
                                    <>
                                        <div className="overflow-x-auto rounded-md border">
                                            <table className="w-full text-sm">
                                                <thead className="bg-muted/40 text-muted-foreground border-b text-left text-xs">
                                                    <tr>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            {t('Timestamp')}
                                                        </th>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            {t('User')}
                                                        </th>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            {t('Method')}
                                                        </th>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            {t('Path')}
                                                        </th>
                                                        <th className="px-3 py-2.5 text-right font-medium">
                                                            {t('Status')}
                                                        </th>
                                                        <th className="px-3 py-2.5 text-right font-medium">
                                                            {t('Duration')}
                                                        </th>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            IP
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y text-xs">
                                                    {accessData.items.length ===
                                                    0 ? (
                                                        <tr>
                                                            <td
                                                                colSpan={7}
                                                                className="text-muted-foreground p-6 text-center text-sm"
                                                            >
                                                                {t(
                                                                    'No access logs recorded yet.',
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ) : (
                                                        accessData.items.map(
                                                            (row) => (
                                                                <tr
                                                                    key={row.id}
                                                                >
                                                                    <td className="text-muted-foreground px-3 py-2.5 whitespace-nowrap tabular-nums">
                                                                        {formatTimestamp(
                                                                            row.accessed_at,
                                                                        )}
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        <p className="font-medium">
                                                                            {row
                                                                                .user
                                                                                ?.name ??
                                                                                t(
                                                                                    'Guest',
                                                                                )}
                                                                        </p>
                                                                        {row
                                                                            .user
                                                                            ?.email && (
                                                                            <p className="text-muted-foreground text-[11px]">
                                                                                {
                                                                                    row
                                                                                        .user
                                                                                        .email
                                                                                }
                                                                            </p>
                                                                        )}
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        <span className="bg-muted rounded px-1.5 py-0.5 font-mono text-[11px] font-medium">
                                                                            {
                                                                                row.method
                                                                            }
                                                                        </span>
                                                                    </td>
                                                                    <td className="max-w-xs truncate px-3 py-2.5 font-mono">
                                                                        {
                                                                            row.url
                                                                        }
                                                                    </td>
                                                                    <td className="px-3 py-2.5 text-right tabular-nums">
                                                                        <span
                                                                            className={cn(
                                                                                'rounded px-1.5 py-0.5 font-mono text-[11px] font-medium',
                                                                                (row.response_code ??
                                                                                    0) ===
                                                                                    403
                                                                                    ? 'bg-red-500/10 text-red-700 dark:text-red-300'
                                                                                    : (row.response_code ??
                                                                                            0) >=
                                                                                        400
                                                                                      ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300'
                                                                                      : 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
                                                                            )}
                                                                        >
                                                                            {row.response_code ??
                                                                                '-'}
                                                                        </span>
                                                                    </td>
                                                                    <td className="text-muted-foreground px-3 py-2.5 text-right whitespace-nowrap tabular-nums">
                                                                        {row.duration_ms !==
                                                                        null
                                                                            ? `${row.duration_ms} ms`
                                                                            : '-'}
                                                                    </td>
                                                                    <td className="text-muted-foreground px-3 py-2.5 font-mono whitespace-nowrap">
                                                                        {row.ip_address ??
                                                                            '-'}
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>

                                        <PaginationFooter
                                            page={accessData.meta.page}
                                            lastPage={accessData.meta.last_page}
                                            total={accessData.meta.total}
                                            onPageChange={setAccessPage}
                                        />
                                    </>
                                )}
                            </TabsContent>

                            <TabsContent value="audit" className="mt-0">
                                {auditError ? (
                                    <p className="text-destructive py-6 text-center text-sm">
                                        {t('Failed to load audit events.')}
                                    </p>
                                ) : loadingAudit || !auditData ? (
                                    <Skeleton className="h-64 w-full" />
                                ) : (
                                    <>
                                        <div className="overflow-x-auto rounded-md border">
                                            <table className="w-full text-sm">
                                                <thead className="bg-muted/40 text-muted-foreground border-b text-left text-xs">
                                                    <tr>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            {t('Timestamp')}
                                                        </th>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            {t('Actor')}
                                                        </th>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            {t('Event')}
                                                        </th>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            {t('Entity')}
                                                        </th>
                                                        <th className="px-3 py-2.5 font-medium">
                                                            IP
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y text-xs">
                                                    {auditData.items.length ===
                                                    0 ? (
                                                        <tr>
                                                            <td
                                                                colSpan={5}
                                                                className="text-muted-foreground p-6 text-center text-sm"
                                                            >
                                                                {t(
                                                                    'No audit events recorded yet.',
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ) : (
                                                        auditData.items.map(
                                                            (row) => (
                                                                <tr
                                                                    key={row.id}
                                                                >
                                                                    <td className="text-muted-foreground px-3 py-2.5 whitespace-nowrap tabular-nums">
                                                                        {formatTimestamp(
                                                                            row.created_at,
                                                                        )}
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        {row
                                                                            .actor
                                                                            ?.name ??
                                                                            t(
                                                                                'System',
                                                                            )}
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        <span className="bg-muted rounded px-2 py-0.5 font-mono text-[11px] font-medium">
                                                                            {
                                                                                row.event
                                                                            }
                                                                        </span>
                                                                    </td>
                                                                    <td className="max-w-xs truncate px-3 py-2.5 font-mono">
                                                                        {
                                                                            row.auditable_type
                                                                        }
                                                                        {row.auditable_id
                                                                            ? ` · ${row.auditable_id}`
                                                                            : ''}
                                                                    </td>
                                                                    <td className="text-muted-foreground px-3 py-2.5 font-mono whitespace-nowrap">
                                                                        {row.ip_address ??
                                                                            '-'}
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>

                                        <PaginationFooter
                                            page={auditData.meta.page}
                                            lastPage={auditData.meta.last_page}
                                            total={auditData.meta.total}
                                            onPageChange={setAuditPage}
                                        />
                                    </>
                                )}
                            </TabsContent>
                        </Tabs>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

function StatTile({
    label,
    value,
    icon: Icon,
    danger = false,
}: {
    label: string;
    value: string | number;
    icon: typeof Activity;
    danger?: boolean;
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
                            danger && 'text-red-700 dark:text-red-300',
                        )}
                    >
                        {value}
                    </p>
                </div>
                <Icon
                    className={cn(
                        'h-5 w-5 shrink-0',
                        danger
                            ? 'text-red-600 dark:text-red-400'
                            : 'text-muted-foreground',
                    )}
                    aria-hidden
                />
            </CardContent>
        </Card>
    );
}

function PaginationFooter({
    page,
    lastPage,
    total,
    onPageChange,
}: {
    page: number;
    lastPage: number;
    total: number;
    onPageChange: (next: number) => void;
}) {
    const { t } = useTranslate();

    return (
        <div className="mt-3 flex items-center justify-between text-xs">
            <span className="text-muted-foreground tabular-nums">
                {t('Page :page of :last (:total records)', {
                    page,
                    last: lastPage,
                    total,
                })}
            </span>
            <div className="flex items-center gap-1.5">
                <Button
                    size="sm"
                    variant="outline"
                    className="h-7 px-2.5 text-xs"
                    disabled={page <= 1}
                    onClick={() => onPageChange(page - 1)}
                >
                    {t('Previous')}
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    className="h-7 px-2.5 text-xs"
                    disabled={page >= lastPage}
                    onClick={() => onPageChange(page + 1)}
                >
                    {t('Next')}
                </Button>
            </div>
        </div>
    );
}

AuditLogsPage.layout = {
    breadcrumbs: [
        {
            title: 'Audit Logs',
            href: '/settings/audit-logs',
        },
    ],
};
