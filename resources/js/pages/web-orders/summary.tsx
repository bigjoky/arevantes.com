import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Landmark } from 'lucide-react';
import { ModuleNavigation } from '@/components/module-navigation';
import { Input } from '@/components/ui/input';

type Group = { key: string; orders: number; base: number };
type Props = {
    month: string;
    totals: {
        orders: number;
        base: number;
        vat: number;
        total: number;
        average: number | null;
        credit_notes: number;
        credited: number;
        simplified: number;
    };
    by_customer_type: Group[];
    by_delivery: Group[];
    top_products: {
        sku: string | null;
        name: string | null;
        quantity: number;
        base: number;
    }[];
    payouts: {
        date: string;
        payments: number;
        card: number;
        bizum: number;
        stripe: number;
        amount: number;
        reconciled: number;
        pending: number;
    }[];
};

const labels: Record<string, string> = {
    retail: 'Particulares',
    business: 'Empresas',
    shipping: 'Envío a domicilio',
    pickup: 'Recogida en almacén',
};
const money = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });
const day = (value: string) =>
    new Date(`${value}T12:00:00`).toLocaleDateString('es-ES', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    });

export default function WebOrdersSummary({
    month,
    totals,
    by_customer_type,
    by_delivery,
    top_products,
    payouts,
}: Props) {
    const pending = payouts.reduce((sum, payout) => sum + payout.pending, 0);

    return (
        <>
            <Head title="Resumen de la tienda online" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <Link
                            href="/store/web-orders"
                            className="inline-flex items-center gap-1 text-sm text-muted-foreground"
                        >
                            <ArrowLeft className="size-3.5" />
                            Pedidos web
                        </Link>
                        <h1 className="text-xl font-semibold">
                            Resumen de la tienda online
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Ventas facturadas en el mes y cobros de la pasarela
                            por día, con lo ya conciliado con el banco.
                        </p>
                    </div>
                    <label className="grid gap-1 text-sm">
                        Mes
                        <Input
                            type="month"
                            value={month}
                            onChange={(event) =>
                                event.target.value &&
                                router.get(
                                    '/store/web-orders/summary',
                                    { month: event.target.value },
                                    { preserveScroll: true },
                                )
                            }
                            className="w-44"
                        />
                    </label>
                </header>
                <ModuleNavigation />

                <section className="grid grid-cols-2 border-y lg:grid-cols-4">
                    <Figure label="Pedidos facturados" value={totals.orders} />
                    <Figure label="Base imponible" value={money(totals.base)} />
                    <Figure label="IVA repercutido" value={money(totals.vat)} />
                    <Figure
                        label="Ticket medio (IVA incl.)"
                        value={
                            totals.average === null
                                ? '—'
                                : money(totals.average)
                        }
                    />
                </section>
                <p className="-mt-3 text-sm text-muted-foreground">
                    {totals.simplified} con factura simplificada ·{' '}
                    {totals.credit_notes} abonos por {money(totals.credited)}
                </p>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Breakdown
                        title="Por tipo de cliente"
                        rows={by_customer_type}
                    />
                    <Breakdown title="Por entrega" rows={by_delivery} />
                </div>

                <section className="grid gap-2">
                    <h2 className="font-medium">Artículos más vendidos</h2>
                    {top_products.length === 0 ? (
                        <Empty />
                    ) : (
                        <table className="w-full text-sm">
                            <thead className="text-left text-muted-foreground">
                                <tr className="border-b">
                                    <th className="py-2 font-normal">
                                        Artículo
                                    </th>
                                    <th className="py-2 text-right font-normal">
                                        Unidades
                                    </th>
                                    <th className="py-2 text-right font-normal">
                                        Base
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {top_products.map((product) => (
                                    <tr key={`${product.sku}-${product.name}`}>
                                        <td className="py-2">
                                            {product.name}
                                            {product.sku && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {product.sku}
                                                </span>
                                            )}
                                        </td>
                                        <td className="py-2 text-right tabular-nums">
                                            {product.quantity.toLocaleString(
                                                'es-ES',
                                            )}
                                        </td>
                                        <td className="py-2 text-right tabular-nums">
                                            {money(product.base)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>

                <section className="grid gap-2">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 className="font-medium">
                            Cobros de la pasarela por día
                        </h2>
                        <a
                            href="/banking"
                            className="inline-flex items-center gap-1 text-sm underline underline-offset-2"
                        >
                            <Landmark className="size-3.5" />
                            Conciliar en Bancos
                        </a>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        El banco abona los cobros de tarjeta en una remesa por
                        día. Cada fila es lo que debería aparecer en el
                        extracto; se concilia cobro a cobro en Bancos.
                        {pending > 0 &&
                            ` Quedan ${money(pending)} sin conciliar.`}
                    </p>
                    {payouts.length === 0 ? (
                        <Empty />
                    ) : (
                        <table className="w-full text-sm">
                            <thead className="text-left text-muted-foreground">
                                <tr className="border-b">
                                    <th className="py-2 font-normal">Día</th>
                                    <th className="py-2 text-right font-normal">
                                        Cobros
                                    </th>
                                    <th className="py-2 text-right font-normal">
                                        Tarjeta
                                    </th>
                                    <th className="py-2 text-right font-normal">
                                        Bizum
                                    </th>
                                    <th className="py-2 text-right font-normal">
                                        Stripe
                                    </th>
                                    <th className="py-2 text-right font-normal">
                                        Conciliado
                                    </th>
                                    <th className="py-2 text-right font-normal">
                                        Pendiente
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {payouts.map((payout) => (
                                    <tr key={payout.date}>
                                        <td className="py-2">
                                            {day(payout.date)}
                                        </td>
                                        <td className="py-2 text-right tabular-nums">
                                            {payout.payments}
                                        </td>
                                        <td className="py-2 text-right tabular-nums">
                                            {money(payout.card)}
                                        </td>
                                        <td className="py-2 text-right tabular-nums">
                                            {money(payout.bizum)}
                                        </td>
                                        <td className="py-2 text-right tabular-nums">
                                            {money(payout.stripe)}
                                        </td>
                                        <td className="py-2 text-right tabular-nums">
                                            {money(payout.reconciled)}
                                        </td>
                                        <td
                                            className={`py-2 text-right tabular-nums ${payout.pending > 0 ? 'font-medium' : 'text-muted-foreground'}`}
                                        >
                                            {money(payout.pending)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            </div>
        </>
    );
}

function Figure({ label, value }: { label: string; value: string | number }) {
    return (
        <div className="border-r p-4 last:border-0">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div className="mt-1 text-2xl font-semibold tabular-nums">
                {value}
            </div>
        </div>
    );
}

function Breakdown({ title, rows }: { title: string; rows: Group[] }) {
    return (
        <section className="grid content-start gap-2">
            <h2 className="font-medium">{title}</h2>
            {rows.length === 0 ? (
                <Empty />
            ) : (
                <ul className="divide-y border-y text-sm">
                    {rows.map((row) => (
                        <li
                            key={row.key}
                            className="flex justify-between gap-3 py-2"
                        >
                            <span>{labels[row.key] ?? row.key}</span>
                            <span className="tabular-nums">
                                {row.orders} · {money(row.base)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function Empty() {
    return (
        <p className="border-y py-6 text-center text-sm text-muted-foreground">
            Sin ventas facturadas este mes.
        </p>
    );
}
