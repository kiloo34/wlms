import { useEffect, useState } from 'react';
import { Head } from '@inertiajs/react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Building2, Loader2, RotateCcw, Save } from 'lucide-react';
import { toast } from 'sonner';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { useTranslate } from '@/hooks/useTranslate';
import { WorkTypeBadge } from '@/modules/Workload/shared/WorkTypeBadge';

interface DeadlineRule {
    enabled: boolean;
    days_before_due: number[];
    on_start_date: boolean;
}

interface ReminderConfig {
    timezone: string;
    time: string;
    daily: { enabled: boolean };
    weekly: { enabled: boolean; weekdays: number[] };
    monthly: {
        enabled: boolean;
        days_of_month: number[];
        first_monday: boolean;
    };
    annually: { enabled: boolean; month: number; day: number };
    project: DeadlineRule;
    incidental: DeadlineRule;
}

interface ReminderResponse {
    data: ReminderConfig;
    defaults: ReminderConfig;
    has_override: boolean;
    can_manage_defaults: boolean;
}

const QUERY_KEY = ['settings', 'reminders'];
const WEEKDAYS = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];
const MONTHS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

const MONTHLY_PRESETS: number[][] = [[1], [1, 15], [1, 15, 25]];
const DEADLINE_PRESETS: Record<'project' | 'incidental', number[][]> = {
    project: [
        [7, 3],
        [7, 3, 1, 0],
        [3, 1, 0],
    ],
    incidental: [
        [3, 1, 0],
        [1, 0],
        [7, 3, 0],
    ],
};

function parseNumberList(value: string, min: number, max: number): number[] {
    const numbers = value
        .split(/[\s,;]+/)
        .map((part) => Number(part))
        .filter((n) => Number.isInteger(n) && n >= min && n <= max);
    return Array.from(new Set(numbers)).sort((a, b) => a - b);
}

/** Input daftar angka ("1, 15") yang tetap bisa diketik bebas sebelum diparse. */
function NumberListInput({
    id,
    value,
    min,
    max,
    onChange,
    disabled,
    placeholder,
}: {
    id: string;
    value: number[];
    min: number;
    max: number;
    onChange: (value: number[]) => void;
    disabled?: boolean;
    placeholder?: string;
}) {
    const [text, setText] = useState(value.join(', '));
    useEffect(() => setText(value.join(', ')), [value]);

    return (
        <Input
            id={id}
            value={text}
            disabled={disabled}
            placeholder={placeholder}
            className="h-11 w-full text-base sm:h-10 sm:text-sm"
            onChange={(e) => setText(e.target.value)}
            onBlur={() => onChange(parseNumberList(text, min, max))}
        />
    );
}

function PresetChips({
    presets,
    current,
    onSelect,
}: {
    presets: number[][];
    current: number[];
    onSelect: (values: number[]) => void;
}) {
    const { t } = useTranslate();
    const currentKey = current.join(',');

    return (
        <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
            <span className="text-muted-foreground text-xs">
                {t('Presets')}:
            </span>
            {presets.map((preset) => {
                const key = preset.join(',');
                const active = key === currentKey;
                return (
                    <button
                        key={key}
                        type="button"
                        onClick={() => onSelect(preset)}
                        className={cn(
                            'rounded-md border px-2 py-0.5 font-mono text-xs transition-colors',
                            active
                                ? 'border-foreground bg-foreground text-background'
                                : 'border-border bg-background text-muted-foreground hover:border-foreground/40 hover:text-foreground',
                        )}
                    >
                        {preset.join(', ')}
                    </button>
                );
            })}
        </div>
    );
}

