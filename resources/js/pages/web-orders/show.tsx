import '@/../css/billing.css';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ExternalLink,
    PackageCheck,
    RotateCcw,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { WithdrawalItem } from '@/components/web-orders/withdrawals';
import type { Withdrawal } from '@/components/web-orders/withdrawals';

type Transaction = {
    id: number;
    type: 'capture' | 'refund' | 'intent' | string;
    success: boolean;
    driver: string;
    method: string | null;
    reference: string;
    amount: number;
    notes: string | null;
    created_at: string | null;
    refundable: number | null;
};
type Order = {
    id: number;
    reference: string;
    placed_at: string | null;
    customer: string;
    customer_type: 'retail' | 'business';
    email: string | null;
    phone: string | null;
    delivery: string | null;
    pickup: boolean;
    status: string;
    status_label: string;
    stock_status: string | null;
    warehouse: string | null;
    fulfillment: string | null;
    sales_document: { id: number; number: string } | null;
    invoice: {
        id: number;
        number: string;
        issued: boolean;
        simplified: boolean;
    } | null;
    credit_note: string | null;
    dispatched_at: string | null;
    withdrawals: Withdrawal[];
    issues: string[];
    shipping_address: Record<string, string> | null;
    order_lines: {
        description: string;
        option: string | null;
        identifier: string;
        quantity: number;
        unit_price: number;
        total: number;
    }[];
    totals: {
        sub_total: number;
        discount: number;
        shipping: number;
        tax: number;
        total: number;
    };
    transactions: Transaction[];
    lines: {
        product_id: number;
        sku: string | null;
        name: string;
        quantity: number;
        reserved: {
            warehouse: { name: string | null };
            quantity: number;
        }[];
    }[];
};

const money = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });
const date = (value: string | null) =>
    value
        ? new Date(value).toLocaleString('es-ES', {
              dateStyle: 'short',
              timeStyle: 'short',
          })
        : '—';
const statusTone: Record<string, string> = {
    'awaiting-payment': 'billing-state-pending',
    'payment-offline': 'billing-state-issued',
    'payment-received': 'billing-state-paid',
    'ready-for-pickup': 'billing-state-issued',
    dispatched: 'billing-state-paid',
    refunded: 'billing-state-pending',
};
const fulfillment: Record<string, string> = {
    pending: 'Por preparar',
    partial: 'Entrega parcial',
    complete: 'Entregado',
};
const stock: Record<string, string> = {
    reserved: 'Stock reservado',
    pending: 'Pendiente de stock',
    not_needed: 'Sin control de stock',
};
const transactionType: Record<string, string> = {
    capture: 'Cobro',
    refund: 'Devolución',
    intent: 'Autorización',
};

