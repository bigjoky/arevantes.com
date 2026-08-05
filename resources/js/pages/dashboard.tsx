import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowRight,
    ArrowUpRight,
    CalendarClock,
    Gauge,
    RefreshCw,
    SunMedium,
    Users,
    WifiOff,
} from 'lucide-react';
import { lazy, Suspense, useEffect, useState } from 'react';
import type { ProductionData } from '@/components/dashboard/production-trend';
import type {
    serviceLabels,
    statusLabels,
} from '@/components/installations/installation-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import type { User } from '@/types';

const InstallationMap = lazy(
    () => import('@/components/dashboard/installation-map'),
);
const ProductionTrend = lazy(
    () => import('@/components/dashboard/production-trend'),
);

export type DashboardInstallation = {
    id: number;
    person_id: number | null;
    customer_name: string | null;
    customer_company: string | null;
    service_type: keyof typeof serviceLabels;
    monitoring: {
        provider: 'huawei' | 'deye';
        station_name: string | null;
        status: 'healthy' | 'fault' | 'disconnected' | null;
        current_power_kw: string | null;
        today_energy_kwh: string | null;
        message: string;
        synced_at: string | null;
        is_stale: boolean;
    } | null;
    status: keyof typeof statusLabels;
    project_reference: string | null;
    site_name: string | null;
    site_city: string | null;
    site_locality: string | null;
    site_province_state: string | null;
    site_postal_code: string | null;
    site_country: string | null;
    site_latitude: string | null;
    site_longitude: string | null;
    scheduled_date: string | null;
    system_power_kw: string | null;
    charger_power_kw: string | null;
};

type DashboardProps = {
    installations: DashboardInstallation[];
    dashboardSummary: {
        customers: number;
        total: number;
        active: number;
        attention: number;
        due_today: number;
        overdue: number;
        current_power_kw: number;
        today_energy_kwh: number;
        mapped: number;
    };
    roleFocus: {
        eyebrow: string;
        title: string;
        description: string;
        metrics: Array<{
            label: string;
            value: number;
            detail: string;
            href: string;
            tone: 'default' | 'warning' | 'success';
            format: 'number' | 'currency';
        }>;
        actions: Array<{
            label: string;
            href: string;
        }>;
    };
    production: ProductionData;
    attention: Array<{
        id: number;
        title: string;
        reason: string;
        provider: 'huawei' | 'deye';
        status: 'fault' | 'disconnected' | 'stale' | null;
        synced_at: string | null;
        href: string;
    }>;
    agenda: Array<{
        id: number;
        type: string;
        title: string;
        priority: string;
        when: string | null;
        is_overdue: boolean;
        installation: string | null;
        href: string;
    }>;
    dashboardMeta: {
        generated_at: string;
        refresh_seconds: number;
    };
};

