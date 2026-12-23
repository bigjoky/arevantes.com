import { Head, Link, router, useForm } from '@inertiajs/react';
import { PackageCheck } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Page<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};
type Order = {
    id: number;
    number: string;
    supplier: string | null;
    expected_on: string | null;
    is_late: boolean;
    destination_warehouse: { name: string } | null;
    installation: { reference: string } | null;
    work_order: { number: string } | null;
    pending_lines: number;
    pending_units: number;
};
type Unexpected = {
    id: number;
    supplier_name: string | null;
    supplier_delivery_note: string | null;
    notes: string | null;
    status: string;
    decision_notes: string | null;
    created_at: string;
    user: { name: string };
    warehouse: { name: string } | null;
    reviewer: { name: string } | null;
    purchase_document: { id: number; number: string } | null;
};
type OpenOrder = {
    id: number;
    number: string;
    supplier: { legal_name: string } | null;
};
type Props = {
    view: 'expected' | 'unexpected';
    search: string;
    today: string;
    dates: { from: string | null; to: string | null };
    orders: Page<Order> | null;
    unexpected: Page<Unexpected> | null;
    pendingUnexpected: number;
    openOrders: OpenOrder[];
    canManage: boolean;
};

const units = (value: number) =>
    value.toLocaleString('es-ES', { maximumFractionDigits: 3 });
const day = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });

