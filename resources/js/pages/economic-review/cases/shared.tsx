import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { base, money } from '../form';
export const casesBase = `${base}/cases`;
export const field =
    'w-full min-w-0 rounded-md border bg-background p-2 text-foreground';
export const panel =
    'min-w-0 space-y-4 rounded-xl border bg-card p-5 text-card-foreground';
export type CaseOptions = {
    states: Record<string, string>;
    kinds: Record<string, string>;
    actions: Record<string, string>;
    owners: { id: number; name: string }[];
    installations: {
        id: number;
        project_reference: string;
        site_name: string;
    }[];
    canDecide: boolean;
};
export type CaseRow = {
    id: number;
    reference: string;
    kind: string;
    status: string;
    amount: number;
    third_party: string;
    responsible: string;
    opened_at: string;
    age_days: number;
    accredited: boolean;
};
export type CaseStats = {
    counts: Record<string, number>;
    open_amount: number;
    accredited_amount: number;
    open_movements: number;
    stale_closures: number;
    oldest_days: number;
    age_bands: Record<string, number>;
    monthly: { month: string; opened: number; regularized: number }[];
    kinds: Record<string, number>;
    installations: { id: string; count: number; amount: number }[];
    attention: {
        id: number;
        reference: string;
        status: string;
        responsible: string;
    }[];
};
export function Shell({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <>
            <Head title={title} />
            <main className="min-w-0 space-y-6 bg-background p-4 text-foreground md:p-8">
                <header className="space-y-3">
                    <p className="text-sm text-muted-foreground">
                        Control y Regularización · Beta 0.4 · Privado
                    </p>
                    <h1 className="text-2xl font-semibold">{title}</h1>
                    <nav className="flex flex-wrap gap-4 text-sm underline">
                        <Link href={base}>Dashboard</Link>
                        <Link href={`${base}#listado`}>Movimientos</Link>
                        <Link href={casesBase}>Expedientes</Link>
                        <Link href={`${casesBase}/create`}>
                            Abrir expediente
                        </Link>
                    </nav>
                </header>
                {children}
            </main>
        </>
    );
}
export function Errors({ errors }: { errors: Record<string, string> }) {
    return Object.keys(errors).length > 0 ? (
        <div
            role="alert"
            className="rounded-lg border border-destructive p-3 text-destructive"
        >
            {Object.entries(errors).map(([k, v]) => (
                <p key={k}>{v}</p>
            ))}
        </div>
    ) : null;
}
export function Statistics({
    data,
    filters = {},
    states,
    kinds,
}: {
    data: CaseStats;
    filters?: Record<string, string>;
    states: Record<string, string>;
    kinds?: Record<string, string>;
}) {
    const url = (extra: Record<string, string>) =>
        `${casesBase}?${new URLSearchParams(Object.fromEntries(Object.entries({ ...filters, ...extra }).filter(([, v]) => v != null && v !== '' && v !== 'null')))}`;
    const max = Math.max(1, ...data.monthly.map((m) => m.opened));

    return (
        <section className="space-y-4" id="expedientes">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-xl font-semibold">
                    Expedientes de regularización
                </h2>
                <Link className="underline" href={url({})}>
                    Ver bandeja
                </Link>
            </div>
            <p className="text-sm text-muted-foreground">
                EUR · Apertura del expediente en el periodo seleccionado.
                Importes brutos de movimientos únicos, sin sumar entradas y
                salidas como saldo oficial. Una aprobación interna no acredita
                cumplimiento tributario.
            </p>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {Object.entries(states).map(([key, label]) => (
                    <Link
                        key={key}
                        href={url({ status: key })}
                        className={panel}
                    >
                        <p className="text-sm">{label}</p>
                        <strong className="text-2xl">
                            {data.counts[key] ?? 0}
                        </strong>
                    </Link>
                ))}
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
                <div className={panel}>
                    <Link
                        href={url({ status: 'attention' })}
                        className="block underline"
                    >
                        Importe pendiente de revisión: {money(data.open_amount)}{' '}
                        · {data.open_movements} movimientos únicos
                    </Link>
                    <Link
                        href={url({ status: 'regularized' })}
                        className="block underline"
                    >
                        Importe acreditado sin incidencia abierta en estos
                        filtros: {money(data.accredited_amount)}
                    </Link>
                    <Link
                        className="block underline"
                        href={url({ status: 'attention' })}
                    >
                        Mayor antigüedad pendiente: {data.oldest_days} días
                    </Link>
                    <div className="flex flex-wrap gap-3">
                        {Object.entries(data.age_bands).map(([k, v]) => (
                            <Link
                                className="underline"
                                key={k}
                                href={url({ status: 'attention', age_band: k })}
                            >
                                {k} días: {v}
                            </Link>
                        ))}
                    </div>
                    {data.stale_closures > 0 && (
                        <p className="text-destructive">
                            {data.stale_closures} cierres requieren volver a
                            comprobar sus evidencias.
                        </p>
                    )}
                    <h3 className="font-semibold">
                        Por naturaleza de incidencia
                    </h3>
                    {Object.entries(data.kinds).map(([k, n]) => (
                        <Link
                            className="block underline"
                            key={k}
                            href={url({ kind: k })}
                        >
                            {kinds?.[k] ?? k}: {n}
                        </Link>
                    ))}
                    <h3 className="font-semibold">
                        Instalaciones con incidencias
                    </h3>
                    {data.installations.map((i) => (
                        <Link
                            className="block underline"
                            key={i.id}
                            href={url({
                                installation_id: i.id,
                                status: 'attention',
                            })}
                        >
                            Instalación {i.id || 'sin asignar'} · {i.count}{' '}
                            movimientos · {money(i.amount)}
                        </Link>
                    ))}
                </div>
                <div className={panel}>
                    <h3 className="font-semibold">
                        Evolución mensual de la cohorte
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        Aperturas por mes y cuántas están hoy acreditadas. El
                        estado de cierre se vuelve a verificar.
                    </p>
                    {data.monthly.length === 0 && (
                        <p>Sin expedientes en el periodo.</p>
                    )}
                    {data.monthly.map((m) => (
                        <div key={m.month}>
                            <Link
                                className="underline"
                                href={url({
                                    from: `${m.month}-01`,
                                    to: new Date(
                                        Date.UTC(
                                            Number(m.month.slice(0, 4)),
                                            Number(m.month.slice(5, 7)),
                                            0,
                                        ),
                                    )
                                        .toISOString()
                                        .slice(0, 10),
                                })}
                            >
                                {m.month}: {m.opened} abiertos · {m.regularized}{' '}
                                acreditados
                            </Link>
                            <div className="mt-2 h-3 rounded bg-muted">
                                <div
                                    className="h-3 rounded bg-primary"
                                    style={{
                                        width: `${(100 * m.opened) / max}%`,
                                    }}
                                />
                            </div>
                        </div>
                    ))}
                    <h3 className="font-semibold">Requieren atención</h3>
                    {data.attention.map((c) => (
                        <Link
                            className="block rounded border p-3"
                            href={`${casesBase}/${c.id}`}
                            key={c.id}
                        >
                            {c.reference} · {states[c.status]}
                            <span className="block text-sm text-muted-foreground">
                                {c.responsible}
                            </span>
                        </Link>
                    ))}
                </div>
            </div>
        </section>
    );
}
