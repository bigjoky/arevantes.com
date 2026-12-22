import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ChartColumn,
    ExternalLink,
    PackageCheck,
} from 'lucide-react';
import { ModuleNavigation } from '@/components/module-navigation';
import { Badge } from '@/components/ui/badge';
import { WithdrawalItem } from '@/components/web-orders/withdrawals';
import type { Withdrawal } from '@/components/web-orders/withdrawals';

type WebOrder = {
    id: number;
    reference: string;
    placed_at: string | null;
    customer: string;
    customer_type: 'retail' | 'business';
    email: string | null;
    total: number;
    delivery: string | null;
    pickup: boolean;
    status: string;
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
    issues: string[];
};
type Props = {
    orders: WebOrder[];
    counts: Record<string, number>;
    tab: string;
    withdrawals: Withdrawal[];
    panelUrl: string | null;
};

const tabs: Record<string, string> = {
    attention: 'Requieren atención',
    to_prepare: 'Por preparar',
    dispatched: 'Enviados o recogidos',
    all: 'Todos',
};
const stock: Record<string, string> = {
    reserved: 'Stock reservado',
    pending: 'Pendiente de stock',
    not_needed: 'Sin control de stock',
};
const fulfillment: Record<string, string> = {
    pending: 'Por preparar',
    partial: 'Entrega parcial',
    complete: 'Entregado',
};
const money = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });

export default function WebOrders({
    orders,
    counts,
    tab,
    withdrawals,
    panelUrl,
}: Props) {
    return (
        <>
            <Head title="Pedidos web" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">Pedidos web</h1>
                        <p className="text-sm text-muted-foreground">
                            Pedidos pagados en Suministros Arevantes y lo que
                            han generado aquí: pedido de venta, reserva y
                            factura.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-4">
                        <Link
                            href="/store/web-orders/summary"
                            className="inline-flex items-center gap-1 text-sm underline underline-offset-2"
                        >
                            <ChartColumn className="size-3.5" />
                            Resumen del mes
                        </Link>
                        {panelUrl && (
                            <a
                                href={panelUrl}
                                className="inline-flex items-center gap-1 text-sm underline underline-offset-2"
                            >
                                Abrir en el panel de la tienda
                                <ExternalLink className="size-3.5" />
                            </a>
                        )}
                    </div>
                </header>
                <ModuleNavigation />
                {withdrawals.length > 0 && (
                    <section className="divide-y rounded-md border border-amber-300 dark:border-amber-900">
                        <h2 className="px-4 py-3 text-sm font-medium">
                            Desistimientos sin pedido reconocido
                        </h2>
                        {withdrawals.map((withdrawal) => (
                            <div key={withdrawal.id}>
                                <p className="px-4 pt-3 text-sm">
                                    {`Pedido indicado: ${withdrawal.reference}`}
                                </p>
                                <WithdrawalItem withdrawal={withdrawal} />
                            </div>
                        ))}
                    </section>
                )}
                <nav className="grid grid-cols-2 border-y sm:grid-cols-4">
                    {Object.entries(tabs).map(([name, label]) => (
                        <Link
                            key={name}
                            href={`/store/web-orders?tab=${name}`}
                            aria-current={tab === name ? 'page' : undefined}
                            className={`border-r p-4 last:border-0 ${tab === name ? 'bg-muted' : ''}`}
                        >
                            <div className="text-sm text-muted-foreground">
                                {label}
                            </div>
                            <div className="mt-1 text-2xl font-semibold">
                                {counts[name] ?? 0}
                            </div>
                        </Link>
                    ))}
                </nav>
                <section className="divide-y border-y">
                    {orders.map((order) => (
                        <OrderRow key={order.id} order={order} />
                    ))}
                    {orders.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <PackageCheck className="size-6" />
                            No hay pedidos web en esta vista.
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

function OrderRow({ order }: { order: WebOrder }) {
    return (
        <article className="grid gap-4 py-4 lg:grid-cols-[1.2fr_1fr]">
            <div className="grid content-start gap-1 text-sm">
                <h2 className="flex flex-wrap items-center gap-2 font-medium">
                    <Link
                        href={`/store/web-orders/${order.id}`}
                        className="underline-offset-2 hover:underline"
                    >
                        Pedido {order.reference}
                    </Link>
                    <span className="font-normal text-muted-foreground">
                        {money(order.total)}
                    </span>
                    {order.customer_type === 'business' && (
                        <Badge variant="secondary">Empresa</Badge>
                    )}
                </h2>
                <p>
                    {order.customer}
                    {order.email && (
                        <span className="text-muted-foreground">
                            {' '}
                            · {order.email}
                        </span>
                    )}
                </p>
                <p className="text-muted-foreground">
                    {order.placed_at &&
                        new Date(order.placed_at).toLocaleString('es-ES', {
                            dateStyle: 'short',
                            timeStyle: 'short',
                        })}
                    {order.delivery && ` · ${order.delivery}`}
                </p>
                {order.issues.length > 0 && (
                    <ul className="mt-1 grid gap-1">
                        {order.issues.map((issue) => (
                            <li
                                key={issue}
                                className="flex items-start gap-1.5 text-amber-700 dark:text-amber-300"
                            >
                                <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                                {issue}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <dl className="grid content-start gap-1 text-sm sm:grid-cols-[auto_1fr] sm:gap-x-4">
                <dt className="text-muted-foreground">Pedido de venta</dt>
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
                    {order.fulfillment &&
                        ` · ${fulfillment[order.fulfillment] ?? order.fulfillment}`}
                </dd>
                <dt className="text-muted-foreground">Stock</dt>
                <dd>
                    {order.stock_status
                        ? (stock[order.stock_status] ?? order.stock_status)
                        : '—'}
                    {order.warehouse && ` · ${order.warehouse}`}
                </dd>
                <dt className="text-muted-foreground">Factura</dt>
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
                    {order.invoice?.simplified && ' · simplificada'}
                </dd>
            </dl>
        </article>
    );
}