function RuleRow({
    type,
    title,
    summary,
    enabled,
    onToggle,
    children,
}: {
    type: string;
    title: string;
    summary: string;
    enabled: boolean;
    onToggle: (value: boolean) => void;
    children?: React.ReactNode;
}) {
    return (
        <div className="px-4 py-4 sm:px-6">
            <div className="flex items-start justify-between gap-4">
                <div className="min-w-0 flex-1 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <WorkTypeBadge value={type} />
                        <span
                            className={cn(
                                'text-sm font-semibold',
                                enabled
                                    ? 'text-foreground'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {title}
                        </span>
                    </div>
                    <p
                        className={cn(
                            'text-xs sm:text-sm',
                            enabled
                                ? 'text-muted-foreground'
                                : 'text-muted-foreground/80',
                        )}
                    >
                        {summary}
                    </p>
                </div>

                <Switch
                    checked={enabled}
                    onCheckedChange={onToggle}
                    aria-label={title}
                    className="mt-0.5 shrink-0"
                />
            </div>

            {enabled && children && (
                <div className="border-border bg-muted/35 mt-3.5 rounded-lg border p-3.5 sm:p-4">
                    {children}
                </div>
            )}
        </div>
    );
}

export default function ReminderSettingsPage() {
    const { t } = useTranslate();
    const queryClient = useQueryClient();
    const [form, setForm] = useState<ReminderConfig | null>(null);

    const { data, isLoading } = useQuery<ReminderResponse>({
        queryKey: QUERY_KEY,
        queryFn: async () => (await axios.get('/api/settings/reminders')).data,
    });

    useEffect(() => {
        if (data) setForm(data.data);
    }, [data]);

    const onSaved = (message: string) => (response: ReminderResponse) => {
        queryClient.setQueryData(QUERY_KEY, response);
        setForm(response.data);
        toast.success(message);
    };

    const save = useMutation({
        mutationFn: async (payload: ReminderConfig) =>
            (await axios.put('/api/settings/reminders', payload)).data,
        onSuccess: onSaved(t('Your reminder schedule has been saved.')),
    });
    const reset = useMutation({
        mutationFn: async () =>
            (await axios.delete('/api/settings/reminders')).data,
        onSuccess: onSaved(t('Reminder schedule reset to default.')),
    });
    const saveDefault = useMutation({
        mutationFn: async (payload: ReminderConfig) =>
            (await axios.put('/api/settings/reminders/default', payload)).data,
        onSuccess: onSaved(t('Organization default has been saved.')),
    });

    const update = <K extends keyof ReminderConfig>(
        key: K,
        value: ReminderConfig[K],
    ) => setForm((prev) => (prev ? { ...prev, [key]: value } : prev));

    const busy = save.isPending || reset.isPending || saveDefault.isPending;

    const activeCount = form
        ? [
              form.daily.enabled,
              form.weekly.enabled,
              form.monthly.enabled,
              form.annually.enabled,
              form.project.enabled,
              form.incidental.enabled,
          ].filter(Boolean).length
        : 0;

    const isDirty =
        Boolean(form && data) &&
        JSON.stringify(form) !== JSON.stringify(data?.data);

    const formatWeeklySummary = (cfg: ReminderConfig): string => {
        if (!cfg.weekly.enabled) {
            return t('Off — toggle on to pick weekly reminder days.');
        }
        const labels = WEEKDAYS.filter((d) =>
            cfg.weekly.weekdays.includes(d.value),
        ).map((d) => t(d.label));
        if (labels.length === 0) {
            return t('No weekdays selected.');
        }
        return t('Every :days at :time.', {
            days: labels.join(', '),
            time: cfg.time,
        });
    };

    const formatMonthlySummary = (cfg: ReminderConfig): string => {
        if (!cfg.monthly.enabled) {
            return t('Off — toggle on to configure monthly dates.');
        }
        const parts: string[] = [];
        if (cfg.monthly.days_of_month.length > 0) {
            parts.push(
                t('day :days', {
                    days: cfg.monthly.days_of_month.join(', '),
                }),
            );
        }
        if (cfg.monthly.first_monday) {
            parts.push(t('first Monday'));
        }
        if (parts.length === 0) {
            return t('No monthly dates selected.');
        }
        return t('Every month on :schedule at :time.', {
            schedule: parts.join(' + '),
            time: cfg.time,
        });
    };

    const formatAnnualSummary = (cfg: ReminderConfig): string => {
        if (!cfg.annually.enabled) {
            return t('Off — toggle on to set a yearly reminder date.');
        }
        const monthName = t(MONTHS[cfg.annually.month - 1] ?? 'November');
        return t('Every :day :month at :time.', {
            day: String(cfg.annually.day),
            month: monthName,
            time: cfg.time,
        });
    };

    const formatDeadlineSummary = (rule: DeadlineRule): string => {
        if (!rule.enabled) {
            return t('Off — toggle on to receive due-date reminders.');
        }
        const parts: string[] = [];
        if (rule.days_before_due.length > 0) {
            parts.push(
                rule.days_before_due.map((d) => `D-${d}`).join(', ') +
                    ' ' +
                    t('before due date'),
            );
        }
        if (rule.on_start_date) {
            parts.push(t('on start date'));
        }
        return parts.length > 0
            ? `${parts.join(' + ')}.`
            : t('No trigger days configured.');
    };

    return (
        <>
            <Head title={t('Reminder settings')} />

            <div className="space-y-5 sm:space-y-6">
                {isLoading || !form || !data ? (
                    <div className="space-y-4">
                        <Skeleton className="h-20 w-full rounded-xl" />
                        <Skeleton className="h-32 w-full rounded-xl" />
                        <Skeleton className="h-56 w-full rounded-xl" />
                    </div>
                ) : (
                    <>
                        {/* 1. Delivery Summary Strip */}
                        <section
                            aria-label={t('Reminder schedule summary')}
                            className="bg-card border-border divide-border grid grid-cols-1 divide-y overflow-hidden rounded-xl border shadow-xs sm:grid-cols-3 sm:divide-x sm:divide-y-0"
                        >
                            <div className="flex items-center justify-between gap-3 px-4 py-3 sm:flex-col sm:items-start sm:justify-start sm:gap-1 sm:px-5 sm:py-3.5">
                                <span className="text-muted-foreground text-xs">
                                    {t('Delivery time')}
                                </span>
                                <span className="text-foreground inline-flex items-center gap-2 text-sm font-medium tabular-nums">
                                    <span
                                        className="h-2 w-2 shrink-0 rounded-full bg-blue-600 dark:bg-blue-500"
                                        aria-hidden="true"
                                    />
                                    {form.time} · {form.timezone}
                                </span>
                            </div>

                            <div className="flex items-center justify-between gap-3 px-4 py-3 sm:flex-col sm:items-start sm:justify-start sm:gap-1 sm:px-5 sm:py-3.5">
                                <span className="text-muted-foreground text-xs">
                                    {t('Active work types')}
                                </span>
                                <span className="text-foreground inline-flex items-center gap-2 text-sm font-medium tabular-nums">
                                    <span
                                        className={cn(
                                            'h-2 w-2 shrink-0 rounded-full',
                                            activeCount > 0
                                                ? 'bg-emerald-600 dark:bg-emerald-500'
                                                : 'bg-muted-foreground/60',
                                        )}
                                        aria-hidden="true"
                                    />
                                    {t(':active of :total active', {
                                        active: String(activeCount),
                                        total: '6',
                                    })}
                                </span>
                            </div>

                            <div className="flex items-center justify-between gap-3 px-4 py-3 sm:flex-col sm:items-start sm:justify-start sm:gap-1 sm:px-5 sm:py-3.5">
                                <span className="text-muted-foreground text-xs">
                                    {t('Schedule source')}
                                </span>
                                <span className="text-foreground inline-flex items-center gap-2 text-sm font-medium">
                                    <span
                                        className={cn(
                                            'h-2 w-2 shrink-0 rounded-full',
                                            data.has_override
                                                ? 'bg-blue-600 dark:bg-blue-500'
                                                : 'bg-muted-foreground/60',
                                        )}
                                        aria-hidden="true"
                                    />
                                    {data.has_override
                                        ? t('Personal schedule')
                                        : t('Organization default')}
                                </span>
                            </div>
                        </section>

                        {/* 2. Delivery Time Card */}
                        <Card className="gap-0 overflow-hidden py-0">
                            <CardHeader className="border-b px-4 py-4 sm:px-6 sm:py-5">
                                <CardTitle className="text-base font-semibold">
                                    {t('Delivery time')}
                                </CardTitle>
                                <CardDescription>
                                    {t(
                                        'Reminders are sent as notifications to the task owner based on each work type. Defaults are already set; adjust them to your needs.',
                                    )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-4 px-4 py-5 sm:flex-row sm:items-end sm:justify-between sm:px-6">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:gap-4">
                                    <div className="space-y-2">
                                        <Label htmlFor="reminder_time">
                                            {t('Reminder time')}
                                        </Label>
                                        <Input
                                            id="reminder_time"
                                            type="time"
                                            className="h-11 w-full text-base sm:h-10 sm:w-36 sm:text-sm"
                                            value={form.time}
                                            onChange={(e) =>
                                                update('time', e.target.value)
                                            }
                                        />
                                    </div>
                                    <p className="text-muted-foreground text-xs tabular-nums sm:pb-2.5 sm:text-sm">
                                        {t('Time zone: :tz', {
                                            tz: form.timezone,
                                        })}
                                    </p>
                                </div>

                                {data.has_override && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => reset.mutate()}
                                        disabled={busy}
                                        className="min-h-11 w-full shrink-0 sm:min-h-9 sm:w-auto"
                                    >
                                        <RotateCcw className="h-4 w-4" />
                                        {t('Reset to default')}
                                    </Button>
                                )}
                            </CardContent>
                        </Card>

                        {/* 3. Grouped Card A: Routine (Calendar-based) */}
                        <Card className="gap-0 overflow-hidden py-0">
                            <CardHeader className="border-b px-4 py-4 sm:px-6 sm:py-5">
                                <CardTitle className="text-base font-semibold">
                                    {t('Routine reminders')}
                                </CardTitle>
                                <CardDescription>
                                    {t(
                                        'Calendar-based notifications for recurring operational work.',
                                    )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="divide-border divide-y p-0">
                                <RuleRow
                                    type="daily"
                                    title={t('Daily')}
                                    summary={
                                        form.daily.enabled
                                            ? t(
                                                  'Every day at :time, listing your open daily tasks.',
                                                  { time: form.time },
                                              )
                                            : t(
                                                  'Off — toggle on to get daily open task reminders.',
                                              )
                                    }
                                    enabled={form.daily.enabled}
                                    onToggle={(enabled) =>
                                        update('daily', { enabled })
                                    }
                                />

                                <RuleRow
                                    type="weekly"
                                    title={t('Weekly')}
                                    summary={formatWeeklySummary(form)}
                                    enabled={form.weekly.enabled}
                                    onToggle={(enabled) =>
                                        update('weekly', {
                                            ...form.weekly,
                                            enabled,
                                        })
                                    }
                                >
                                    <div className="flex flex-wrap gap-1.5">
                                        {WEEKDAYS.map((day) => {
                                            const active =
                                                form.weekly.weekdays.includes(
                                                    day.value,
                                                );
                                            return (
                                                <Button
                                                    key={day.value}
                                                    type="button"
                                                    size="sm"
                                                    variant={
                                                        active
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    aria-pressed={active}
                                                    className="min-h-10 min-w-11 flex-1 sm:min-h-9 sm:flex-none"
                                                    onClick={() =>
                                                        update('weekly', {
                                                            ...form.weekly,
                                                            weekdays: active
                                                                ? form.weekly.weekdays.filter(
                                                                      (d) =>
                                                                          d !==
                                                                          day.value,
                                                                  )
                                                                : [
                                                                      ...form
                                                                          .weekly
                                                                          .weekdays,
                                                                      day.value,
                                                                  ].sort(
                                                                      (a, b) =>
                                                                          a - b,
                                                                  ),
                                                        })
                                                    }
                                                >
                                                    {t(day.label)}
                                                </Button>
                                            );
                                        })}
                                    </div>
                                </RuleRow>

                                <RuleRow
                                    type="monthly"
                                    title={t('Monthly')}
                                    summary={formatMonthlySummary(form)}
                                    enabled={form.monthly.enabled}
                                    onToggle={(enabled) =>
                                        update('monthly', {
                                            ...form.monthly,
                                            enabled,
                                        })
                                    }
                                >
                                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                        <div className="min-w-0 space-y-2">
                                            <Label htmlFor="monthly_days">
                                                {t('Dates of the month')}
                                            </Label>
                                            <NumberListInput
                                                id="monthly_days"
                                                value={
                                                    form.monthly.days_of_month
                                                }
                                                min={1}
                                                max={31}
                                                placeholder="1, 15"
                                                onChange={(days_of_month) =>
                                                    update('monthly', {
                                                        ...form.monthly,
                                                        days_of_month,
                                                    })
                                                }
                                            />
                                            <PresetChips
                                                presets={MONTHLY_PRESETS}
                                                current={
                                                    form.monthly.days_of_month
                                                }
                                                onSelect={(days_of_month) =>
                                                    update('monthly', {
                                                        ...form.monthly,
                                                        days_of_month,
                                                    })
                                                }
                                            />
                                        </div>
                                        <div className="flex items-center gap-2.5 md:pt-7">
                                            <Switch
                                                id="monthly_first_monday"
                                                checked={
                                                    form.monthly.first_monday
                                                }
                                                onCheckedChange={(
                                                    first_monday,
                                                ) =>
                                                    update('monthly', {
                                                        ...form.monthly,
                                                        first_monday,
                                                    })
                                                }
                                            />
                                            <Label
                                                htmlFor="monthly_first_monday"
                                                className="font-normal"
                                            >
                                                {t('Also on the first Monday')}
                                            </Label>
                                        </div>
                                    </div>
                                </RuleRow>

                                <RuleRow
                                    type="annually"
                                    title={t('Annually')}
                                    summary={formatAnnualSummary(form)}
                                    enabled={form.annually.enabled}
                                    onToggle={(enabled) =>
                                        update('annually', {
                                            ...form.annually,
                                            enabled,
                                        })
                                    }
                                >
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 md:max-w-md">
                                        <div className="space-y-2">
                                            <Label htmlFor="annual_day">
                                                {t('Day')}
                                            </Label>
                                            <Input
                                                id="annual_day"
                                                type="number"
                                                min={1}
                                                max={31}
                                                className="h-11 w-full text-base sm:h-10 sm:text-sm"
                                                value={form.annually.day}
                                                onChange={(e) =>
                                                    update('annually', {
                                                        ...form.annually,
                                                        day: Math.min(
                                                            31,
                                                            Math.max(
                                                                1,
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ) || 1,
                                                            ),
                                                        ),
                                                    })
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="annual_month">
                                                {t('Month')}
                                            </Label>
                                            <select
                                                id="annual_month"
                                                className="border-input bg-background ring-offset-background focus-visible:ring-ring h-11 w-full rounded-md border px-3 text-base focus-visible:ring-2 focus-visible:outline-none sm:h-10 sm:text-sm"
                                                value={form.annually.month}
                                                onChange={(e) =>
                                                    update('annually', {
                                                        ...form.annually,
                                                        month: Number(
                                                            e.target.value,
                                                        ),
                                                    })
                                                }
                                            >
                                                {MONTHS.map((month, index) => (
                                                    <option
                                                        key={month}
                                                        value={index + 1}
                                                    >
                                                        {t(month)}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    </div>
                                </RuleRow>
                            </CardContent>
                        </Card>

                        {/* 4. Grouped Card B: Deadline-based */}
                        <Card className="gap-0 overflow-hidden py-0">
                            <CardHeader className="border-b px-4 py-4 sm:px-6 sm:py-5">
                                <CardTitle className="text-base font-semibold">
                                    {t('Deadline-based reminders')}
                                </CardTitle>
                                <CardDescription>
                                    {t(
                                        'Triggered relative to each task due date and start date.',
                                    )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="divide-border divide-y p-0">
                                {(['project', 'incidental'] as const).map(
                                    (type) => (
                                        <RuleRow
                                            key={type}
                                            type={type}
                                            title={t(
                                                type === 'project'
                                                    ? 'Project'
                                                    : 'Incidental',
                                            )}
                                            summary={formatDeadlineSummary(
                                                form[type],
                                            )}
                                            enabled={form[type].enabled}
                                            onToggle={(enabled) =>
                                                update(type, {
                                                    ...form[type],
                                                    enabled,
                                                })
                                            }
                                        >
                                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                                <div className="min-w-0 space-y-2">
                                                    <Label
                                                        htmlFor={`${type}_days`}
                                                    >
                                                        {t(
                                                            'Days before due date',
                                                        )}
                                                    </Label>
                                                    <NumberListInput
                                                        id={`${type}_days`}
                                                        value={
                                                            form[type]
                                                                .days_before_due
                                                        }
                                                        min={0}
                                                        max={365}
                                                        placeholder="7, 3"
                                                        onChange={(
                                                            days_before_due,
                                                        ) =>
                                                            update(type, {
                                                                ...form[type],
                                                                days_before_due,
                                                            })
                                                        }
                                                    />
                                                    <PresetChips
                                                        presets={
                                                            DEADLINE_PRESETS[
                                                                type
                                                            ]
                                                        }
                                                        current={
                                                            form[type]
                                                                .days_before_due
                                                        }
                                                        onSelect={(
                                                            days_before_due,
                                                        ) =>
                                                            update(type, {
                                                                ...form[type],
                                                                days_before_due,
                                                            })
                                                        }
                                                    />
                                                    <p className="text-muted-foreground text-xs">
                                                        {t(
                                                            '0 = on the due date itself. Project owners also get these reminders before the project end date.',
                                                        )}
                                                    </p>
                                                </div>
                                                <div className="flex items-center gap-2.5 md:pt-7">
                                                    <Switch
                                                        id={`${type}_start`}
                                                        checked={
                                                            form[type]
                                                                .on_start_date
                                                        }
                                                        onCheckedChange={(
                                                            on_start_date,
                                                        ) =>
                                                            update(type, {
                                                                ...form[type],
                                                                on_start_date,
                                                            })
                                                        }
                                                    />
                                                    <Label
                                                        htmlFor={`${type}_start`}
                                                        className="font-normal"
                                                    >
                                                        {t(
                                                            'Remind on the start date',
                                                        )}
                                                    </Label>
                                                </div>
                                            </div>
                                        </RuleRow>
                                    ),
                                )}
                            </CardContent>
                        </Card>

                        {/* 5. Sticky Save Action Bar */}
                        <div
                            className={cn(
                                'bg-card sticky bottom-3 z-20 flex flex-col gap-3 rounded-xl border px-4 py-3.5 sm:bottom-4 sm:flex-row sm:items-center sm:justify-between sm:px-5',
                                isDirty
                                    ? 'border-foreground/25 shadow-md'
                                    : 'border-border shadow-xs',
                            )}
                        >
                            <div className="text-muted-foreground flex items-center gap-2 text-sm">
                                <span
                                    className={cn(
                                        'h-2 w-2 shrink-0 rounded-full',
                                        isDirty
                                            ? 'bg-amber-500'
                                            : 'bg-emerald-600 dark:bg-emerald-500',
                                    )}
                                    aria-hidden="true"
                                />
                                <span>
                                    {isDirty
                                        ? t('Unsaved changes')
                                        : t('All changes saved')}
                                </span>
                            </div>

                            <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                                {isDirty && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        disabled={busy}
                                        onClick={() => setForm(data.data)}
                                        className="min-h-11 w-full sm:min-h-9 sm:w-auto"
                                    >
                                        {t('Discard')}
                                    </Button>
                                )}

                                {data.can_manage_defaults && (
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        onClick={() => saveDefault.mutate(form)}
                                        disabled={busy}
                                        title={t(
                                            'Applies to every user who has not set a personal schedule.',
                                        )}
                                        className="min-h-11 w-full sm:min-h-9 sm:w-auto"
                                    >
                                        <Building2 className="h-4 w-4" />
                                        {t('Save as organization default')}
                                    </Button>
                                )}

                                <Button
                                    type="button"
                                    onClick={() => save.mutate(form)}
                                    disabled={busy}
                                    className="min-h-11 w-full sm:min-h-9 sm:w-auto"
                                >
                                    {save.isPending ? (
                                        <Loader2 className="h-4 w-4 animate-spin" />
                                    ) : (
                                        <Save className="h-4 w-4" />
                                    )}
                                    {t('Save my schedule')}
                                </Button>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

ReminderSettingsPage.layout = {
    breadcrumbs: [
        {
            title: 'Reminder settings',
            href: '/settings/reminders',
        },
    ],
};