export default function Dashboard({
    installations,
    dashboardSummary,
    roleFocus,
    production,
    attention,
    agenda,
    dashboardMeta,
}: DashboardProps) {
    const { user } = usePage<{ auth: { user: User } }>().props.auth;
    const canManageInstallations = user.role !== 'technician';
    const [refreshing, setRefreshing] = useState(false);
    const [online, setOnline] = useState(
        () => typeof navigator === 'undefined' || navigator.onLine,
    );

    usePoll(
        dashboardMeta.refresh_seconds * 1000,
        () => ({
            only: [
                'installations',
                'dashboardSummary',
                'roleFocus',
                'attention',
                'agenda',
                'dashboardMeta',
            ],
            async: true,
            showProgress: false,
            onStart: () => setRefreshing(true),
            onFinish: () => setRefreshing(false),
        }),
        { mode: 'rest' },
    );

    useEffect(() => {
        const handleOnline = () => setOnline(true);
        const handleOffline = () => setOnline(false);

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);

        return () => {
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
        };
    }, []);

    const refreshDashboard = () => {
        if (refreshing || !online) {
            return;
        }

        router.reload({
            only: [
                'installations',
                'dashboardSummary',
                'roleFocus',
                'production',
                'attention',
                'agenda',
                'dashboardMeta',
            ],
            onStart: () => setRefreshing(true),
            onFinish: () => setRefreshing(false),
        });
    };

    return (
        <>
            <Head title="Centro de control" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            {roleGreeting(user.role)}
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                            Centro de control
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            Lo importante de la operación, actualizado cada
                            minuto.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <div
                            className="flex items-center gap-2 text-xs text-muted-foreground"
                            aria-live="polite"
                        >
                            {online ? (
                                <span
                                    className={`size-2 rounded-full ${refreshing ? 'animate-pulse bg-amber-500' : 'bg-emerald-500'}`}
                                />
                            ) : (
                                <WifiOff className="size-3.5" />
                            )}
                            <span>
                                {!online
                                    ? 'Sin conexión'
                                    : refreshing
                                      ? 'Actualizando…'
                                      : formatFreshness(
                                            dashboardMeta.generated_at,
                                        )}
                            </span>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="size-8"
                            onClick={refreshDashboard}
                            disabled={refreshing || !online}
                            aria-label="Actualizar Dashboard"
                            title="Actualizar ahora"
                        >
                            <RefreshCw
                                className={`size-3.5 ${refreshing ? 'animate-spin' : ''}`}
                            />
                        </Button>
                    </div>
                </header>

                <section
                    aria-label="Resumen operativo"
                    className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6"
                >
                    <MetricCard
                        label="Instalaciones activas"
                        value={dashboardSummary.active}
                        detail={`${dashboardSummary.total} en total`}
                        icon={Activity}
                    />
                    <MetricCard
                        label="Requieren atención"
                        value={dashboardSummary.attention}
                        detail={
                            dashboardSummary.attention
                                ? 'Revisar incidencias'
                                : 'Todo operativo'
                        }
                        icon={AlertTriangle}
                        tone={dashboardSummary.attention ? 'danger' : 'success'}
                    />
                    <MetricCard
                        label="Agenda de hoy"
                        value={dashboardSummary.due_today}
                        detail={
                            dashboardSummary.overdue
                                ? `${dashboardSummary.overdue} vencidas`
                                : 'Sin tareas vencidas'
                        }
                        icon={CalendarClock}
                        tone={dashboardSummary.overdue ? 'warning' : 'default'}
                    />
                    <MetricCard
                        label="Potencia ahora"
                        value={`${formatNumber(dashboardSummary.current_power_kw)} kW`}
                        detail="Monitorización conectada"
                        icon={Gauge}
                    />
                    <MetricCard
                        label="Energía de hoy"
                        value={`${formatNumber(dashboardSummary.today_energy_kwh)} kWh`}
                        detail="Producción acumulada"
                        icon={SunMedium}
                    />
                    <MetricCard
                        label="Clientes"
                        value={dashboardSummary.customers}
                        detail={`${dashboardSummary.mapped} instalaciones ubicadas`}
                        icon={Users}
                    />
                </section>

                <RoleFocus focus={roleFocus} />

                <Suspense
                    fallback={
                        <div className="min-h-96 animate-pulse rounded-xl bg-muted" />
                    }
                >
                    <ProductionTrend production={production} />
                </Suspense>

                <section className="grid gap-4 xl:grid-cols-2">
                    <AttentionPanel items={attention} />
                    <AgendaPanel items={agenda} />
                </section>

                <Suspense
                    fallback={
                        <div className="min-h-[38rem] animate-pulse rounded-xl bg-muted" />
                    }
                >
                    <InstallationMap
                        installations={installations}
                        canManageInstallations={canManageInstallations}
                    />
                </Suspense>
            </div>
        </>
    );
}

