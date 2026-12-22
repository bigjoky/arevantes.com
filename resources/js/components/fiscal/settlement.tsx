import { Link, useForm } from '@inertiajs/react';
import { Panel, date, money } from '@/components/billing/workspace';
import { Button } from '@/components/ui/button';

type Entry = {
    lines: { account_code: string; debit: number; credit: number }[];
    debit: number;
    credit: number;
    due: string;
    carry: {
        amount: string;
        known: boolean;
        year: number | null;
        quarter: number | null;
        applied: string;
    };
};
export type Settlement = {
    period: { year: number; quarter: number | null };
    summary: {
        outputVat: number;
        deductibleVat: number;
        nonDeductibleVat: number;
        result: number;
    };
    rates: {
        rate: number;
        issuedBase: number;
        outputVat: number;
        receivedBase: number;
        inputVat: number;
    }[];
    operations?: {
        kind: string;
        source_id: number;
        number: string;
        party: string;
        output: number;
        input: number;
    }[];
    deferrals?: {
        source_type: string;
        source_id: number;
        number: string;
        amount: number;
        booked_on: string;
        deduction_year: number;
        deduction_quarter: number;
    }[];
    accountingCheck: {
        outputVat: number;
        inputVat: number;
        outputDifference: number;
        inputDifference: number;
        matches: boolean;
    };
    settlementPreview: Entry | null;
    pending: {
        steps: { code: string; done: boolean; count?: number }[];
    } | null;
    taxReturn: {
        id: number;
        status: string;
        settlement_status: string;
        output_vat: string;
        input_vat: string;
        result: string;
        declared_due: string | null;
        carried_applied: string;
        carried_out: string | null;
        result_option: string | null;
        paid_amount: string;
        filing_reference: string | null;
        filed_on: string | null;
        receipt_path: string | null;
        journal_entry: { id: number; number: string } | null;
        payments: {
            id: number;
            paid_on: string;
            amount: string;
            method: string;
            reference: string | null;
            bank_account: { name: string } | null;
        }[];
        snapshot: { entry?: Entry } | null;
    } | null;
    settlementIssues: string[];
    bankAccounts: { id: number; name: string }[];
    canManageTax: boolean;
    canFile: boolean;
};

const methods: Record<string, string> = {
    direct_debit: 'Domiciliación',
    bank_transfer: 'Transferencia',
    cash: 'Efectivo',
};
const today = () => new Date().toLocaleDateString('sv-SE');
const documentHref: Record<string, string> = {
    purchase_document: '/purchases',
    expense: '/expenses',
};

