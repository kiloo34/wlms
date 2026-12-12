import { useState } from 'react';
import { ChevronDown, ChevronUp, Clock } from 'lucide-react';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useTranslate } from '@/hooks/useTranslate';
import { cn } from '@/lib/utils';
import { Workspace } from '../types';
import { useWorkspaceAvailability } from '../hooks/useWorkspaceAvailability';

interface WorkspaceAvailabilityPanelProps {
    workspaces: Workspace[];
}

const ROLE_LABEL_KEYS: Record<string, string> = {
    admin: 'Admin',
    member: 'Member',
    viewer: 'Viewer',
};

const formatHours = (value: number): string =>
    Number.isInteger(value) ? String(value) : value.toFixed(1);

/**
 * Rekap jam tersedia tiap anggota per ruang kerja. Ditampilkan di atas daftar
 * ruang kerja supaya beban orang terlihat sebelum tugas ditugaskan.
 */
export function WorkspaceAvailabilityPanel({
    workspaces,
}: WorkspaceAvailabilityPanelProps) {
    const { t } = useTranslate();
    const [collapsed, setCollapsed] = useState(false);

    const activeWorkspaces = workspaces.filter(
        (ws) => ws.status !== 'ARCHIVED',
    );
    const results = useWorkspaceAvailability(
        activeWorkspaces.map((ws) => ws.id),
    );

    if (activeWorkspaces.length === 0) {
        return null;
    }

    const isLoading = results.some((r) => r.isLoading);
    const unit = t('hrs');

    return (
        <Card className="gap-0 overflow-hidden py-0">
            <CardHeader className="flex flex-row items-start justify-between gap-4 space-y-0 border-b px-5 py-4">
                <div>
                    <CardTitle className="flex items-center gap-2 text-base font-medium">
                        <Clock
                            className="text-muted-foreground h-4 w-4"
                            strokeWidth={1.5}
                        />
                        {t('Member Availability')}
                    </CardTitle>
                    <CardDescription className="mt-0.5 text-xs">
                        {t(
                            'Weekly utilization per member before assigning new work',
                        )}
                    </CardDescription>
                </div>
                <Button
                    variant="ghost"
                    size="sm"
                    className="h-8 shrink-0 text-xs"
                    onClick={() => setCollapsed((v) => !v)}
                    aria-expanded={!collapsed}
                >
                    {collapsed ? (
                        <>
                            <ChevronDown
                                className="mr-1 h-4 w-4"
                                strokeWidth={1.5}
                            />
                            {t('Show')}
                        </>
                    ) : (
                        <>
                            <ChevronUp
                                className="mr-1 h-4 w-4"
                                strokeWidth={1.5}
                            />
                            {t('Hide')}
                        </>
                    )}
                </Button>
            </CardHeader>

            {!collapsed && (
                <CardContent className="p-0">
                    {isLoading ? (
                        <div className="space-y-2 p-5">
                            {[1, 2, 3].map((i) => (
                                <Skeleton key={i} className="h-8 w-full" />
                            ))}
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-muted/30 hover:bg-muted/30">
                                        <TableHead className="px-5">
                                            {t('Member')}
                                        </TableHead>
                                        <TableHead>{t('Workspace')}</TableHead>
                                        <TableHead>{t('Role')}</TableHead>
                                        <TableHead>
                                            {t('Weekly Utilization')}
                                        </TableHead>
                                        <TableHead className="text-right">
                                            {t('Available')}
                                        </TableHead>
                                        <TableHead className="px-5 text-right">
                                            {t('Open tasks')}
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {activeWorkspaces.map((ws, index) => {
                                        const result = results[index];
                                        const members = result?.data ?? [];

                                        if (result?.isError) {
                                            return (
                                                <TableRow key={ws.id}>
                                                    <TableCell
                                                        colSpan={6}
                                                        className="text-destructive px-5 text-sm"
                                                    >
                                                        {ws.name}:{' '}
                                                        {t(
                                                            'Failed to load availability.',
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        }

                                        if (members.length === 0) {
                                            return (
                                                <TableRow key={ws.id}>
                                                    <TableCell
                                                        colSpan={6}
                                                        className="text-muted-foreground px-5 text-sm"
                                                    >
                                                        {ws.name}:{' '}
                                                        {t(
                                                            'No members in this workspace yet.',
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        }

                                        return members.map((m) => {
                                            const pct =
                                                m.weekly_capacity_hours > 0
                                                    ? Math.min(
                                                          100,
                                                          Math.round(
                                                              (m.allocated_hours /
                                                                  m.weekly_capacity_hours) *
                                                                  100,
                                                          ),
                                                      )
                                                    : m.allocated_hours > 0
                                                      ? 100
                                                      : 0;
                                            const overloaded =
                                                m.available_hours <= 0;
                                            const nearLimit =
                                                !overloaded && pct >= 80;
                                            const roleKey =
                                                ROLE_LABEL_KEYS[
                                                    m.role.toLowerCase()
                                                ];

                                            return (
                                                <TableRow
                                                    key={`${ws.id}-${m.user_id}`}
                                                >
                                                    <TableCell className="px-5">
                                                        <div className="font-medium">
                                                            {m.name}
                                                        </div>
                                                        <div className="text-muted-foreground text-xs">
                                                            {m.email}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="text-sm">
                                                        {ws.name}
                                                    </TableCell>
                                                    <TableCell className="text-muted-foreground text-sm capitalize">
                                                        {roleKey
                                                            ? t(roleKey)
                                                            : m.role}
                                                    </TableCell>
                                                    <TableCell
                                                        title={`${formatHours(m.daily_capacity_hours)} ${unit}/day`}
                                                    >
                                                        <div className="flex items-center gap-3">
                                                            <div className="bg-muted h-2 w-24 overflow-hidden rounded-full sm:w-28">
                                                                <div
                                                                    className={cn(
                                                                        'h-full rounded-full transition-[width]',
                                                                        overloaded
                                                                            ? 'bg-red-600'
                                                                            : nearLimit
                                                                              ? 'bg-amber-500'
                                                                              : 'bg-blue-600',
                                                                    )}
                                                                    style={{
                                                                        width: `${pct}%`,
                                                                    }}
                                                                />
                                                            </div>
                                                            <span
                                                                className={cn(
                                                                    'text-xs tabular-nums',
                                                                    overloaded
                                                                        ? 'font-medium text-red-600 dark:text-red-400'
                                                                        : 'text-muted-foreground',
                                                                )}
                                                            >
                                                                {formatHours(
                                                                    m.allocated_hours,
                                                                )}{' '}
                                                                /{' '}
                                                                {formatHours(
                                                                    m.weekly_capacity_hours,
                                                                )}{' '}
                                                                {unit}
                                                            </span>
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {overloaded ? (
                                                            <Badge
                                                                variant="destructive"
                                                                className="tabular-nums"
                                                                title={t(
                                                                    'Overloaded',
                                                                )}
                                                            >
                                                                {formatHours(
                                                                    m.available_hours,
                                                                )}{' '}
                                                                {unit}
                                                            </Badge>
                                                        ) : (
                                                            <span
                                                                className={cn(
                                                                    'text-sm font-medium tabular-nums',
                                                                    nearLimit &&
                                                                        'text-amber-600 dark:text-amber-400',
                                                                )}
                                                            >
                                                                {formatHours(
                                                                    m.available_hours,
                                                                )}{' '}
                                                                {unit}
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-muted-foreground px-5 text-right text-sm tabular-nums">
                                                        {m.open_task_count}
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        });
                                    })}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            )}
        </Card>
    );
}