function RoleFocus({ focus }: { focus: DashboardProps['roleFocus'] }) {
    return (
        <Card className="gap-0 overflow-hidden py-0 shadow-none">
            <div className="grid xl:grid-cols-[18rem_1fr]">
                <CardHeader className="border-b bg-muted/25 py-5 xl:border-r xl:border-b-0">
                    <p className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                        {focus.eyebrow}
                    </p>
                    <CardTitle className="mt-1 text-lg">
                        {focus.title}
                    </CardTitle>
                    <CardDescription className="mt-1">
                        {focus.description}
                    </CardDescription>
                    <div className="mt-3 flex flex-wrap gap-x-4 gap-y-2">
                        {focus.actions.map((action) => (
                            <Link
                                key={action.href}
                                href={action.href}
                                className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                            >
                                {action.label}
                                <ArrowUpRight className="size-3" />
                            </Link>
                        ))}
                    </div>
                </CardHeader>
                <CardContent className="grid p-0 sm:grid-cols-2 xl:grid-cols-4">
                    {focus.metrics.map((metric) => (
                        <Link
                            key={metric.label}
                            href={metric.href}
                            className="group border-b p-5 last:border-b-0 hover:bg-muted/40 focus-visible:bg-muted/40 focus-visible:outline-none sm:border-r xl:border-b-0 xl:last:border-r-0 sm:[&:nth-last-child(-n+2)]:border-b-0"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <span className="text-xs text-muted-foreground">
                                    {metric.label}
                                </span>
                                <ArrowUpRight className="size-3.5 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100" />
                            </div>
                            <div
                                className={`mt-2 text-2xl font-semibold tracking-tight tabular-nums ${focusTone(metric.tone)}`}
                            >
                                {formatFocusValue(metric.value, metric.format)}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {metric.detail}
                            </p>
                        </Link>
                    ))}
                </CardContent>
            </div>
        </Card>
    );
}

function MetricCard({
    label,
    value,
    detail,
    icon: Icon,
    tone = 'default',
}: {
    label: string;
    value: string | number;
    detail: string;
    icon: typeof Activity;
    tone?: 'default' | 'danger' | 'warning' | 'success';
}) {
    const toneClass = {
        default: 'text-muted-foreground',
        danger: 'text-destructive',
        warning: 'text-amber-600 dark:text-amber-400',
        success: 'text-emerald-600 dark:text-emerald-400',
    }[tone];

    return (
        <Card className="gap-3 py-4 shadow-none">
            <CardHeader className="flex-row items-start justify-between px-4">
                <CardDescription>{label}</CardDescription>
                <Icon className={`size-4 shrink-0 ${toneClass}`} />
            </CardHeader>
            <CardContent className="px-4">
                <div className="text-2xl font-semibold tracking-tight tabular-nums">
                    {value}
                </div>
                <p className={`mt-1 text-xs ${toneClass}`}>{detail}</p>
            </CardContent>
        </Card>
    );
}

