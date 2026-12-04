import { Link, router } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { money } from '../form';
import {
    Shell,
    Statistics,
    field,
    panel,
    casesBase,
    type CaseOptions,
    type CaseRow,
    type CaseStats,
} from './shared';
export default function Index(
    p: CaseOptions & {
        filters: Record<string, string>;
        statistics: CaseStats;
        rows: {
            data: CaseRow[];
            links: { url: string | null; label: string; active: boolean }[];
        };
    },
) {
    function filter(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        router.get(
            casesBase,
            Object.fromEntries(new FormData(e.currentTarget)),
        );
    }
    return (
        <Shell title="Expedientes">
            <form
                onSubmit={filter}
                className={`${panel} grid gap-3 sm:grid-cols-2 lg:grid-cols-4`}
            >
                <label>
                    Desde apertura
                    <input
                        className={field}
                        type="date"
                        name="from"
                        defaultValue={p.filters.from ?? ''}
                    />
                </label>
                <label>
                    Hasta apertura
                    <input
                        className={field}
                        type="date"
                        name="to"
                        defaultValue={p.filters.to ?? ''}
                    />
                </label>
                <label>
                    Estado
                    <select
                        className={field}
                        name="status"
                        defaultValue={p.filters.status ?? ''}
                    >
                        <option value="">Todos</option>
                        <option value="attention">Requieren atención</option>
                        {Object.entries(p.states).map(([k, l]) => (
                            <option key={k} value={k}>
                                {l}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Naturaleza
                    <select
                        className={field}
                        name="kind"
                        defaultValue={p.filters.kind ?? ''}
                    >
                        <option value="">Todas</option>
                        {Object.entries(p.kinds).map(([k, l]) => (
                            <option key={k} value={k}>
                                {l}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Instalación
                    <select
                        className={field}
                        name="installation_id"
                        defaultValue={p.filters.installation_id ?? ''}
                    >
                        <option value="">Todas</option>
                        {p.installations.map((i) => (
                            <option key={i.id} value={i.id}>
                                {i.project_reference} · {i.site_name}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Responsable
                    <select
                        className={field}
                        name="responsible_id"
                        defaultValue={p.filters.responsible_id ?? ''}
                    >
                        <option value="">Todos</option>
                        {p.owners.map((i) => (
                            <option key={i.id} value={i.id}>
                                {i.name}
                            </option>
                        ))}
                    </select>
                </label>
                <button className="rounded bg-primary p-2 text-primary-foreground">
                    Aplicar filtros
                </button>
                <Link className="p-2 underline" href={casesBase}>
                    Limpiar
                </Link>
            </form>
            {p.filters.age_band && (
                <p className="text-sm text-muted-foreground">
                    Antigüedad seleccionada: {p.filters.age_band} días desde la
                    apertura.
                </p>
            )}
            <Statistics
                data={p.statistics}
                filters={p.filters}
                states={p.states}
                kinds={p.kinds}
            />
            <section className={panel}>
                <h2 className="text-xl font-semibold">
                    Bandeja de expedientes
                </h2>
                {p.rows.data.length === 0 && (
                    <p>No hay expedientes con estos filtros.</p>
                )}
                <div className="grid gap-3 lg:grid-cols-2">
                    {p.rows.data.map((c) => (
                        <Link
                            className="min-w-0 rounded-lg border p-4"
                            href={`${casesBase}/${c.id}`}
                            key={c.id}
                        >
                            <strong>{c.reference}</strong>
                            <p>
                                {p.states[c.status]} · {p.kinds[c.kind]}
                            </p>
                            <p>
                                {money(c.amount)} · {c.age_days} días
                            </p>
                            <p className="text-sm break-words text-muted-foreground">
                                {c.third_party} · {c.responsible}
                            </p>
                            {c.status === 'regularized' && !c.accredited && (
                                <p className="text-destructive">
                                    Evidencia a revisar
                                </p>
                            )}
                        </Link>
                    ))}
                </div>
                <nav className="flex flex-wrap gap-2">
                    {p.rows.links.map((l, i) =>
                        l.url ? (
                            <Link
                                key={i}
                                href={l.url}
                                className="rounded border p-2"
                                aria-current={l.active ? 'page' : undefined}
                            >
                                <span
                                    dangerouslySetInnerHTML={{
                                        __html: l.label,
                                    }}
                                />
                            </Link>
                        ) : null,
                    )}
                </nav>
            </section>
        </Shell>
    );
}
