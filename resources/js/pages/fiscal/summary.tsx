import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, CircleAlert } from 'lucide-react';
import { Panel, date, money } from '@/components/billing/workspace';
import {
    CompanyLine,
    DeclarationTable,
    State,
    YearSelect,
} from '@/components/fiscal/shared';
import type { Declaration, FiscalContext } from '@/components/fiscal/shared';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import '@/../css/fiscal.css';

type Step = {
    code:
        | 'census'
        | 'issued'
        | 'received'
        | 'accounting'
        | 'previous'
        | 'company'
        | 'model390';
    done: boolean;
    count?: number;
    difference?: string;
};
type Props = FiscalContext & {
    quarter: number;
    quarters: {
        quarter: number;
        result: string;
        saved: boolean;
        status: string;
        documents: number;
        carried: string | null;
        href: string | null;
    }[];
    pending: { supported: boolean; steps: Step[] };
    filing: { settlement: boolean; entry: boolean; receipt: boolean };
    deadline: string | null;
    warnings: {
        carry: { amount: string; known: boolean };
        foreignExpenses: number;
    };
    previousYearDue: number | null;
    declarations: Declaration[];
    capabilities: { manageTax: boolean; file: boolean };
};

const plural = (count: number, one: string, many: string) =>
    `${count} ${count === 1 ? one : many}`;

