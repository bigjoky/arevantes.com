import { Head, Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import Advanced from './advanced';
import type { AdvancedData } from './advanced';
import { Statistics } from './cases/shared';
import type { CaseStats } from './cases/shared';
import { base, money } from './form';
import type { Movement, Options } from './form';
export default function Index(
    p: Options & {
        cases: CaseStats | null;
        advanced: AdvancedData;
        dashboard: {
            counts: Record<string, number>;
            stages: {
                key: string;
                label: string;
                count: number;
                total: number;
                percent: number;
            }[];
            monthly: { month: string; incoming: number; outgoing: number }[];
            methods: {
                key: string;
                count: number;
                incoming: number;
                outgoing: number;
            }[];
            states: Record<string, number>;
            oldestDays: number;
            averageDays: number | null;
            reconciliationSample: number;
            installations: { id: string; count: number; amount: number }[];
        };
        filters: Record<string, string>;
        summary: {
            incoming: string;
            outgoing: string;
            pending: string;
            count: number;
            regularized: string;
        };
        rows: {
            data: Movement[];
            links: { url: string | null; label: string; active: boolean }[];
        };
    },
) {
    const monthlyMaximum = Math.max(
        1,
        ...p.dashboard.monthly.map(
            (m) => Number(m.incoming) + Number(m.outgoing),
        ),
    );

    return (
        <>
            <Head title="Control y Regularización" />
            <div className="min-w-0 space-y-6 bg-background p-4 text-foreground md:p-8">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Control y Regularización
                        </h1>
                        <p className="text-muted-foreground">
                            Beta 0.4 · Registro privado de revisión · EUR
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={`${base}/create`}>
                            Registrar movimiento
                        </Link>
                    </Button>
                </div>
                <Link className="underline" href={`${base}/cases`}>
                    Expedientes de regularización
                </Link>
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Entradas registradas', money(p.summary.incoming)],
                        ['Salidas registradas', money(p.summary.outgoing)],
                        ['Importe pendiente', money(p.summary.pending)],
                        ['Operaciones pendientes', p.summary.count],
                    ].map(([l, v]) => (
                        <Link
                            className="scroll-mt-20 rounded-xl border bg-card p-5 text-card-foreground"
                            href={`${base}?${new URLSearchParams({ ...p.filters, ...(l === 'Entradas registradas' ? { type: 'in', bucket: '' } : l === 'Salidas registradas' ? { type: 'out', bucket: '' } : { bucket: 'pending' }) })}#listado`}
                            key={l}
                        >
                            <p className="text-sm text-muted-foreground">{l}</p>
                            <p className="mt-2 text-2xl font-semibold">{v}</p>
                        </Link>
                    ))}
                </div>
                <p className="text-sm text-muted-foreground">
                    Las entradas y salidas incluyen regularizados y excluyen
                    descartados. Pendientes excluye descartados y
                    regularizaciones acreditadas. Regularizados:{' '}
                    {money(p.summary.regularized)}. Estas cifras no se suman a
                    los saldos oficiales ni acreditan por sí mismas conciliación
                    o contabilización.
                </p>
                {p.cases && (
                    <Statistics
                        data={p.cases}
                        filters={Object.fromEntries(
                            Object.entries(p.filters).filter(([k]) =>
                                ['from', 'to', 'installation_id'].includes(k),
                            ),
                        )}
                        states={{
                            open: 'Abiertos',
                            analysis: 'En análisis',
                            proposed: 'Propuestas pendientes de aprobación',
                            approved: 'Aprobados',
                            pending_execution: 'Pendientes de ejecución',
                            regularized: 'Regularizados',
                            closed_no_adjustment: 'Cerrados sin ajuste',
                        }}
                        kinds={{
                            income: 'Ingresos',
                            purchases: 'Compras',
                            expenses: 'Gastos',
                            treasury: 'Tesorería',
                            commercial_commission: 'Comisiones',
                            other: 'Otra incidencia',
                        }}
                    />
                )}
                <div className="flex flex-wrap gap-4">
                    <a className="underline" href="#listado">
                        Listado y bandeja
                    </a>
                    {p.canCommissions && (
                        <a className="underline" href="#comisiones">
                            Comisiones comerciales
                        </a>
                    )}
                    <a className="underline" href="#progreso">
                        Progreso del flujo
                    </a>
                </div>
                <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {Object.entries(p.dashboard.counts).map(([key, count]) => (
                        <Link
                            key={key}
                            href={`${base}?${new URLSearchParams({ ...p.filters, bucket: key })}`}
                            className="rounded-xl border bg-card p-4 text-card-foreground"
                        >
                            <p className="text-sm text-muted-foreground">
                                {
                                    (
                                        {
                                            documentation:
                                                'Documentación insuficiente',
                                            reconciliation:
                                                'Pendientes de conciliación',
                                            discrepancy:
                                                'Discrepancias documentales',
                                            reconciled:
                                                'Operaciones conciliadas',
                                            duplicates: 'Posibles duplicados',
                                            accounting:
                                                'Revisión contable/fiscal',
                                            regularized:
                                                'Regularización acreditada',
                                        } as Record<string, string>
                                    )[key]
                                }
                            </p>
                            <strong className="text-2xl">{count}</strong>
                        </Link>
                    ))}
                    <Link
                        href={`${base}?${new URLSearchParams({ ...p.filters, bucket: 'pending' })}#listado`}
                        className="rounded-xl border p-4"
                    >
                        Mayor antigüedad pendiente
                        <strong className="block text-2xl">
                            {p.dashboard.oldestDays} días
                        </strong>
                        <small>Desde registro, hasta hoy</small>
                    </Link>
                    <Link
                        href={`${base}?${new URLSearchParams({ ...p.filters, bucket: 'reconciled' })}#listado`}
                        className="rounded-xl border p-4"
                    >
                        Registro → conciliación
                        <strong className="block text-2xl">
                            {p.dashboard.averageDays === null
                                ? 'Sin evidencia'
                                : `${p.dashboard.averageDays} días`}
                        </strong>
                        <small>
                            Media · {p.dashboard.reconciliationSample}{' '}
                            operaciones verificadas
                        </small>
                    </Link>
                </section>
                <section
                    id="progreso"
                    className="scroll-mt-20 rounded-xl border bg-card p-5 text-card-foreground"
                >
                    <h2 className="mb-4 text-lg font-semibold">
                        Progreso acreditado
                    </h2>
                    <p className="mb-4 text-sm text-muted-foreground">
                        Denominador: operaciones del periodo y filtros,
                        excluidos descartados. Cada etapa requiere evidencia
                        vigente; las etapas no se suman.
                    </p>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                        {p.dashboard.stages.map((stage) => (
                            <Link
                                key={stage.key}
                                href={`${base}?${new URLSearchParams({ ...p.filters, bucket: stage.key })}`}
                                className="rounded-lg border p-3"
                            >
                                <p>{stage.label}</p>
                                <strong>
                                    {stage.percent}% · {stage.count}/
                                    {stage.total}
                                </strong>
                                <div className="mt-3 h-2 rounded bg-muted">
                                    <div
                                        className="h-2 rounded bg-primary"
                                        style={{ width: `${stage.percent}%` }}
                                    />
                                </div>
                            </Link>
                        ))}
                    </div>
                </section>
                <div className="grid gap-5 lg:grid-cols-2">
                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">
                            Evolución mensual · importes registrados
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            Entradas / salidas en EUR. No es un saldo oficial.
                        </p>
                        {p.dashboard.monthly.map((m) => (
                            <Link
                                key={m.month}
                                className="mt-4 block"
                                href={`${base}?${new URLSearchParams({ ...p.filters, month: m.month, bucket: '' })}#listado`}
                            >
                                <p className="text-sm">
                                    {m.month} · Entrada {money(m.incoming)} /
                                    Salida {money(m.outgoing)}
                                </p>
                                <div className="mt-1 flex h-3 overflow-hidden rounded bg-muted">
                                    <div
                                        className="bg-primary"
                                        style={{
                                            width: `${(100 * m.incoming) / monthlyMaximum}%`,
                                        }}
                                    />
                                    <div
                                        className="bg-amber-500"
                                        style={{
                                            width: `${(100 * m.outgoing) / monthlyMaximum}%`,
                                        }}
                                    />
                                </div>
                            </Link>
                        ))}
                        {!p.dashboard.monthly.length && <p>Sin movimientos.</p>}
                    </section>
                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">Medios de pago</h2>
                        {p.dashboard.methods.map((m) => (
                            <Link
                                key={m.key}
                                href={`${base}?${new URLSearchParams({ ...p.filters, method: m.key, bucket: '' })}#listado`}
                                className="mt-3 block text-sm"
                            >
                                {
                                    (
                                        {
                                            cash: 'Efectivo',
                                            transfer: 'Transferencia',
                                            card: 'Tarjeta',
                                            other: 'Otro',
                                        } as Record<string, string>
                                    )[m.key]
                                }{' '}
                                · {m.count} operaciones
                                <br />
                                Entradas {money(m.incoming)} · Salidas{' '}
                                {money(m.outgoing)}
                            </Link>
                        ))}
                    </section>
                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">
                            Operaciones por estado
                        </h2>
                        {Object.entries(p.dashboard.states).map(([key, n]) => (
                            <Link
                                key={key}
                                className="mt-2 block text-sm underline"
                                href={`${base}?${new URLSearchParams({ ...p.filters, status: key, bucket: '' })}#listado`}
                            >
                                {p.states[key]} · {n}
                            </Link>
                        ))}
                    </section>
                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">
                            Instalaciones con pendientes
                        </h2>
                        {p.dashboard.installations.map((i) => (
                            <Link
                                key={i.id}
                                className="mt-3 block text-sm underline"
                                href={`${base}?${new URLSearchParams({ ...p.filters, installation_id: i.id, bucket: 'pending' })}`}
                            >
                                {p.installations.find(
                                    (x) => String(x.id) === String(i.id),
                                )?.project_reference || 'Sin instalación'}{' '}
                                · {i.count} · Volumen pendiente{' '}
                                {money(i.amount)}
                            </Link>
                        ))}
                    </section>
                </div>
                <Advanced data={p.advanced} filters={p.filters} options={p} />
                <h2 id="listado" className="scroll-mt-20 text-xl font-semibold">
                    Bandeja y últimos movimientos
                </h2>
                <form
                    key={JSON.stringify(p.filters)}
                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(
                            base,
                            Object.fromEntries(
                                new FormData(e.currentTarget).entries(),
                            ),
                        );
                    }}
                >
                    {['from', 'to'].map((k, i) => (
                        <label key={k} className="min-w-0">
                            {i ? 'Hasta' : 'Desde'}
                            <input
                                className="block w-full rounded border p-2"
                                type="date"
                                name={k}
                                defaultValue={p.filters[k] ?? ''}
                            />
                        </label>
                    ))}
                    {Object.entries({
                        economic_nature: {
                            '': 'Todas las naturalezas',
                            ...Object.fromEntries(
                                Object.entries(p.natures).filter(
                                    ([k]) =>
                                        k !== 'commercial_commission' ||
                                        p.canCommissions,
                                ),
                            ),
                        },
                        commercial_user_id: {
                            '': 'Todos los comerciales',
                            ...Object.fromEntries(
                                p.commercials.map((c) => [c.id, c.name]),
                            ),
                        },
                        bucket: {
                            posted_reference: 'Con asiento vigente vinculado',
                            unposted_reference:
                                'Sin asiento vigente verificado',
                            '': 'Todos los movimientos',
                            commission_pending:
                                'Comisiones pendientes de revisión',
                            commission_documented: 'Comisiones documentadas',
                            commission_differences: 'Diferencias de comisiones',
                            commission_unreconciled: 'Comisiones sin conciliar',
                            pending: 'Operaciones pendientes',
                            registered: 'Operación registrada',
                            documented: 'Documentación comprobada',
                            reviewed: 'Revisión contable acreditada',
                            accredited: 'Regularización acreditada (etapa)',
                            documentation: 'Documentación insuficiente',
                            reconciliation: 'Pendiente de conciliación',
                            discrepancy: 'Discrepancias',
                            reconciled: 'Operaciones conciliadas',
                            duplicates: 'Posibles duplicados',
                            accounting: 'Revisión contable/fiscal',
                            regularized: 'Regularización acreditada',
                        },
                        installation_id: {
                            '': 'Todas las instalaciones',
                            '0': 'Sin instalación',
                            ...Object.fromEntries(
                                p.installations.map((i) => [
                                    i.id,
                                    `#${i.id} ${i.project_reference ?? ''}`,
                                ]),
                            ),
                        },
                        type: {
                            '': 'Todos los tipos',
                            in: 'Entrada',
                            out: 'Salida',
                        },
                        status: { '': 'Todos los estados', ...p.states },
                        method: {
                            '': 'Todos los medios',
                            cash: 'Efectivo',
                            transfer: 'Transferencia',
                            card: 'Tarjeta',
                            other: 'Otro',
                        },
                    }).map(([k, options]) => (
                        <label key={k} className="min-w-0">
                            <span className="sr-only">
                                {
                                    (
                                        {
                                            economic_nature:
                                                'Naturaleza económica',
                                            commercial_user_id: 'Comercial',
                                            bucket: 'Bandeja',
                                            installation_id: 'Instalación',
                                            type: 'Tipo',
                                            status: 'Estado',
                                            method: 'Medio de pago',
                                        } as Record<string, string>
                                    )[k]
                                }
                            </span>
                            <select
                                className="w-full max-w-full min-w-0 rounded border bg-background p-2"
                                name={k}
                                defaultValue={p.filters[k] ?? ''}
                            >
                                {Object.entries(options).map(([v, l]) => (
                                    <option key={v} value={v}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                        </label>
                    ))}
                    <label className="min-w-0">
                        Tercero
                        <input
                            className="block w-full rounded border p-2"
                            name="third_party"
                            defaultValue={p.filters.third_party ?? ''}
                        />
                    </label>
                    <label className="min-w-0">
                        Mes
                        <input
                            className="block w-full rounded border p-2"
                            type="month"
                            name="month"
                            defaultValue={p.filters.month ?? ''}
                        />
                    </label>
                    <label className="min-w-0">
                        Antigüedad
                        <select
                            name="age_band"
                            className="w-full rounded border bg-background p-2"
                            defaultValue={p.filters.age_band ?? ''}
                        >
                            <option value="">Todas</option>
                            <option value="0-30">0–30 días</option>
                            <option value="31-90">31–90 días</option>
                            <option value="91+">91+ días</option>
                        </select>
                    </label>
                    <Button>Filtrar</Button>
                    <Link href={base}>Limpiar filtros</Link>
                </form>
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                {[
                                    'Operación / fecha efectiva',
                                    'Concepto / tercero',
                                    'Tipo / importe',
                                    'Estado',
                                    'Vínculo',
                                ].map((l) => (
                                    <th className="p-4" key={l}>
                                        {l}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {p.rows.data.map((m) => (
                                <tr className="border-t" key={m.id}>
                                    <td className="p-4">
                                        <Link
                                            className="underline"
                                            href={`${base}/${m.id}`}
                                        >
                                            CTRL-{m.id}
                                        </Link>
                                        <p>{m.effective_date.slice(0, 10)}</p>
                                    </td>
                                    <td className="p-4">
                                        {m.concept}
                                        <p className="text-muted-foreground">
                                            {m.third_party}
                                        </p>
                                    </td>
                                    <td className="p-4">
                                        {m.type === 'in' ? 'Entrada' : 'Salida'}
                                        <p>{money(m.amount)}</p>
                                    </td>
                                    <td className="p-4">
                                        {p.states[m.status]}
                                    </td>
                                    <td className="p-4">
                                        {m.linked_type
                                            ? `${({ sale: 'Factura emitida', purchase: 'Factura de proveedor', expense: 'Gasto', receipt: 'Cobro', payment: 'Pago', entry: 'Asiento' } as Record<string, string>)[m.linked_type]} #${m.linked_id}`
                                            : 'Sin vínculo'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!p.rows.data.length && (
                        <p className="p-8 text-muted-foreground">
                            No hay movimientos para estos filtros.
                        </p>
                    )}
                </div>
                <nav className="flex flex-wrap gap-3">
                    {p.rows.links.map((l, i) =>
                        l.url ? (
                            <Link
                                key={i}
                                href={l.url}
                                className={l.active ? 'font-bold' : 'underline'}
                            >
                                {l.label
                                    .replace(/&laquo;/g, '«')
                                    .replace(/&raquo;/g, '»')}
                            </Link>
                        ) : null,
                    )}
                </nav>
            </div>
        </>
    );
}
