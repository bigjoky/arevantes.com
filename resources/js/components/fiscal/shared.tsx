import { Link, router } from '@inertiajs/react';
import { Empty, date, money } from '@/components/billing/workspace';

export type Declaration = {
    id: number;
    model: string;
    period: string;
    status: string;
    amount: string;
    preparedAt: string | null;
    filedOn: string | null;
    reference: string | null;
    receiptHref: string | null;
    href: string;
};

export type FiscalContext = {
    year: number;
    years: number[];
    company: { legal_name: string; tax_id: string } | null;
    officialCalendar: string;
};

const stateNames: Record<string, string> = {
    draft: 'Borrador',
    approved: 'Revisado',
    prepared: 'Contabilizado, sin presentar',
    filed: 'Presentado',
    evidence_pending: 'Presentado, falta el justificante',
    not_started: 'Sin preparar',
    open: 'Abierto',
    closed: 'Cerrado',
};

export function State({ value }: { value: string }) {
    return (
        <span className={`fiscal-state fiscal-state-${value}`}>
            {stateNames[value] ?? value}
        </span>
    );
}

export function YearSelect({ year, years }: { year: number; years: number[] }) {
    return (
        <div className="fiscal-controls">
            <label>
                Ejercicio
                <select
                    value={year}
                    onChange={(event) =>
                        router.get(
                            window.location.pathname,
                            { year: event.target.value },
                            { preserveScroll: true },
                        )
                    }
                >
                    {years.map((value) => (
                        <option key={value} value={value}>
                            {value}
                        </option>
                    ))}
                </select>
            </label>
        </div>
    );
}

export function CompanyLine({ company }: Pick<FiscalContext, 'company'>) {
    return (
        <>
            {company?.legal_name ?? 'Empresa sin configurar'} ·{' '}
            {company?.tax_id ?? 'NIF pendiente'}
        </>
    );
}

export function DeclarationTable({ rows }: { rows: Declaration[] }) {
    if (!rows.length) {
        return <Empty>Todavía no hay declaraciones en este ejercicio.</Empty>;
    }

    return (
        <>
            <div className="fiscal-desktop fiscal-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Modelo</th>
                            <th>Periodo</th>
                            <th>Resultado</th>
                            <th>Estado</th>
                            <th>Presentado el</th>
                            <th>Justificante</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={`${r.model}-${r.id}`}>
                                <td>
                                    <Link href={r.href}>Modelo {r.model}</Link>
                                </td>
                                <td>{r.period}</td>
                                <td>{money(r.amount)}</td>
                                <td>
                                    <State value={r.status} />
                                </td>
                                <td>
                                    {date(r.filedOn)}
                                    <small>{r.reference}</small>
                                </td>
                                <td>
                                    {r.receiptHref ? (
                                        <a href={r.receiptHref}>Descargar</a>
                                    ) : (
                                        'Sin justificante'
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="fiscal-mobile">
                {rows.map((r) => (
                    <article
                        className="fiscal-record"
                        key={`${r.model}-${r.id}`}
                    >
                        <Link href={r.href}>
                            <strong>
                                Modelo {r.model} · {r.period}
                            </strong>
                        </Link>
                        <State value={r.status} />
                        <b>{money(r.amount)}</b>
                        {r.filedOn && (
                            <small>
                                {date(r.filedOn)} · {r.reference ?? '—'}
                            </small>
                        )}
                        {r.receiptHref ? (
                            <a href={r.receiptHref}>Descargar justificante</a>
                        ) : (
                            <small>Sin justificante</small>
                        )}
                    </article>
                ))}
            </div>
        </>
    );
}

/** Steps of the quarterly 303, and the two invoice books, as one set of tabs per destination. */
export function VatTabs({
    current,
    year,
    quarter,
    canManage,
    canFile,
}: {
    current: 'settlement' | 'boxes' | 'filing';
    year: number;
    quarter: number | null;
    canManage: boolean;
    canFile: boolean;
}) {
    const query = `year=${year}${quarter ? `&quarter=${quarter}` : ''}`;

    return (
        <Tabs
            label="IVA"
            current={current}
            items={[
                ['settlement', 'Liquidación', `/tax?${query}`],
                ...(canManage
                    ? [
                          [
                              'boxes',
                              'Facturas y casillas',
                              `/tax/models/303?${query}`,
                          ] as Tab,
                      ]
                    : []),
                ...(canFile
                    ? [
                          [
                              'filing',
                              'Fichero y presentación',
                              `/tax/declarations?model=303&year=${year}${quarter ? `&period=${quarter}T` : ''}`,
                          ] as Tab,
                      ]
                    : []),
            ]}
        />
    );
}

export function InvoiceTabs({
    current,
    query,
}: {
    current: 'issued' | 'received';
    query: string;
}) {
    return (
        <Tabs
            label="Facturas"
            current={current}
            items={[
                ['issued', 'Emitidas', `/tax/issued?${query}`],
                ['received', 'Recibidas', `/tax/received?${query}`],
            ]}
        />
    );
}

type Tab = [key: string, label: string, href: string];

function Tabs({
    label,
    current,
    items,
}: {
    label: string;
    current: string;
    items: Tab[];
}) {
    return (
        <nav className="fiscal-tabs" aria-label={label}>
            {items.map(([key, title, href]) => (
                <Link
                    key={key}
                    href={href}
                    aria-current={key === current ? 'page' : undefined}
                >
                    {title}
                </Link>
            ))}
        </nav>
    );
}