function AttentionPanel({ items }: { items: DashboardProps['attention'] }) {
    return (
        <Card className="gap-0 py-0 shadow-none">
            <CardHeader className="border-b py-4">
                <div className="flex items-center justify-between gap-3">
                    <div>
                        <CardTitle className="text-base">
                            Requiere atención
                        </CardTitle>
                        <CardDescription className="mt-1">
                            Incidencias y datos de monitorización atrasados.
                        </CardDescription>
                    </div>
                    {items.length > 0 && (
                        <Badge variant="destructive">{items.length}</Badge>
                    )}
                </div>
            </CardHeader>
            <CardContent className="p-0">
                {items.length ? (
                    <div className="divide-y">
                        {items.map((item) => (
                            <Link
                                key={item.id}
                                href={item.href}
                                className="group flex items-center gap-3 px-5 py-3.5 hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none"
                            >
                                <span
                                    className={`size-2.5 shrink-0 rounded-full ${attentionDot(item.status)}`}
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-medium">
                                        {item.title}
                                    </span>
                                    <span className="mt-0.5 block truncate text-xs text-muted-foreground">
                                        {providerName(item.provider)} ·{' '}
                                        {item.reason}
                                    </span>
                                </span>
                                <ArrowRight className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                            </Link>
                        ))}
                    </div>
                ) : (
                    <div className="flex min-h-48 flex-col items-center justify-center px-6 text-center">
                        <span className="mb-3 grid size-10 place-items-center rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                            <Activity className="size-5" />
                        </span>
                        <p className="text-sm font-medium">
                            Todo funciona correctamente
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            No hay incidencias activas.
                        </p>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function AgendaPanel({ items }: { items: DashboardProps['agenda'] }) {
    return (
        <Card className="gap-0 py-0 shadow-none">
            <CardHeader className="border-b py-4">
                <div className="flex items-center justify-between gap-3">
                    <div>
                        <CardTitle className="text-base">
                            Próximos compromisos
                        </CardTitle>
                        <CardDescription className="mt-1">
                            Tareas vencidas y agenda de los próximos siete días.
                        </CardDescription>
                    </div>
                    <Link
                        href="/operations"
                        className="text-xs font-medium text-primary hover:underline"
                    >
                        Ver agenda
                    </Link>
                </div>
            </CardHeader>
            <CardContent className="p-0">
                {items.length ? (
                    <div className="divide-y">
                        {items.map((item) => (
                            <Link
                                key={item.id}
                                href={item.href}
                                className="group flex items-center gap-3 px-5 py-3.5 hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none"
                            >
                                <span
                                    className={`mt-0.5 size-2.5 shrink-0 rounded-full ${priorityDot(item.priority, item.is_overdue)}`}
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="flex items-center gap-2">
                                        <span className="truncate text-sm font-medium">
                                            {item.title}
                                        </span>
                                        {item.is_overdue && (
                                            <Badge
                                                variant="destructive"
                                                className="shrink-0"
                                            >
                                                Vencida
                                            </Badge>
                                        )}
                                    </span>
                                    <span className="mt-0.5 block truncate text-xs text-muted-foreground">
                                        {formatAgendaDate(item.when)} ·{' '}
                                        {item.installation ||
                                            activityType(item.type)}
                                    </span>
                                </span>
                                <ArrowRight className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                            </Link>
                        ))}
                    </div>
                ) : (
                    <div className="flex min-h-48 flex-col items-center justify-center px-6 text-center">
                        <CalendarClock className="mb-3 size-6 text-muted-foreground" />
                        <p className="text-sm font-medium">
                            No hay compromisos próximos
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Tu agenda está despejada.
                        </p>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function roleGreeting(role: User['role']) {
    return role === 'technician'
        ? 'Tu jornada y las instalaciones asignadas'
        : role === 'commercial'
          ? 'Actividad comercial y estado de las instalaciones'
          : 'Visión general del negocio y la operación';
}

function formatNumber(value: number) {
    return new Intl.NumberFormat('es-ES', {
        maximumFractionDigits: 1,
    }).format(value);
}

function formatFreshness(value: string) {
    const elapsedSeconds = Math.max(
        0,
        Math.floor((Date.now() - new Date(value).getTime()) / 1000),
    );

    if (elapsedSeconds < 60) {
        return 'Actualizado ahora';
    }

    const minutes = Math.floor(elapsedSeconds / 60);

    return `Actualizado hace ${minutes} min`;
}

function formatFocusValue(
    value: number,
    format: DashboardProps['roleFocus']['metrics'][number]['format'],
) {
    return new Intl.NumberFormat('es-ES', {
        style: format === 'currency' ? 'currency' : 'decimal',
        currency: format === 'currency' ? 'EUR' : undefined,
        maximumFractionDigits: format === 'currency' ? 0 : 1,
    }).format(value);
}

function focusTone(
    tone: DashboardProps['roleFocus']['metrics'][number]['tone'],
) {
    return tone === 'warning'
        ? 'text-amber-600 dark:text-amber-400'
        : tone === 'success'
          ? 'text-emerald-600 dark:text-emerald-400'
          : '';
}

function formatAgendaDate(value: string | null) {
    return value
        ? new Intl.DateTimeFormat('es-ES', {
              weekday: 'short',
              day: '2-digit',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
          }).format(new Date(value))
        : 'Sin fecha';
}

function providerName(provider: 'huawei' | 'deye') {
    return provider === 'huawei' ? 'Huawei FusionSolar' : 'Deye Cloud';
}

function activityType(type: string) {
    return (
        {
            task: 'Tarea',
            visit: 'Visita',
            reminder: 'Recordatorio',
            call: 'Llamada',
            email: 'Correo',
            meeting: 'Reunión',
        }[type] ?? type
    );
}

function attentionDot(status: DashboardProps['attention'][number]['status']) {
    return status === 'fault'
        ? 'bg-destructive'
        : status === 'disconnected'
          ? 'bg-zinc-500'
          : 'bg-amber-500';
}

function priorityDot(priority: string, overdue: boolean) {
    if (overdue || priority === 'high') {
        return 'bg-destructive';
    }

    return priority === 'low' ? 'bg-sky-500' : 'bg-amber-500';
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
