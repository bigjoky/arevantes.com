import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Empty, Panel, date } from '@/components/billing/workspace';
import { PageHeader, PageShell, PageTabs } from '@/components/page-shell';
import { Input } from '@/components/ui/input';

type RouteUsage = {
    route: string;
    method: string;
    uri: string | null;
    module: string;
    kind: 'screen' | 'action';
    hits: number;
    users: number;
    activeDays: number;
    lastDay: string;
    roles: string[];
};
type Unused = {
    route: string;
    uri: string;
    module: string;
    kind: 'screen' | 'action';
};
type ModuleUsage = {
    module: string;
    hits: number;
    screensUsed: number;
    actionsUsed: number;
    unused: number;
};
type Census = {
    group: string;
    items: { label: string; value: number | null; note?: string }[];
}[];
type Props = {
    report: {
        since: string | null;
        until: string;
        days: number;
        routes: RouteUsage[];
        unused: Unused[];
        modules: ModuleUsage[];
    };
    census: Census;
    recording: boolean;
    retentionDays: number;
};

const kindLabel = { screen: 'Pantalla', action: 'Acción' } as const;

export default function PlatformUsage({
    report,
    census,
    recording,
    retentionDays,
}: Props) {
    const [filter, setFilter] = useState('');
    const match = (value: string) =>
        value.toLowerCase().includes(filter.trim().toLowerCase());
    const routes = report.routes.filter(
        (r) => match(r.route) || match(r.uri ?? '') || match(r.module),
    );
    const unused = report.unused.filter(
        (r) => match(r.route) || match(r.uri) || match(r.module),
    );

    return (
        <>
            <Head title="Uso de la plataforma" />
            <PageShell mode="full">
                <PageHeader
                    title="Uso de la plataforma"
                    description={
                        report.since
                            ? `Registrado desde el ${date(report.since)}. Se muestran los últimos ${report.days} días.`
                            : 'Todavía no hay uso registrado. Los datos aparecen a medida que el equipo trabaja.'
                    }
                />
                {!recording && (
                    <p role="alert" className="text-destructive">
                        El registro de uso está desactivado
                        (PLATFORM_USAGE_ENABLED).
                    </p>
                )}
                <PageTabs>
                    {[7, 30, 90, 180].map((d) => (
                        <Link
                            key={d}
                            href={`/admin/usage?days=${d}`}
                            className={report.days === d ? 'active' : ''}
                        >
                            {d} días
                        </Link>
                    ))}
                </PageTabs>
                <p className="text-sm text-muted-foreground">
                    Solo se guarda, por día, el nombre de la pantalla o acción,
                    quién la usó y cuántas veces. No se guardan direcciones,
                    datos introducidos ni horas. Los registros se borran a los{' '}
                    {retentionDays} días.
                </p>

                <Panel title="Resumen por módulo">
                    {report.modules.length ? (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-left">
                                    <th>Módulo</th>
                                    <th>Usos</th>
                                    <th>Pantallas usadas</th>
                                    <th>Acciones usadas</th>
                                    <th>Sin ningún uso</th>
                                </tr>
                            </thead>
                            <tbody>
                                {report.modules.map((m) => (
                                    <tr key={m.module}>
                                        <td>{m.module}</td>
                                        <td>{m.hits}</td>
                                        <td>{m.screensUsed}</td>
                                        <td>{m.actionsUsed}</td>
                                        <td>{m.unused}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    ) : (
                        <Empty>No hay datos en este periodo.</Empty>
                    )}
                </Panel>

                <label className="grid max-w-sm gap-1 text-sm">
                    Filtrar por módulo, pantalla o ruta
                    <Input
                        value={filter}
                        onChange={(e) => setFilter(e.target.value)}
                        placeholder="Por ejemplo: inventory"
                    />
                </label>

                <Panel title={`Pantallas y acciones usadas (${routes.length})`}>
                    {routes.length ? (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-left">
                                    <th>Tipo</th>
                                    <th>Ruta</th>
                                    <th>Usos</th>
                                    <th>Personas</th>
                                    <th>Días con uso</th>
                                    <th>Último uso</th>
                                    <th>Perfiles</th>
                                </tr>
                            </thead>
                            <tbody>
                                {routes.map((r) => (
                                    <tr key={`${r.route}-${r.method}`}>
                                        <td>{kindLabel[r.kind]}</td>
                                        <td>
                                            <span className="font-medium">
                                                /{r.uri ?? r.route}
                                            </span>
                                            <br />
                                            <span className="text-xs text-muted-foreground">
                                                {r.method} · {r.route}
                                            </span>
                                        </td>
                                        <td>{r.hits}</td>
                                        <td>{r.users}</td>
                                        <td>{r.activeDays}</td>
                                        <td>{date(r.lastDay)}</td>
                                        <td>{r.roles.join(', ') || '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    ) : (
                        <Empty>No hay uso registrado para este filtro.</Empty>
                    )}
                </Panel>

                <Panel
                    title={`Sin ningún uso en ${report.days} días (${unused.length})`}
                >
                    <p className="mb-3 text-sm text-muted-foreground">
                        Candidatas a revisión. Que no se usen en este periodo no
                        basta para retirarlas: algunas son de cierre anual o de
                        uso ocasional.
                    </p>
                    {unused.length ? (
                        <ul className="grid gap-1 text-sm sm:grid-cols-2">
                            {unused.map((r) => (
                                <li key={r.route}>
                                    {kindLabel[r.kind]} · /{r.uri}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <Empty>Todo se ha usado al menos una vez.</Empty>
                    )}
                </Panel>

                <Panel title="Recuento de datos para el rediseño">
                    <div className="grid gap-6 lg:grid-cols-2">
                        {census.map((g) => (
                            <section key={g.group}>
                                <h3 className="mb-2 font-semibold">
                                    {g.group}
                                </h3>
                                <dl className="grid gap-1 text-sm">
                                    {g.items.map((item) => (
                                        <div
                                            key={item.label}
                                            className="flex justify-between gap-4 border-b py-1"
                                        >
                                            <dt>
                                                {item.label}
                                                {item.note && (
                                                    <span className="block text-xs text-muted-foreground">
                                                        {item.note}
                                                    </span>
                                                )}
                                            </dt>
                                            <dd className="font-medium tabular-nums">
                                                {item.value ?? 'No disponible'}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </section>
                        ))}
                    </div>
                </Panel>
            </PageShell>
        </>
    );
}
