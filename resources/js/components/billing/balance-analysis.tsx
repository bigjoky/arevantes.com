import { Link } from '@inertiajs/react';
import { date, money, Panel } from '@/components/billing/workspace';

type Aging = {
    buckets: Record<string, string>;
    total: string;
    review: number;
};
type RiskRow = {
    customerId: number | null;
    customer: string;
    customerHref: string | null;
    invoiceCount: number;
    outstanding: number;
    overdue: number;
    over90: number;
    sharePercent: number;
    maxDaysOverdue: number;
    brokenPromises: number;
    isConcentrated: boolean;
    riskLevel: string;
    documents: {
        id: number;
        number: string;
        outstanding: number;
        daysOverdue: number;
        brokenPromise: boolean;
        href: string;
    }[];
};
export type BalanceAnalysisData = {
    asOf: string | null;
    receivable: Aging | null;
    payable: Aging;
    risk: {
        summary: { concentrationThreshold: number };
        rows: RiskRow[];
    } | null;
};

const buckets: [string, string][] = [
    ['current', 'Sin vencer'],
    ['days_1_30', '1–30 días'],
    ['days_31_60', '31–60 días'],
    ['days_61_90', '61–90 días'],
    ['over_90', 'Más de 90 días'],
    ['undated', 'Sin vencimiento'],
];
const levels: Record<string, string> = {
    critical: 'Alto',
    warning: 'Medio',
    normal: 'Bajo',
};

function reasons(row: RiskRow) {
    return [
        row.brokenPromises > 0 && 'Promesa de pago incumplida',
        row.over90 > 0 && 'Deuda de más de 90 días',
        row.over90 <= 0 && row.overdue > 0 && 'Facturas vencidas',
        row.isConcentrated && 'Concentra mucha deuda',
    ].filter((reason): reason is string => Boolean(reason));
}

/** Aging of open balances and credit risk per customer (FIN-SIMPLE-05c). */
export function BalanceAnalysis({ data }: { data: BalanceAnalysisData }) {
    const sides = [
        { label: 'Por cobrar', aging: data.receivable },
        { label: 'Por pagar', aging: data.payable },
    ].flatMap(({ label, aging }) => (aging ? [{ label, aging }] : []));
    const review = sides.reduce((sum, { aging }) => sum + aging.review, 0);

    return (
        <>
            <Panel title="Antigüedad de los saldos">
                {data.asOf && (
                    <p className="billing-note">{`Saldos a ${date(data.asOf)}`}</p>
                )}
                <div className="billing-table-wrap always-scroll">
                    <table className="billing-table billing-analysis-table">
                        <thead>
                            <tr>
                                <th>Saldo</th>
                                {buckets.map(([key, label]) => (
                                    <th key={key} className="amount">
                                        {label}
                                    </th>
                                ))}
                                <th className="amount">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            {sides.map(({ label, aging }) => (
                                <tr key={label}>
                                    <td>{label}</td>
                                    {buckets.map(([key]) => (
                                        <td key={key} className="amount">
                                            {money(aging.buckets[key])}
                                        </td>
                                    ))}
                                    <td className="amount">
                                        <strong>{money(aging.total)}</strong>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {review > 0 && (
                    <p role="status" className="billing-note">
                        Hay facturas con el saldo pendiente de revisión que no
                        se incluyen en estos importes.
                    </p>
                )}
            </Panel>
            {data.risk && (
                <Panel title="Riesgo de cobro por cliente">
                    {data.risk.rows.length === 0 ? (
                        <p className="billing-note">
                            Ningún cliente tiene facturas pendientes.
                        </p>
                    ) : (
                        <div className="billing-table-wrap always-scroll">
                            <table className="billing-table billing-analysis-table billing-risk-table">
                                <thead>
                                    <tr>
                                        <th>Cliente</th>
                                        <th>Riesgo</th>
                                        <th className="amount">Pendiente</th>
                                        <th className="amount">Vencido</th>
                                        <th className="amount">
                                            Más de 90 días
                                        </th>
                                        <th className="amount">% del total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.risk.rows.map((row) => (
                                        <tr
                                            key={row.customerId ?? row.customer}
                                        >
                                            <td>
                                                {row.customerHref ? (
                                                    <Link
                                                        href={row.customerHref}
                                                    >
                                                        {row.customer}
                                                    </Link>
                                                ) : (
                                                    row.customer
                                                )}
                                                <details>
                                                    <summary>
                                                        Ver facturas
                                                    </summary>
                                                    {row.documents.map(
                                                        (document) => (
                                                            <small
                                                                key={
                                                                    document.id
                                                                }
                                                            >
                                                                <Link
                                                                    href={
                                                                        document.href
                                                                    }
                                                                >
                                                                    {
                                                                        document.number
                                                                    }
                                                                </Link>
                                                                {` · ${money(document.outstanding)}`}
                                                                {document.daysOverdue >
                                                                    0 &&
                                                                    ` · ${document.daysOverdue} d`}
                                                            </small>
                                                        ),
                                                    )}
                                                </details>
                                            </td>
                                            <td>
                                                {levels[row.riskLevel] ??
                                                    row.riskLevel}
                                                {reasons(row).map((reason) => (
                                                    <small key={reason}>
                                                        {reason}
                                                    </small>
                                                ))}
                                            </td>
                                            <td className="amount">
                                                {money(row.outstanding)}
                                            </td>
                                            <td className="amount">
                                                {money(row.overdue)}
                                                {row.maxDaysOverdue > 0 && (
                                                    <small>
                                                        {`${row.maxDaysOverdue} d`}
                                                    </small>
                                                )}
                                            </td>
                                            <td className="amount">
                                                {money(row.over90)}
                                            </td>
                                            <td className="amount">
                                                {`${row.sharePercent} %`}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <p className="billing-note">
                        Riesgo alto: promesa incumplida o deuda de más de 90
                        días. Riesgo medio: facturas vencidas o un cliente que
                        supera el límite de concentración fijado en Presupuesto
                        {` (${data.risk.summary.concentrationThreshold} %)`}.
                    </p>
                </Panel>
            )}
            {data.asOf && (
                <p>
                    El riesgo de cobro solo se calcula para el ejercicio
                    abierto.
                </p>
            )}
        </>
    );
}