/** The quarterly VAT from its invoices to its payment, one step after another. */
export function VatSteps(p: Settlement & { quarter: number }) {
    const { year } = p.period;
    const query = `year=${year}&quarter=${p.quarter}`;
    const filed = p.taxReturn?.status === 'filed' ? p.taxReturn : null;
    const posted = filed ?? (p.taxReturn?.journal_entry ? p.taxReturn : null);
    const count = (code: string) =>
        p.pending?.steps.find((step) => step.code === code)?.count ?? 0;
    const documents = count('issued') + count('received');
    const check = p.accountingCheck;
    const carry = posted ? null : p.settlementPreview?.carry;
    const applied = Number(
        posted ? posted.carried_applied : (carry?.applied ?? 0),
    );
    const due = Number(
        posted
            ? (posted.declared_due ??
                  Number(posted.result) - Number(posted.carried_applied))
            : (p.settlementPreview?.due ?? p.summary.result),
    );
    const cash = due > 0 || filed?.result_option === 'refund';
    const outstanding =
        filed && cash ? Math.abs(due) - Number(filed.paid_amount) : 0;
    const settled = Boolean(filed) && (!cash || outstanding < 0.005);

    return (
        <ol className="fiscal-flow">
            <Step
                n={1}
                title="Facturas"
                done={documents === 0}
                status={
                    documents === 0
                        ? 'Todas las facturas están revisadas.'
                        : documents === 1
                          ? 'Queda 1 factura por revisar.'
                          : `Quedan ${documents} facturas por revisar.`
                }
            >
                {documents > 0 && p.canManageTax && (
                    <Button asChild variant={filed ? 'outline' : 'default'}>
                        <Link href={`/tax/models/303?${query}`}>
                            Revisar facturas
                        </Link>
                    </Button>
                )}
            </Step>
            <Step
                n={2}
                title="Cuadre con contabilidad"
                done={check.matches}
                status={
                    check.matches
                        ? 'Los libros de IVA cuadran con las cuentas 472 y 477.'
                        : 'Los libros de IVA no cuadran con contabilidad. Suele faltar una factura por contabilizar o haber un asiento manual de IVA.'
                }
            >
                <details open={!check.matches}>
                    <summary>Ver el cuadre</summary>
                    <div className="fiscal-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>IVA</th>
                                    <th className="text-right">Libros</th>
                                    <th className="text-right">Contabilidad</th>
                                    <th className="text-right">Diferencia</th>
                                </tr>
                            </thead>
                            <tbody>
                                {(
                                    [
                                        [
                                            'Repercutido (477)',
                                            check.outputVat,
                                            check.outputDifference,
                                        ],
                                        [
                                            'Deducible (472)',
                                            check.inputVat,
                                            check.inputDifference,
                                        ],
                                    ] as const
                                ).map(([label, ledger, difference]) => (
                                    <tr key={label}>
                                        <td>{label}</td>
                                        <td className="text-right">
                                            {money(ledger + difference)}
                                        </td>
                                        <td className="text-right">
                                            {money(ledger)}
                                        </td>
                                        <td className="text-right">
                                            {money(difference)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </details>
            </Step>
            <Step
                n={3}
                title="Resultado"
                done={Boolean(filed)}
                status={
                    filed
                        ? 'Importe presentado.'
                        : 'Importe provisional con las facturas registradas hoy.'
                }
            >
                <ResultLines
                    output={posted?.output_vat ?? p.summary.outputVat}
                    input={posted?.input_vat ?? p.summary.deductibleVat}
                    applied={applied}
                    due={due}
                />
                {carry && !carry.known && p.quarter > 1 && (
                    <p className="fiscal-note">
                        No consta la presentación del {p.quarter - 1}T: si quedó
                        IVA a compensar, este importe todavía no lo descuenta.
                    </p>
                )}
                <ResultDetail p={p} entry={posted?.snapshot?.entry} />
            </Step>
            <Step
                n={4}
                title="Presentar"
                done={Boolean(filed)}
                status={
                    filed
                        ? `Presentado el ${date(filed.filed_on)}, justificante ${filed.filing_reference ?? 'sin número'}.`
                        : 'Genera el fichero, preséntalo en la AEAT y registra aquí el justificante. Con eso el trimestre queda protegido y contabilizado.'
                }
            >
                {!filed &&
                    (p.canFile ? (
                        <Button
                            asChild
                            variant={
                                documents === 0 && check.matches
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            <Link
                                href={`/tax/declarations?model=303&year=${year}&period=${p.quarter}T`}
                            >
                                Preparar y registrar la presentación
                            </Link>
                        </Button>
                    ) : (
                        <p className="fiscal-note">
                            La presentación la registra un administrador.
                        </p>
                    ))}
                {filed?.receipt_path && (
                    <a href={`/tax/returns/${filed.id}/receipt`}>
                        Descargar justificante
                    </a>
                )}
                {filed?.journal_entry && (
                    <p className="fiscal-note">
                        Asiento de liquidación {filed.journal_entry.number}.
                    </p>
                )}
                {filed &&
                    !filed.journal_entry &&
                    Number(filed.result) !== 0 && (
                        <PendingEntry p={p} id={filed.id} />
                    )}
            </Step>
            <Step
                n={5}
                title={due < 0 ? 'Compensar o cobrar' : 'Pagar'}
                done={settled}
                status={payStatus(filed, due, outstanding)}
            >
                {filed && outstanding >= 0.005 && p.canManageTax && (
                    <PaymentForm
                        key={outstanding}
                        id={filed.id}
                        refund={due < 0}
                        outstanding={outstanding}
                        accounts={p.bankAccounts}
                    />
                )}
                {filed && filed.payments.length > 0 && (
                    <ul className="fiscal-list">
                        {filed.payments.map((payment) => (
                            <li key={payment.id}>
                                {date(payment.paid_on)} ·{' '}
                                <strong>{money(payment.amount)}</strong> ·{' '}
                                {payment.bank_account?.name ??
                                    methods[payment.method] ??
                                    payment.method}
                                {payment.reference && ` · ${payment.reference}`}
                            </li>
                        ))}
                    </ul>
                )}
            </Step>
        </ol>
    );
}

function payStatus(
    filed: Settlement['taxReturn'],
    due: number,
    outstanding: number,
) {
    if (!filed) {
        return 'Disponible cuando la presentación esté registrada.';
    }

    if (due < 0 && filed.result_option !== 'refund') {
        return `Quedan ${money(filed.carried_out ?? Math.abs(due))} a compensar. Se descuentan solos en el trimestre siguiente.`;
    }

    if (due === 0) {
        return 'No hay nada que pagar.';
    }

    if (outstanding < 0.005) {
        return due < 0 ? 'Devolución cobrada.' : 'Pagado.';
    }

    return due < 0
        ? `Pendiente de cobrar ${money(outstanding)} de Hacienda.`
        : `Pendiente de pagar ${money(outstanding)}.`;
}

function Step({
    n,
    title,
    status,
    done,
    children,
}: {
    n: number;
    title: string;
    status: string;
    done: boolean;
    children?: React.ReactNode;
}) {
    return (
        <li data-done={done}>
            <span className="fiscal-flow-mark" aria-hidden="true">
                {done ? '✓' : n}
            </span>
            <div>
                <h2>
                    {title}
                    <span className="sr-only">
                        {done ? ' (hecho)' : ' (pendiente)'}
                    </span>
                </h2>
                <p>{status}</p>
                {children}
            </div>
        </li>
    );
}

export function ResultLines({
    output,
    input,
    applied,
    due,
}: {
    output: string | number;
    input: string | number;
    applied: number;
    due: number;
}) {
    return (
        <dl className="fiscal-dl fiscal-sum">
            <div>
                <dt>IVA repercutido</dt>
                <dd>{money(output)}</dd>
            </div>
            <div>
                <dt>IVA deducible</dt>
                <dd>− {money(input)}</dd>
            </div>
            {applied > 0 && (
                <div>
                    <dt>A compensar de trimestres anteriores</dt>
                    <dd>− {money(applied)}</dd>
                </div>
            )}
            <div>
                <dt>
                    <strong>{due < 0 ? 'A tu favor' : 'A pagar'}</strong>
                </dt>
                <dd>
                    <strong>{money(Math.abs(due))}</strong>
                </dd>
            </div>
        </dl>
    );
}

export function ResultDetail({
    p,
    entry = p.settlementPreview ?? undefined,
}: {
    p: Settlement;
    entry?: Entry;
}) {
    return (
        <details>
            <summary>Ver el detalle de los libros</summary>
            <div className="fiscal-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th className="text-right">Base emitida</th>
                            <th className="text-right">IVA repercutido</th>
                            <th className="text-right">Base recibida</th>
                            <th className="text-right">IVA deducible</th>
                        </tr>
                    </thead>
                    <tbody>
                        {p.rates.map((rate) => (
                            <tr key={rate.rate}>
                                <td>{rate.rate} %</td>
                                <td className="text-right">
                                    {money(rate.issuedBase)}
                                </td>
                                <td className="text-right">
                                    {money(rate.outputVat)}
                                </td>
                                <td className="text-right">
                                    {money(rate.receivedBase)}
                                </td>
                                <td className="text-right">
                                    {money(rate.inputVat)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {p.summary.nonDeductibleVat !== 0 && (
                <p className="fiscal-note">
                    IVA de facturas recibidas que no se deduce:{' '}
                    {money(p.summary.nonDeductibleVat)}.
                </p>
            )}
            {p.operations?.length ? (
                <>
                    <h3>Autorrepercusión e importaciones</h3>
                    <ul className="fiscal-list">
                        {p.operations.map((row) => (
                            <li key={`${row.kind}-${row.source_id}`}>
                                <Link href={`/expenses/${row.source_id}`}>
                                    {row.number}
                                </Link>{' '}
                                · {row.party} · repercutido {money(row.output)}{' '}
                                · deducible {money(row.input)}
                            </li>
                        ))}
                    </ul>
                </>
            ) : null}
            {p.deferrals?.length ? (
                <>
                    <h3>Facturas que se deducen en otro trimestre</h3>
                    <ul className="fiscal-list">
                        {p.deferrals.map((row) => (
                            <li key={`${row.source_type}-${row.source_id}`}>
                                <Link
                                    href={`${documentHref[row.source_type]}/${row.source_id}`}
                                >
                                    {row.number}
                                </Link>{' '}
                                · registrada el {date(row.booked_on)}, se deduce
                                en el {row.deduction_quarter}T{' '}
                                {row.deduction_year} · {money(row.amount)}
                            </li>
                        ))}
                    </ul>
                </>
            ) : null}
            {entry?.lines.length ? (
                <>
                    <h3>Asiento de liquidación</h3>
                    <div className="fiscal-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Cuenta</th>
                                    <th className="text-right">Debe</th>
                                    <th className="text-right">Haber</th>
                                </tr>
                            </thead>
                            <tbody>
                                {entry.lines.map((line, index) => (
                                    <tr key={`${line.account_code}-${index}`}>
                                        <td>{line.account_code}</td>
                                        <td className="text-right">
                                            {line.debit
                                                ? money(line.debit)
                                                : ''}
                                        </td>
                                        <td className="text-right">
                                            {line.credit
                                                ? money(line.credit)
                                                : ''}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            ) : null}
        </details>
    );
}

function PendingEntry({ p, id }: { p: Settlement; id: number }) {
    const form = useForm({});

    return (
        <div className="fiscal-alert">
            <p>Falta el asiento de liquidación de esta presentación.</p>
            {p.settlementIssues.map((issue) => (
                <p key={issue}>{issue}</p>
            ))}
            {Object.values(form.errors as Record<string, string>).map(
                (error) => (
                    <p key={error} role="alert">
                        {error}
                    </p>
                ),
            )}
            {p.canManageTax && p.settlementIssues.length === 0 && (
                <Button
                    className="mt-2"
                    disabled={form.processing}
                    onClick={() => form.post(`/tax/returns/${id}/post`)}
                >
                    Generar el asiento
                </Button>
            )}
        </div>
    );
}

function PaymentForm({
    id,
    refund,
    outstanding,
    accounts,
}: {
    id: number;
    refund: boolean;
    outstanding: number;
    accounts: { id: number; name: string }[];
}) {
    const form = useForm({
        paid_on: today(),
        amount: outstanding.toFixed(2),
        method: refund ? 'bank_transfer' : 'direct_debit',
        bank_account_id: accounts.length === 1 ? String(accounts[0].id) : '',
        reference: '',
    });

    return (
        <form
            className="fiscal-form fiscal-inline"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    bank_account_id:
                        data.method === 'cash' ? '' : data.bank_account_id,
                }));
                form.post(`/tax/returns/${id}/payments`, {
                    preserveScroll: true,
                });
            }}
        >
            <label>
                Fecha
                <input
                    type="date"
                    required
                    value={form.data.paid_on}
                    onChange={(e) => form.setData('paid_on', e.target.value)}
                />
            </label>
            <label>
                Importe
                <input
                    type="number"
                    min="0.01"
                    step="0.01"
                    max={outstanding.toFixed(2)}
                    required
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                />
            </label>
            <label>
                Forma de pago
                <select
                    value={form.data.method}
                    onChange={(e) => form.setData('method', e.target.value)}
                >
                    {Object.entries(methods).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
            </label>
            {form.data.method !== 'cash' && accounts.length > 0 && (
                <label>
                    Cuenta bancaria
                    <select
                        required
                        value={form.data.bank_account_id}
                        onChange={(e) =>
                            form.setData('bank_account_id', e.target.value)
                        }
                    >
                        <option value="">Elige la cuenta</option>
                        {accounts.map((account) => (
                            <option key={account.id} value={account.id}>
                                {account.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            <label>
                Referencia (opcional)
                <input
                    maxLength={255}
                    value={form.data.reference}
                    onChange={(e) => form.setData('reference', e.target.value)}
                />
            </label>
            <Button disabled={form.processing}>
                {refund ? 'Registrar cobro' : 'Registrar pago'}
            </Button>
            {Object.values(form.errors).map((error) => (
                <p key={error} role="alert" className="text-destructive">
                    {error}
                </p>
            ))}
        </form>
    );
}

/** The whole year adds up its quarters: nothing is filed or paid from here. */
export function VatYear(p: Settlement) {
    return (
        <Panel title={`IVA de ${p.period.year}`}>
            <ResultLines
                output={p.summary.outputVat}
                input={p.summary.deductibleVat}
                applied={0}
                due={p.summary.result}
            />
            <p className="fiscal-note">
                Suma de las facturas del año. La presentación y el pago se hacen
                por trimestres.
            </p>
            <ResultDetail p={p} />
        </Panel>
    );
}
