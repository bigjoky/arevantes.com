import { Link } from '@inertiajs/react';
import { base, money } from './form';
import type { Options } from './form';
type Group = {
    key: string;
    count: number;
    incoming: number;
    outgoing: number;
    pending: number;
    reconciled: number;
};
export type AdvancedData = {
    accounting: { key: string; count: number; amount: number }[];
    nature: Group[];
    installations: Group[];
    thirdParties: Group[];
    age: { key: string; count: number; amount: number }[];
    commission: {
        count: number;
        amount: number;
        pendingCount: number;
        pendingAmount: number;
        documented: number;
        differences: number;
        unreconciled: number;
        byCommercial: Group[];
        byInstallation: Group[];
    };
};
function Breakdown({
    title,
    rows,
    label,
    href,
}: {
    title: string;
    rows: Group[];
    label: (key: string) => string;
    href: (key: string) => string;
}) {
    return (
        <section className="min-w-0 rounded-xl border bg-card p-5 text-card-foreground">
            <h2 className="font-semibold">{title}</h2>
            {rows.map((g) => (
                <Link
                    key={g.key}
                    href={href(g.key)}
                    className="mt-4 block rounded-lg border p-3 text-sm hover:bg-muted"
                >
                    <strong className="break-words">{label(g.key)}</strong>
                    <p>
                        {g.count} operaciones · entradas {money(g.incoming)} ·
                        salidas {money(g.outgoing)}
                    </p>
                    <p>
                        Volumen sin regularización acreditada {money(g.pending)}{' '}
                        · conciliadas {g.reconciled}/{g.count}
                    </p>
                </Link>
            ))}
            {!rows.length && (
                <p className="mt-3 text-sm text-muted-foreground">
                    Sin operaciones en este intervalo.
                </p>
            )}
        </section>
    );
}
export default function Advanced({
    data,
    filters,
    options,
}: {
    data: AdvancedData;
    filters: Record<string, string>;
    options: Options;
}) {
    const url = (patch: Record<string, string>) =>
        `${base}?${new URLSearchParams({ ...filters, ...patch })}#listado`;
    const commercial = (key: string) =>
        options.commercials.find((c) => String(c.id) === key)?.name ||
        'Sin comercial';
    const installation = (key: string) =>
        options.installations.find((i) => String(i.id) === key)
            ?.project_reference || 'Sin instalación';
    const c = data.commission;

    return (
        <>
            <section className="space-y-4">
                <h2 className="text-xl font-semibold">
                    Estadísticas privadas · desgloses
                </h2>
                <p className="text-sm text-muted-foreground">
                    Intervalo y filtros actuales. Volúmenes de operaciones
                    registradas en EUR; conciliación y regularización no
                    equivalen por sí solas a contabilización oficial. Cada
                    desglose abre sus movimientos.
                </p>
                <div className="grid gap-3 sm:grid-cols-2">
                    {data.accounting.map((g) => (
                        <Link
                            key={g.key}
                            href={url({ bucket: g.key })}
                            className="rounded-xl border bg-card p-4 text-card-foreground"
                        >
                            <p>
                                {g.key === 'posted_reference'
                                    ? 'Con asiento vigente vinculado'
                                    : 'Sin asiento vigente verificado'}
                            </p>
                            <strong>
                                {g.count} operaciones · volumen{' '}
                                {money(g.amount)}
                            </strong>
                            <p className="text-xs text-muted-foreground">
                                Volumen registrado, no suma de saldos contables.
                                La referencia a un asiento no prueba
                                regularización fiscal.
                            </p>
                        </Link>
                    ))}
                </div>
                <div className="grid gap-4 lg:grid-cols-3">
                    <Breakdown
                        title="Naturaleza económica"
                        rows={data.nature}
                        label={(k) => options.natures[k] ?? 'Sin clasificar'}
                        href={(k) => url({ economic_nature: k, bucket: '' })}
                    />
                    <Breakdown
                        title="Por instalación"
                        rows={data.installations}
                        label={installation}
                        href={(k) => url({ installation_id: k, bucket: '' })}
                    />
                    <Breakdown
                        title="Por tercero"
                        rows={data.thirdParties}
                        label={(k) => k}
                        href={(k) => url({ third_party: k, bucket: '' })}
                    />
                </div>
                <div className="rounded-xl border p-5">
                    <h3 className="font-semibold">
                        Antigüedad de pendientes · desde registro
                    </h3>
                    <div className="mt-4 grid gap-3 sm:grid-cols-3">
                        {data.age.map((a) => (
                            <Link
                                key={a.key}
                                className="rounded-lg border p-4"
                                href={url({
                                    age_band: a.key,
                                    bucket: 'pending',
                                })}
                            >
                                <strong>{a.key} días</strong>
                                <p>
                                    {a.count} operaciones · {money(a.amount)}
                                </p>
                            </Link>
                        ))}
                    </div>
                </div>
            </section>
            {options.canCommissions && (
                <section id="comisiones" className="scroll-mt-20 space-y-4">
                    <div className="flex flex-wrap justify-between gap-3">
                        <h2 className="text-xl font-semibold">
                            Comisiones comerciales
                        </h2>
                        <Link
                            className="underline"
                            href={url({
                                economic_nature: 'commercial_commission',
                                bucket: '',
                            })}
                        >
                            Consultar desembolsos
                        </Link>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Únicamente importes registrados. Las simulaciones se
                        muestran en ficha como referencias y no se suman como
                        pagos. Sin evidencia suficiente, la operación permanece
                        pendiente.
                    </p>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {[
                            [
                                'Registradas',
                                `${c.count} · ${money(c.amount)}`,
                                '',
                            ],
                            [
                                'Pendientes de revisión',
                                `${c.pendingCount} · ${money(c.pendingAmount)}`,
                                'commission_pending',
                            ],
                            [
                                'Pagos documentados',
                                String(c.documented),
                                'commission_documented',
                            ],
                            [
                                'Diferencias frente a simulación',
                                String(c.differences),
                                'commission_differences',
                            ],
                            [
                                'Pendientes de conciliación',
                                String(c.unreconciled),
                                'commission_unreconciled',
                            ],
                        ].map(([label, value, bucket]) => (
                            <Link
                                key={label}
                                href={url({
                                    economic_nature: 'commercial_commission',
                                    bucket,
                                })}
                                className="rounded-xl border bg-card p-4 text-card-foreground"
                            >
                                <p className="text-sm text-muted-foreground">
                                    {label}
                                </p>
                                <strong className="text-xl">{value}</strong>
                            </Link>
                        ))}
                    </div>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Breakdown
                            title="Importes por comercial"
                            rows={c.byCommercial}
                            label={commercial}
                            href={(k) =>
                                url({
                                    economic_nature: 'commercial_commission',
                                    commercial_user_id: k,
                                    bucket: '',
                                })
                            }
                        />
                        <Breakdown
                            title="Comisiones por instalación"
                            rows={c.byInstallation}
                            label={installation}
                            href={(k) =>
                                url({
                                    economic_nature: 'commercial_commission',
                                    installation_id: k,
                                    bucket: '',
                                })
                            }
                        />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Para evolución mensual, medios y progreso específicos,
                        pulsa «Consultar desembolsos»: todos los gráficos
                        superiores respetarán el filtro de comisiones.
                    </p>
                </section>
            )}
        </>
    );
}
