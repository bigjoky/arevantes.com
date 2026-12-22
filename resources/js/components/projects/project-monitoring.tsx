import { Form } from '@inertiajs/react';
import { lazy, Suspense } from 'react';
import type { MonitoringPoint } from '@/components/installations/monitoring-chart';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/use-locale';

const MonitoringChart = lazy(
    () => import('@/components/installations/monitoring-chart'),
);

export type Monitoring = {
    stations: {
        provider: string;
        code: string;
        name: string | null;
        status: string | null;
        message: string | null;
        current_power_kw: string | null;
        today_energy_kwh: string | null;
        synced_at: string | null;
    }[];
    history: MonitoringPoint[];
    alerts: {
        id: number;
        provider: string;
        status: string;
        message: string;
        occurrences: number;
        resolved_at: string | null;
    }[];
};
const providers: Record<string, string> = {
    deye: 'Deye Cloud',
    huawei: 'Huawei FusionSolar',
};
const states: Record<string, string> = {
    healthy: 'Correcto',
    warning: 'Con avisos',
    fault: 'Avería',
    offline: 'Sin conexión',
    disconnected: 'Sin conexión',
};
const state = (value: string | null) =>
    value ? states[value] || value : 'Sin datos';
const dateLocales = { es: 'es-ES', en: 'en-GB' };
const normalMessage = 'Installation operating normally.';

export default function ProjectMonitoring({
    projectId,
    monitoring,
    canSync,
}: {
    projectId: number;
    monitoring: Monitoring;
    canSync: boolean;
}) {
    const { locale } = useLocale();
    const { stations, history, alerts } = monitoring;
    const amount = (value: string | null) =>
        value === null
            ? '—'
            : new Intl.NumberFormat(dateLocales[locale], {
                  maximumFractionDigits: 2,
              }).format(Number(value));

    if (!stations.length && !alerts.length) {
        return null;
    }

    return (
        <section className="projects-panel">
            <h2>Monitorización</h2>
            {stations.map((station) => (
                <article key={station.provider} className="grid gap-3">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h3>{providers[station.provider]}</h3>
                            <p className="text-sm break-words text-muted-foreground">
                                {[station.name, station.code]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        {canSync && (
                            <Form
                                action={`/installations/${projectId}/${station.provider}/sync`}
                                method="post"
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Sincronizar ahora
                                    </Button>
                                )}
                            </Form>
                        )}
                    </div>
                    <dl className="projects-costs">
                        <div>
                            <dt>Estado</dt>
                            <dd>{state(station.status)}</dd>
                        </div>
                        <div>
                            <dt>Potencia actual (kW)</dt>
                            <dd>{amount(station.current_power_kw)}</dd>
                        </div>
                        <div>
                            <dt>Energía de hoy (kWh)</dt>
                            <dd>{amount(station.today_energy_kwh)}</dd>
                        </div>
                        <div>
                            <dt>Última sincronización</dt>
                            <dd>
                                {station.synced_at
                                    ? new Intl.DateTimeFormat(
                                          dateLocales[locale],
                                          {
                                              dateStyle: 'short',
                                              timeStyle: 'short',
                                              timeZone: 'Europe/Madrid',
                                          },
                                      ).format(new Date(station.synced_at))
                                    : '—'}
                            </dd>
                        </div>
                    </dl>
                    {station.message && station.message !== normalMessage && (
                        <p className="text-sm">{station.message}</p>
                    )}
                </article>
            ))}
            {stations.length > 0 && (
                <>
                    <h3>Historial de producción</h3>
                    <Suspense fallback={<Skeleton className="h-72 w-full" />}>
                        <MonitoringChart points={history} />
                    </Suspense>
                </>
            )}
            {alerts.length > 0 && <h3>Avisos de monitorización</h3>}
            {alerts.map((alert) => (
                <article key={alert.id} className="projects-event">
                    <strong>
                        {providers[alert.provider] || alert.provider} ·{' '}
                        {state(alert.status)}
                    </strong>
                    <span>{alert.message}</span>
                    <small>
                        {alert.resolved_at
                            ? 'Resuelto'
                            : `Abierto · ${alert.occurrences} comprobaciones`}
                    </small>
                </article>
            ))}
        </section>
    );
}
