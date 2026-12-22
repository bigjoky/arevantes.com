import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { date, Empty, money, Panel } from '@/components/supply/workspace';
import { purchaseStates } from '@/pages/supply/purchases';

type Commitment = {
    id: number;
    number: string;
    status: string;
    supplier: string | null;
    installationId: number | null;
    installation: string | null;
    orderedNet: number;
    invoicedNet: number;
    remainingNet: number;
    remainingCash: number;
    deliveryOn: string;
    deliveryConfirmed: boolean;
    expectedPaymentOn: string;
    href: string;
};

/** Ordered but not yet invoiced purchases (FIN-SIMPLE-05c). */
export default function PurchaseCommitments({
    summary,
    rows,
    bySupplier,
}: {
    summary: {
        orders: number;
        remainingNet: number;
        remainingCash: number;
        dueWithin30Days: number;
        unconfirmedOrders: number;
    };
    rows: Commitment[];
    bySupplier: { supplier: string; orders: number; remainingCash: number }[];
}) {
    const kpis = [
        ['Pedidos sin facturar del todo', String(summary.orders)],
        ['Pendiente sin IVA', money(summary.remainingNet)],
        ['Pendiente de pagar', money(summary.remainingCash)],
        ['A pagar en 30 días', money(summary.dueWithin30Days)],
    ];

    return (
        <>
            <Head title="Compromisos de compra" />
            <PageShell className="supply-workspace">
                <PageHeader
                    title="Compromisos de compra"
                    description="Lo que has pedido a proveedores y aún no te han facturado."
                    breadcrumbs={[
                        { title: 'Compras', href: '/purchases' },
                        {
                            title: 'Compromisos de compra',
                            href: '/purchases?view=commitments',
                        },
                    ]}
                />
                <div className="supply-kpis">
                    {kpis.map(([label, value]) => (
                        <div className="supply-panel supply-kpi" key={label}>
                            <div>
                                <span>{label}</span>
                                <strong>{value}</strong>
                            </div>
                        </div>
                    ))}
                </div>
                <Panel title="Pedidos pendientes de facturar">
                    {rows.length ? (
                        <table className="supply-table">
                            <thead>
                                <tr>
                                    <th>Pedido</th>
                                    <th>Proveedor</th>
                                    <th>Instalación</th>
                                    <th>Entrega</th>
                                    <th>Pago previsto</th>
                                    <th>Pedido sin IVA</th>
                                    <th>Facturado sin IVA</th>
                                    <th>Pendiente de pagar</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.id}>
                                        <td data-label="Pedido">
                                            <Link href={row.href}>
                                                {row.number}
                                            </Link>
                                            <br />
                                            <small>
                                                {purchaseStates[row.status] ??
                                                    row.status}
                                            </small>
                                        </td>
                                        <td data-label="Proveedor">
                                            {row.supplier || '—'}
                                        </td>
                                        <td data-label="Instalación">
                                            {row.installationId ? (
                                                <Link
                                                    href={`/execution/projects/${row.installationId}`}
                                                >
                                                    {row.installation ||
                                                        `#${row.installationId}`}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                        <td data-label="Entrega">
                                            {date(row.deliveryOn)}
                                            <br />
                                            <small>
                                                {row.deliveryConfirmed
                                                    ? 'Confirmada'
                                                    : 'Estimada'}
                                            </small>
                                        </td>
                                        <td data-label="Pago previsto">
                                            {date(row.expectedPaymentOn)}
                                        </td>
                                        <td data-label="Pedido sin IVA">
                                            {money(row.orderedNet)}
                                        </td>
                                        <td data-label="Facturado sin IVA">
                                            {money(row.invoicedNet)}
                                        </td>
                                        <td data-label="Pendiente de pagar">
                                            <strong>
                                                {money(row.remainingCash)}
                                            </strong>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    ) : (
                        <Empty>No hay pedidos pendientes de facturar.</Empty>
                    )}
                    {summary.unconfirmedOrders > 0 && (
                        <p>
                            Las entregas estimadas no están confirmadas por el
                            proveedor, así que su fecha de pago puede cambiar.
                        </p>
                    )}
                </Panel>
                {bySupplier.length > 1 && (
                    <Panel title="Pendiente por proveedor">
                        <table className="supply-table">
                            <thead>
                                <tr>
                                    <th>Proveedor</th>
                                    <th>Pedidos</th>
                                    <th>Pendiente de pagar</th>
                                </tr>
                            </thead>
                            <tbody>
                                {bySupplier.map((row) => (
                                    <tr key={row.supplier}>
                                        <td data-label="Proveedor">
                                            {row.supplier}
                                        </td>
                                        <td data-label="Pedidos">
                                            {row.orders}
                                        </td>
                                        <td data-label="Pendiente de pagar">
                                            {money(row.remainingCash)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </Panel>
                )}
            </PageShell>
        </>
    );
}