export default function FiscalSummary(p: Props) {
    const selected = p.quarters[p.quarter - 1];
    const amount = Number(selected.result);
    const query = `year=${p.year}&quarter=${p.quarter}`;
    const filed = p.filing.settlement || p.filing.receipt;
    const left = p.pending.steps.filter((step) => !step.done);
    const steps: Record<
        Step['code'],
        (step: Step) => { text: string; href: string | null; action: string }
    > = {
        census: (step) => ({
            text: step.done
                ? 'Datos censales revisados'
                : 'Faltan por revisar los datos censales',
            href: p.capabilities.file
                ? `/company-fiscal/census?year=${p.year}`
                : null,
            action: 'Revisar',
        }),
        issued: (step) => ({
            text: step.done
                ? 'Facturas emitidas revisadas'
                : plural(
                      step.count ?? 0,
                      'factura emitida por revisar',
                      'facturas emitidas por revisar',
                  ),
            href: p.capabilities.manageTax
                ? `/tax/models/303?${query}#emitidas`
                : null,
            action: 'Revisar',
        }),
        received: (step) => ({
            text: step.done
                ? 'Facturas recibidas revisadas'
                : plural(
                      step.count ?? 0,
                      'factura recibida por revisar',
                      'facturas recibidas por revisar',
                  ),
            href: p.capabilities.manageTax
                ? `/tax/models/303?${query}#recibidas`
                : null,
            action: 'Revisar',
        }),
        accounting: (step) => ({
            text: step.done
                ? 'Los libros de IVA cuadran con contabilidad'
                : `Los libros de IVA no cuadran con contabilidad: ${money(step.difference ?? '0')} de diferencia`,
            href: `/tax?${query}`,
            action: 'Ver diferencia',
        }),
        previous: (step) => ({
            text: step.done
                ? `Presentación del ${p.quarter - 1}T registrada`
                : `Falta registrar la presentación del ${p.quarter - 1}T`,
            href: p.capabilities.file
                ? `/tax/declarations?model=303&year=${p.year}&period=${p.quarter - 1}T`
                : null,
            action: 'Registrar',
        }),
        company: () => ({
            text: 'Falta el NIF o la razón social de la empresa',
            href: p.capabilities.file ? '/company-fiscal' : null,
            action: 'Completar',
        }),
        model390: () => ({
            text: 'Falta saber si hay que presentar el modelo 390',
            href: `/fiscal/modelos?year=${p.year}`,
            action: 'Ver',
        }),
    };

    return (
        <PageShell className="fiscal-workspace">
            <Head title="Fiscal" />
            <PageHeader
                secondaryNavigation={null}
                breadcrumbs={[{ title: 'Fiscal', href: '/fiscal' }]}
                title="Fiscal"
                description="Cuánto sale el trimestre, cuándo vence y qué falta."
                metadata={<CompanyLine company={p.company} />}
                actions={<YearSelect year={p.year} years={p.years} />}
            />
            {p.previousYearDue && (
                <p className="fiscal-alert">
                    El 4T {p.previousYearDue} se presenta en enero y todavía no
                    consta como presentado.{' '}
                    <Link href={`/fiscal?year=${p.previousYearDue}&quarter=4`}>
                        Abrir el 4T {p.previousYearDue}
                    </Link>
                </p>
            )}
            <nav className="fiscal-periods" aria-label="Trimestres">
                {p.quarters.map((row) => (
                    <button
                        key={row.quarter}
                        type="button"
                        className="fiscal-record fiscal-quarter"
                        aria-current={
                            row.quarter === p.quarter ? 'true' : undefined
                        }
                        onClick={() =>
                            router.get(
                                '/fiscal',
                                { year: p.year, quarter: row.quarter },
                                { preserveScroll: true },
                            )
                        }
                    >
                        <strong>
                            {row.quarter}T {p.year}
                        </strong>
                        <b>
                            {row.documents || row.saved
                                ? money(row.result)
                                : 'Sin facturas'}
                        </b>
                        <State value={row.status} />
                    </button>
                ))}
            </nav>
            <div className="fiscal-two">
                <Panel title={`IVA del ${p.quarter}T ${p.year}`}>
                    <div className="fiscal-result">
                        <span>
                            {amount > 0
                                ? 'A pagar'
                                : amount < 0
                                  ? 'A tu favor'
                                  : 'Resultado'}
                        </span>
                        <strong>{money(Math.abs(amount))}</strong>
                        <small>
                            {selected.saved
                                ? 'Importe de la liquidación guardada.'
                                : 'Importe provisional con las facturas registradas hoy.'}
                        </small>
                    </div>
                    <dl className="fiscal-dl">
                        <div>
                            <dt>Fecha límite</dt>
                            <dd>
                                {p.deadline ? (
                                    date(p.deadline)
                                ) : (
                                    <>
                                        No disponible ·{' '}
                                        <a
                                            href={p.officialCalendar}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            Calendario de la AEAT ↗
                                        </a>
                                    </>
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt>Estado</dt>
                            <dd>
                                <State value={selected.status} />
                            </dd>
                        </div>
                    </dl>
                    {!selected.saved && Number(selected.carried) > 0 && (
                        <p className="fiscal-note">
                            Ya descuenta {money(selected.carried)} a compensar
                            de trimestres anteriores.
                        </p>
                    )}
                    {!selected.saved &&
                        !p.warnings.carry.known &&
                        p.quarter > 1 && (
                            <p className="fiscal-note">
                                No consta la presentación del {p.quarter - 1}T.
                                Si quedó IVA a compensar, falta descontarlo.
                            </p>
                        )}
                    {!selected.saved && p.warnings.foreignExpenses > 0 && (
                        <p className="fiscal-note">
                            Hay{' '}
                            {plural(
                                p.warnings.foreignExpenses,
                                'gasto en otra moneda',
                                'gastos en otra moneda',
                            )}{' '}
                            sin tipo de cambio, que este importe todavía no
                            incluye.
                        </p>
                    )}
                    <Button asChild className="mt-3">
                        <Link href={`/tax?${query}`}>
                            Abrir el IVA del {p.quarter}T
                        </Link>
                    </Button>
                </Panel>
                <Panel
                    title={
                        filed
                            ? 'Presentación'
                            : left.length
                              ? `Qué falta (${left.length})`
                              : 'Qué falta'
                    }
                >
                    {filed ? (
                        <FilingState p={p} query={query} />
                    ) : (
                        <>
                            {!p.pending.supported && (
                                <p className="fiscal-note">
                                    El modelo 303 de este periodo todavía no
                                    está disponible en la aplicación.
                                </p>
                            )}
                            <ul className="fiscal-steps">
                                {p.pending.steps.map((step) => {
                                    const item = steps[step.code](step);

                                    return (
                                        <li
                                            key={step.code}
                                            data-done={step.done}
                                        >
                                            {step.done ? (
                                                <CheckCircle2
                                                    aria-label="Hecho"
                                                    role="img"
                                                />
                                            ) : (
                                                <CircleAlert
                                                    aria-label="Pendiente"
                                                    role="img"
                                                />
                                            )}
                                            <span>{item.text}</span>
                                            {!step.done && item.href && (
                                                <Link href={item.href}>
                                                    {item.action}
                                                </Link>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                            {p.pending.supported && !left.length && (
                                <p className="fiscal-note">
                                    No queda nada por revisar.
                                    {p.capabilities.file && (
                                        <>
                                            {' '}
                                            <Link
                                                href={`/tax/declarations?model=303&year=${p.year}&period=${p.quarter}T`}
                                            >
                                                Preparar el fichero del 303
                                            </Link>
                                        </>
                                    )}
                                </p>
                            )}
                        </>
                    )}
                </Panel>
            </div>
            <Panel title={`Declaraciones de ${p.year}`}>
                <DeclarationTable rows={p.declarations} />
            </Panel>
        </PageShell>
    );
}

function FilingState({ p, query }: { p: Props; query: string }) {
    const file = `/tax/declarations?model=303&year=${p.year}&period=${p.quarter}T`;
    const items = [
        {
            done: p.filing.receipt,
            yes: 'Justificante de la AEAT registrado',
            no: 'Falta registrar el justificante de la AEAT con sus casillas',
            href: p.capabilities.file ? file : null,
        },
        {
            done: p.filing.entry,
            yes: 'Asiento de liquidación generado',
            no: 'Falta el asiento de liquidación',
            href: `/tax?${query}`,
        },
    ];

    return (
        <ul className="fiscal-steps">
            {items.map(({ done, yes, no, href }) => (
                <li key={yes} data-done={done}>
                    {done ? (
                        <CheckCircle2 aria-label="Hecho" role="img" />
                    ) : (
                        <CircleAlert aria-label="Pendiente" role="img" />
                    )}
                    <span>{done ? yes : no}</span>
                    {!done && href && <Link href={href}>Ver</Link>}
                </li>
            ))}
        </ul>
    );
}