export default function PurchaseReceiptsIndex(props: Props) {
    const { view, pendingUnexpected, canManage } = props;
    const page = props.orders ?? props.unexpected;

    return (
        <>
            <Head title="Recepciones" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-xl font-semibold">Recepciones</h1>
                    <p className="text-sm text-muted-foreground">
                        Pedidos pendientes de llegar y material que llegó sin
                        pedido.
                    </p>
                </header>
                {canManage && (
                    <nav className="flex gap-6 border-b text-sm">
                        {[
                            ['expected', 'Por llegar'],
                            ['unexpected', `Sin pedido (${pendingUnexpected})`],
                        ].map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/purchase-receipts?view=${key}`}
                                aria-current={view === key ? 'page' : undefined}
                                className={`-mb-px border-b-2 py-2 ${view === key ? 'border-foreground font-medium' : 'border-transparent text-muted-foreground'}`}
                            >
                                {label}
                            </Link>
                        ))}
                    </nav>
                )}
                {view === 'expected' ? (
                    <Expected {...props} />
                ) : (
                    <section className="divide-y border-y">
                        {props.unexpected?.data.map((receipt) => (
                            <UnexpectedRow
                                key={receipt.id}
                                receipt={receipt}
                                orders={props.openOrders}
                            />
                        ))}
                        {props.unexpected?.data.length === 0 && (
                            <Nothing>
                                No se ha comunicado material sin pedido.
                            </Nothing>
                        )}
                    </section>
                )}
                {page && (page.prev_page_url || page.next_page_url) && (
                    <div className="flex gap-2">
                        {page.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={page.prev_page_url}>
                                    Anteriores
                                </Link>
                            </Button>
                        )}
                        {page.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={page.next_page_url}>
                                    Siguientes
                                </Link>
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

function Nothing({ children }: { children: React.ReactNode }) {
    return (
        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
            <PackageCheck className="size-6" />
            {children}
        </div>
    );
}

function Expected({ orders, search, today, dates }: Props) {
    const groups = new Map<string, Order[]>();
    orders?.data.forEach((order) => {
        const key = order.is_late
            ? 'Con retraso'
            : order.expected_on === null
              ? 'Sin fecha prevista'
              : order.expected_on === today
                ? 'Hoy'
                : day(order.expected_on);
        groups.set(key, [...(groups.get(key) ?? []), order]);
    });

    return (
        <>
            {(dates.from || dates.to) && (
                <p className="text-sm">
                    {dates.from
                        ? `Llegadas previstas del ${day(dates.from)}${dates.to && dates.to !== dates.from ? ` al ${day(dates.to)}` : ''}.`
                        : `Llegadas previstas hasta el ${day(dates.to as string)}.`}{' '}
                    <Link href="/purchase-receipts" className="underline">
                        Ver todas
                    </Link>
                </p>
            )}
            <form
                className="flex max-w-md gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    const value = new FormData(event.currentTarget).get(
                        'search',
                    ) as string;
                    router.get(
                        '/purchase-receipts',
                        value ? { search: value } : {},
                    );
                }}
            >
                <Input
                    name="search"
                    defaultValue={search}
                    maxLength={100}
                    aria-label="Buscar pedido, proveedor o material"
                    placeholder="Pedido, proveedor o material"
                />
                <Button variant="outline">Buscar</Button>
            </form>
            {[...groups].map(([label, rows]) => (
                <section key={label}>
                    <h2
                        className={`pb-2 font-medium first-letter:uppercase ${label === 'Con retraso' ? 'text-destructive' : ''}`}
                    >
                        {label}
                    </h2>
                    <ul className="divide-y border-y">
                        {rows.map((order) => (
                            <li
                                key={order.id}
                                className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                            >
                                <div>
                                    <p className="font-medium">
                                        {order.supplier} · {order.number}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {units(order.pending_units)} unidades en{' '}
                                        {order.pending_lines}{' '}
                                        {order.pending_lines === 1
                                            ? 'línea'
                                            : 'líneas'}
                                        {order.is_late &&
                                            order.expected_on &&
                                            ` · previsto el ${day(order.expected_on)}`}
                                        {order.destination_warehouse &&
                                            ` · ${order.destination_warehouse.name}`}
                                        {order.installation &&
                                            ` · ${order.installation.reference}`}
                                        {order.work_order &&
                                            ` · ${order.work_order.number}`}
                                    </p>
                                </div>
                                <Button variant="outline" asChild>
                                    <Link
                                        href={`/purchases/${order.id}#receipts`}
                                    >
                                        Recibir
                                    </Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
            {orders?.data.length === 0 && (
                <Nothing>
                    {search
                        ? 'Ningún pedido pendiente coincide con la búsqueda.'
                        : 'No hay pedidos pendientes de llegar.'}
                </Nothing>
            )}
        </>
    );
}

function UnexpectedRow({
    receipt,
    orders,
}: {
    receipt: Unexpected;
    orders: OpenOrder[];
}) {
    return (
        <article className="grid gap-4 py-4 lg:grid-cols-2">
            <div className="grid content-start gap-1 text-sm">
                <h2 className="font-medium">
                    {receipt.supplier_name ?? 'Proveedor desconocido'}
                    {receipt.supplier_delivery_note &&
                        ` · albarán ${receipt.supplier_delivery_note}`}
                </h2>
                <p className="text-muted-foreground">
                    {receipt.user.name} ·{' '}
                    {new Date(receipt.created_at).toLocaleString('es-ES', {
                        dateStyle: 'short',
                        timeStyle: 'short',
                    })}
                    {receipt.warehouse && ` · ${receipt.warehouse.name}`}
                </p>
                {receipt.notes && (
                    <p className="whitespace-pre-line">{receipt.notes}</p>
                )}
                <a
                    href={`/purchase-receipts/unexpected/${receipt.id}/photo`}
                    target="_blank"
                    rel="noreferrer"
                    className="w-fit underline underline-offset-2"
                >
                    Ver foto
                </a>
            </div>
            {receipt.status === 'pending' ? (
                <Resolve receipt={receipt} orders={orders} />
            ) : (
                <div className="text-sm text-muted-foreground">
                    <p>
                        {receipt.status === 'registered'
                            ? 'Registrado'
                            : 'Cerrado sin registrar'}
                        {receipt.reviewer && ` por ${receipt.reviewer.name}`}
                    </p>
                    {receipt.purchase_document && (
                        <Link
                            className="underline underline-offset-2"
                            href={`/purchases/${receipt.purchase_document.id}`}
                        >
                            {receipt.purchase_document.number}
                        </Link>
                    )}
                    {receipt.decision_notes && <p>{receipt.decision_notes}</p>}
                </div>
            )}
        </article>
    );
}

function Resolve({
    receipt,
    orders,
}: {
    receipt: Unexpected;
    orders: OpenOrder[];
}) {
    const form = useForm({
        status: 'registered',
        purchase_document_id: '',
        decision_notes: '',
    });
    const registering = form.data.status === 'registered';

    return (
        <form
            className="grid content-start gap-3 text-sm"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(
                    `/purchase-receipts/unexpected/${receipt.id}/resolve`,
                    { preserveScroll: true },
                );
            }}
        >
            <p className="text-muted-foreground">
                Este aviso no cambia las existencias. Regístralo creando o
                recibiendo su pedido y enlázalo aquí.
            </p>
            <label className="grid gap-1">
                Qué se ha hecho
                <select
                    className="h-9 rounded-md border bg-transparent px-3"
                    value={form.data.status}
                    onChange={(event) =>
                        form.setData('status', event.target.value)
                    }
                >
                    <option value="registered">Está en un pedido</option>
                    <option value="dismissed">Cerrar sin registrar</option>
                </select>
            </label>
            {registering && (
                <label className="grid gap-1">
                    Pedido
                    <select
                        required
                        className="h-9 rounded-md border bg-transparent px-3"
                        value={form.data.purchase_document_id}
                        onChange={(event) =>
                            form.setData(
                                'purchase_document_id',
                                event.target.value,
                            )
                        }
                    >
                        <option value="">Seleccionar</option>
                        {orders.map((order) => (
                            <option key={order.id} value={order.id}>
                                {order.number} · {order.supplier?.legal_name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            <label className="grid gap-1">
                {registering ? 'Nota (opcional)' : 'Motivo'}
                <Input
                    required={!registering}
                    minLength={3}
                    maxLength={2000}
                    value={form.data.decision_notes}
                    onChange={(event) =>
                        form.setData('decision_notes', event.target.value)
                    }
                />
            </label>
            {Object.entries(form.errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
            <Button className="w-fit" disabled={form.processing}>
                Cerrar aviso
            </Button>
        </form>
    );
}