export default function WebOrder({
    order,
    statuses,
    panelUrl,
}: {
    order: Order;
    statuses: Record<string, string>;
    panelUrl: string | null;
}) {
    // Los intentos de pago (autorizaciones) no son movimientos de dinero.
    const movements = order.transactions.filter(
        (transaction) =>
            transaction.type === 'capture' || transaction.type === 'refund',
    );
    const charges = order.transactions.filter(
        (transaction) =>
            transaction.type === 'capture' &&
            transaction.success &&
            (transaction.refundable ?? 0) > 0,
    );

    return (
        <>
            <Head title={`Pedido ${order.reference}`} />
            <PageShell>
                <PageHeader
                    breadcrumbs={[
                        { title: 'Pedidos web', href: '/store/web-orders' },
                        {
                            title: order.reference,
                            href: `/store/web-orders/${order.id}`,
                        },
                    ]}
                    title={`Pedido ${order.reference}`}
                    description={
                        <>
                            {order.customer}
                            {order.customer_type === 'business' &&
                                ' · empresa'}{' '}
                            · {date(order.placed_at)}
                            {order.delivery && ` · ${order.delivery}`}
                        </>
                    }
                    metadata={
                        <span
                            className={`billing-state ${statusTone[order.status] ?? ''}`}
                        >
                            {order.status_label}
                        </span>
                    }
                    actions={
                        <>
                            {order.pickup &&
                                order.status === 'payment-received' && (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            router.post(
                                                `/store/web-orders/${order.id}/ready-for-pickup`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <PackageCheck className="size-4" />
                                        Listo para recoger
                                    </Button>
                                )}
                            <StatusDialog order={order} statuses={statuses} />
                            {charges.length > 0 && (
                                <RefundDialog order={order} charges={charges} />
                            )}
                            {panelUrl && (
                                <Button variant="ghost" asChild>
                                    <Link href={panelUrl}>
                                        Ver en el panel de la tienda
                                        <ExternalLink className="size-3.5" />
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                {order.issues.length > 0 && (
                    <ul className="grid gap-1 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        {order.issues.map((issue) => (
                            <li
                                key={issue}
                                className="flex items-start gap-1.5"
                            >
                                <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                                {issue}
                            </li>
                        ))}
                    </ul>
                )}

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <div className="grid gap-6">
                        {order.withdrawals.length > 0 && (
                            <section className="divide-y rounded-md border bg-card">
                                <div className="px-4 py-3 text-sm">
                                    <h2 className="font-medium">
                                        Desistimiento
                                    </h2>
                                    <p className="text-muted-foreground">
                                        {order.dispatched_at
                                            ? `Salida del almacén o recogida: ${date(order.dispatched_at)}. El plazo son 14 días naturales desde que el cliente recibe el pedido.`
                                            : 'El pedido no consta como entregado: no lo envíes sin hablar con el cliente.'}
                                        {order.customer_type === 'business' &&
                                            ' Compra de empresa: no tiene derecho de desistimiento.'}
                                    </p>
                                </div>
                                {order.withdrawals.map((withdrawal) => (
                                    <WithdrawalItem
                                        key={withdrawal.id}
                                        withdrawal={withdrawal}
                                    />
                                ))}
                            </section>
                        )}
                        <section className="rounded-md border bg-card">
                            <h2 className="border-b px-4 py-3 text-sm font-medium">
                                Artículos
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="billing-table">
                                    <thead>
                                        <tr>
                                            <th>Artículo</th>
                                            <th className="amount">Cantidad</th>
                                            <th className="amount">Precio</th>
                                            <th className="amount">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {order.order_lines.map((line) => (
                                            <tr key={line.identifier}>
                                                <td>
                                                    {line.description}
                                                    <small>
                                                        {line.identifier}
                                                        {line.option &&
                                                            ` · ${line.option}`}
                                                    </small>
                                                </td>
                                                <td className="amount">
                                                    {line.quantity}
                                                </td>
                                                <td className="amount">
                                                    {money(line.unit_price)}
                                                </td>
                                                <td className="amount">
                                                    {money(line.total)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <dl className="grid grid-cols-[1fr_auto] gap-x-6 gap-y-1 border-t px-4 py-3 text-sm">
                                <dt className="text-muted-foreground">
                                    Subtotal
                                </dt>
                                <dd className="text-right">
                                    {money(order.totals.sub_total)}
                                </dd>
                                {order.totals.discount > 0 && (
                                    <>
                                        <dt className="text-muted-foreground">
                                            Descuentos
                                        </dt>
                                        <dd className="text-right">
                                            −{money(order.totals.discount)}
                                        </dd>
                                    </>
                                )}
                                <dt className="text-muted-foreground">Envío</dt>
                                <dd className="text-right">
                                    {money(order.totals.shipping)}
                                </dd>
                                <dt className="text-muted-foreground">IVA</dt>
                                <dd className="text-right">
                                    {money(order.totals.tax)}
                                </dd>
                                <dt className="font-medium">Total</dt>
                                <dd className="text-right font-medium">
                                    {money(order.totals.total)}
                                </dd>
                            </dl>
                        </section>

                        <section className="rounded-md border bg-card">
                            <h2 className="border-b px-4 py-3 text-sm font-medium">
                                Cobros y devoluciones
                            </h2>
                            {movements.length === 0 ? (
                                <p className="px-4 py-6 text-sm text-muted-foreground">
                                    Este pedido no tiene cobros registrados.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="billing-table">
                                        <thead>
                                            <tr>
                                                <th>Fecha</th>
                                                <th>Movimiento</th>
                                                <th>Referencia</th>
                                                <th className="amount">
                                                    Importe
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {movements.map((transaction) => (
                                                <tr key={transaction.id}>
                                                    <td>
                                                        {date(
                                                            transaction.created_at,
                                                        )}
                                                    </td>
                                                    <td>
                                                        {transactionType[
                                                            transaction.type
                                                        ] ?? transaction.type}
                                                        {transaction.method &&
                                                            ` · ${transaction.method === 'bizum' ? 'Bizum' : transaction.method === 'stripe' ? 'Stripe' : 'Tarjeta'}`}
                                                        {!transaction.success && (
                                                            <Badge
                                                                variant="destructive"
                                                                className="ml-2"
                                                            >
                                                                Fallido
                                                            </Badge>
                                                        )}
                                                        {transaction.notes && (
                                                            <small>
                                                                {
                                                                    transaction.notes
                                                                }
                                                            </small>
                                                        )}
                                                    </td>
                                                    <td>
                                                        {transaction.reference}
                                                    </td>
                                                    <td className="amount">
                                                        {transaction.type ===
                                                        'refund'
                                                            ? `−${money(transaction.amount)}`
                                                            : money(
                                                                  transaction.amount,
                                                              )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>

                        {order.lines.length > 0 && (
                            <section className="rounded-md border bg-card">
                                <h2 className="border-b px-4 py-3 text-sm font-medium">
                                    Preparación
                                </h2>
                                <div className="overflow-x-auto">
                                    <table className="billing-table">
                                        <thead>
                                            <tr>
                                                <th>Artículo</th>
                                                <th className="amount">
                                                    Cantidad
                                                </th>
                                                <th>Reservado en</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {order.lines.map((line) => (
                                                <tr key={line.product_id}>
                                                    <td>
                                                        {line.name}
                                                        {line.sku && (
                                                            <small>
                                                                {line.sku}
                                                            </small>
                                                        )}
                                                    </td>
                                                    <td className="amount">
                                                        {line.quantity}
                                                    </td>
                                                    <td>
                                                        {line.reserved.length >
                                                        0
                                                            ? line.reserved
                                                                  .map(
                                                                      (
                                                                          reservation,
                                                                      ) =>
                                                                          `${reservation.warehouse.name ?? '—'} (${reservation.quantity})`,
                                                                  )
                                                                  .join(', ')
                                                            : 'Sin reserva'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        )}
                    </div>

                    <aside className="grid gap-4 lg:sticky lg:top-20">
                        <section className="rounded-md border bg-card p-4 text-sm">
                            <h2 className="mb-3 font-medium">En Arevantes</h2>
                            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                                <dt className="text-muted-foreground">
                                    Pedido de venta
                                </dt>
                                <dd>
                                    {order.sales_document ? (
                                        <Link
                                            href={`/sales/${order.sales_document.id}`}
                                            className="underline underline-offset-2"
                                        >
                                            {order.sales_document.number}
                                        </Link>
                                    ) : (
                                        '—'
                                    )}
                                    {order.fulfillment && (
                                        <div className="text-muted-foreground">
                                            {fulfillment[order.fulfillment] ??
                                                order.fulfillment}
                                        </div>
                                    )}
                                </dd>
                                <dt className="text-muted-foreground">Stock</dt>
                                <dd>
                                    {order.stock_status
                                        ? (stock[order.stock_status] ??
                                          order.stock_status)
                                        : '—'}
                                    {order.warehouse && (
                                        <div className="text-muted-foreground">
                                            {order.warehouse}
                                        </div>
                                    )}
                                </dd>
                                <dt className="text-muted-foreground">
                                    Factura
                                </dt>
                                <dd>
                                    {order.invoice ? (
                                        <Link
                                            href={`/sales/${order.invoice.id}`}
                                            className="underline underline-offset-2"
                                        >
                                            {order.invoice.issued
                                                ? order.invoice.number
                                                : 'Borrador'}
                                        </Link>
                                    ) : (
                                        '—'
                                    )}
                                    {order.invoice?.simplified && (
                                        <div className="text-muted-foreground">
                                            Simplificada
                                        </div>
                                    )}
                                </dd>
                                {order.credit_note && (
                                    <>
                                        <dt className="text-muted-foreground">
                                            Rectificativa
                                        </dt>
                                        <dd>{order.credit_note}</dd>
                                    </>
                                )}
                            </dl>
                        </section>
                        <section className="rounded-md border bg-card p-4 text-sm">
                            <h2 className="mb-3 font-medium">Cliente</h2>
                            <p>{order.customer}</p>
                            {order.email && (
                                <p className="text-muted-foreground">
                                    {order.email}
                                </p>
                            )}
                            {order.phone && (
                                <p className="text-muted-foreground">
                                    {order.phone}
                                </p>
                            )}
                            <h3 className="mt-4 mb-1 font-medium">
                                {order.pickup ? 'Recogida' : 'Envío'}
                            </h3>
                            {order.shipping_address ? (
                                <p className="text-muted-foreground">
                                    {Object.values(order.shipping_address).join(
                                        ', ',
                                    )}
                                </p>
                            ) : (
                                <p className="text-muted-foreground">
                                    {order.delivery ?? '—'}
                                </p>
                            )}
                        </section>
                    </aside>
                </div>
            </PageShell>
        </>
    );
}

function StatusDialog({
    order,
    statuses,
}: {
    order: Order;
    statuses: Record<string, string>;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ status: order.status });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/store/web-orders/${order.id}/status`, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">Cambiar estado</Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Cambiar estado del pedido</DialogTitle>
                        <DialogDescription>
                            El estado es el que ve el cliente en «Mi cuenta». La
                            preparación y la entrega se registran en el pedido
                            de venta.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="order-status">Estado</Label>
                        <select
                            id="order-status"
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                            value={form.data.status}
                            onChange={(event) =>
                                form.setData('status', event.target.value)
                            }
                        >
                            {Object.entries(statuses).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        {form.errors.status && (
                            <p className="text-sm text-destructive">
                                {form.errors.status}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={
                                form.processing ||
                                form.data.status === order.status
                            }
                        >
                            Guardar estado
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function RefundDialog({
    order,
    charges,
}: {
    order: Order;
    charges: Transaction[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        transaction: charges[0].id,
        amount: (charges[0].refundable ?? 0).toFixed(2),
        notes: '',
        confirm: false,
    });
    const selected =
        charges.find((charge) => charge.id === form.data.transaction) ??
        charges[0];
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/store/web-orders/${order.id}/refund`, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <RotateCcw className="size-4" />
                    Devolver dinero
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Devolver dinero al cliente</DialogTitle>
                        <DialogDescription>
                            Se devuelve por la pasarela con la que pagó. Si se
                            devuelve todo el pedido, la factura rectificativa se
                            emite sola; si es una parte, queda avisado para
                            prepararla desde la factura.
                        </DialogDescription>
                    </DialogHeader>
                    {charges.length > 1 && (
                        <div className="grid gap-2">
                            <Label htmlFor="refund-charge">Cobro</Label>
                            <select
                                id="refund-charge"
                                className="h-9 rounded-md border bg-background px-3 text-sm"
                                value={form.data.transaction}
                                onChange={(event) => {
                                    const charge = charges.find(
                                        (item) =>
                                            item.id ===
                                            Number(event.target.value),
                                    );
                                    form.setData({
                                        ...form.data,
                                        transaction: Number(event.target.value),
                                        amount: (
                                            charge?.refundable ?? 0
                                        ).toFixed(2),
                                    });
                                }}
                            >
                                {charges.map((charge) => (
                                    <option key={charge.id} value={charge.id}>
                                        {money(charge.amount)} ·{' '}
                                        {charge.reference}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="refund-amount">Importe (€)</Label>
                        <Input
                            id="refund-amount"
                            type="number"
                            inputMode="decimal"
                            step="0.01"
                            min="0.01"
                            max={selected.refundable ?? undefined}
                            value={form.data.amount}
                            onChange={(event) =>
                                form.setData('amount', event.target.value)
                            }
                        />
                        <p className="text-xs text-muted-foreground">
                            Queda por devolver de este cobro:{' '}
                            {money(selected.refundable ?? 0)}
                        </p>
                        {form.errors.amount && (
                            <p className="text-sm text-destructive">
                                {form.errors.amount}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="refund-notes">Motivo (opcional)</Label>
                        <Textarea
                            id="refund-notes"
                            maxLength={255}
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                    </div>
                    <label className="flex items-start gap-2 text-sm">
                        <Checkbox
                            checked={form.data.confirm}
                            onCheckedChange={(value) =>
                                form.setData('confirm', value === true)
                            }
                        />
                        <span>
                            Confirmo que se devuelvan{' '}
                            {money(Number(form.data.amount) || 0)} al cliente.
                            No se puede deshacer.
                        </span>
                    </label>
                    {form.errors.confirm && (
                        <p className="text-sm text-destructive">
                            {form.errors.confirm}
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={form.processing || !form.data.confirm}
                        >
                            Devolver {money(Number(form.data.amount) || 0)}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
