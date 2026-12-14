import { Head, Link, useForm } from '@inertiajs/react';
import { ClipboardList, Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

type Line = {
    id: number;
    product: {
        id: number;
        sku: string;
        name: string;
        unit: string | null;
        track_serials: boolean;
    } | null;
    free_text: string | null;
    quantity: number;
    decision: string | null;
    approved_quantity: number | null;
    fulfilled_quantity: number;
    purchase: {
        id: number;
        number: string;
        status: string;
        expected_on: string | null;
    } | null;
};
type MaterialRequest = {
    id: number;
    status: string;
    urgency: string;
    needed_by: string | null;
    notes: string | null;
    requester: { name: string };
    warehouse: { id: number; name: string } | null;
    work_order: { number: string } | null;
    installation: { id: number; reference: string } | null;
    reviewer: string | null;
    decision_notes: string | null;
    lines: Line[];
    can_review: boolean;
    created_at: string;
};
type Product = {
    id: number;
    sku: string;
    name: string;
    track_serials: boolean;
};
type Warehouse = { id: number; code: string; name: string };
type Options = {
    availability: Record<string, { warehouse_id: number; available: number }[]>;
    preferredSuppliers: Record<string, number>;
    products: Product[];
    warehouses: Warehouse[];
    suppliers: { id: number; legal_name: string }[];
};
type Props = Options & {
    requests: {
        data: MaterialRequest[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    counts: Record<string, number>;
    activeStatus: string;
};

const tabs: Record<string, string> = {
    pending: 'Pendientes',
    active: 'En curso',
    fulfilled: 'Completadas',
    closed: 'Rechazadas o canceladas',
};
const statuses: Record<string, string> = {
    pending: 'Pendiente',
    approved: 'Aprobada',
    partially_fulfilled: 'Servida en parte',
    fulfilled: 'Completada',
    rejected: 'Rechazada',
    cancelled: 'Cancelada',
};
const control = 'h-9 w-full min-w-0 rounded-md border bg-transparent px-3';
const units = (value: number) =>
    value.toLocaleString('es-ES', { maximumFractionDigits: 3 });
const day = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('es-ES');

export default function MaterialRequestsIndex(props: Props) {
    const { requests, counts, activeStatus } = props;

    return (
        <>
            <Head title="Solicitudes de material" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">
                            Solicitudes de material
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Decide si cada material sale de existencias, se
                            compra o se rechaza.
                        </p>
                    </div>
                    <CreateRequest {...props} />
                </header>
                <nav className="grid grid-cols-2 border-y sm:grid-cols-4">
                    {Object.entries(tabs).map(([status, label]) => (
                        <Link
                            key={status}
                            href={`/inventory/requests?status=${status}`}
                            aria-current={
                                activeStatus === status ? 'page' : undefined
                            }
                            className={`border-r p-4 last:border-0 ${activeStatus === status ? 'bg-muted' : ''}`}
                        >
                            <div className="text-sm text-muted-foreground">
                                {label}
                            </div>
                            <div className="mt-1 text-2xl font-semibold">
                                {counts[status] ?? 0}
                            </div>
                        </Link>
                    ))}
                </nav>
                <section className="divide-y border-y">
                    {requests.data.map((request) => (
                        <RequestRow
                            key={request.id}
                            request={request}
                            options={props}
                        />
                    ))}
                    {requests.data.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <ClipboardList className="size-6" />
                            No hay solicitudes en este estado.
                        </div>
                    )}
                </section>
                {(requests.prev_page_url || requests.next_page_url) && (
                    <div className="flex gap-2">
                        {requests.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={requests.prev_page_url}>
                                    Anteriores
                                </Link>
                            </Button>
                        )}
                        {requests.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={requests.next_page_url}>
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

function RequestRow({
    request,
    options,
}: {
    request: MaterialRequest;
    options: Options;
}) {
    const destination = [
        request.warehouse?.name,
        request.installation?.reference,
        request.work_order?.number,
    ].filter(Boolean);

    return (
        <article className="grid gap-4 py-5">
            <div className="grid gap-1 text-sm">
                <h2 className="font-medium">
                    Solicitud #{request.id} · {request.requester.name}{' '}
                    {request.urgency === 'urgent' && (
                        <span className="text-destructive">Urgente</span>
                    )}
                </h2>
                <p className="text-muted-foreground">
                    Para {destination.join(' · ')}
                    {request.needed_by &&
                        ` · se necesita el ${day(request.needed_by)}`}
                    {` · pedida el ${new Date(request.created_at).toLocaleDateString('es-ES')}`}
                </p>
                {request.notes && (
                    <p className="whitespace-pre-line">{request.notes}</p>
                )}
            </div>
            {request.can_review ? (
                <Review request={request} options={options} />
            ) : (
                <Decided request={request} />
            )}
        </article>
    );
}

function Decided({ request }: { request: MaterialRequest }) {
    return (
        <div className="grid gap-2 text-sm">
            <ul className="grid gap-1">
                {request.lines.map((line) => (
                    <li key={line.id}>
                        {units(line.approved_quantity || line.quantity)} ×{' '}
                        {line.product?.name ?? line.free_text}{' '}
                        <span className="text-muted-foreground">
                            {line.decision === 'reject' && 'Rechazado'}
                            {line.decision === 'stock' &&
                                'Servido de existencias'}
                            {line.decision === 'purchase' &&
                                `Comprado: han llegado ${units(line.fulfilled_quantity)}`}
                        </span>
                        {line.purchase && (
                            <>
                                {' '}
                                <Link
                                    className="underline underline-offset-2"
                                    href={`/purchases/${line.purchase.id}`}
                                >
                                    {line.purchase.number}
                                </Link>
                                {line.purchase.expected_on &&
                                    ` (previsto ${day(line.purchase.expected_on)})`}
                            </>
                        )}
                    </li>
                ))}
            </ul>
            <p className="text-muted-foreground">
                {statuses[request.status]}
                {request.reviewer && ` · revisada por ${request.reviewer}`}
                {request.decision_notes && ` · ${request.decision_notes}`}
            </p>
        </div>
    );
}

function Review({
    request,
    options,
}: {
    request: MaterialRequest;
    options: Options;
}) {
    const { availability, preferredSuppliers, products, warehouses } = options;
    /** Solo puede servirse desde otro almacén, salvo que se reserve para una instalación. */
    const sources = (line: Line) =>
        (line.product ? (availability[line.product.id] ?? []) : []).filter(
            (source) =>
                request.installation ||
                source.warehouse_id !== request.warehouse?.id,
        );
    const form = useForm({
        decision_notes: '',
        lines: request.lines.map((line) => {
            const source = sources(line).find(
                (option) => option.available >= line.quantity,
            );

            return {
                line_id: line.id,
                decision: source ? 'stock' : 'purchase',
                quantity: String(line.quantity),
                product_id: String(line.product?.id ?? ''),
                warehouse_id: String(source?.warehouse_id ?? ''),
                supplier_id: String(
                    (line.product && preferredSuppliers[line.product.id]) || '',
                ),
                serials: '',
            };
        }),
    });
    const setLine = (
        index: number,
        values: Partial<(typeof form.data.lines)[number]>,
    ) =>
        form.setData(
            'lines',
            form.data.lines.map((line, position) =>
                position === index ? { ...line, ...values } : line,
            ),
        );
    const allRejected = form.data.lines.every(
        (line) => line.decision === 'reject',
    );

    return (
        <form
            className="grid gap-4 text-sm"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/inventory/requests/${request.id}/approve`, {
                    preserveScroll: true,
                });
            }}
        >
            {request.lines.map((line, index) => {
                const data = form.data.lines[index];
                const product = products.find(
                    (option) => String(option.id) === data.product_id,
                );

                return (
                    <fieldset
                        key={line.id}
                        className="grid items-end gap-3 rounded-md border p-3 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <div className="self-center">
                            <p className="font-medium">
                                {units(line.quantity)} {line.product?.unit} ×{' '}
                                {line.product?.name ?? line.free_text}
                            </p>
                            <p className="text-muted-foreground">
                                {line.product?.sku ?? 'Fuera de catálogo'}
                            </p>
                        </div>
                        <label className="grid gap-1">
                            Decisión
                            <select
                                className={control}
                                value={data.decision}
                                onChange={(event) =>
                                    setLine(index, {
                                        decision: event.target.value,
                                    })
                                }
                            >
                                <option
                                    value="stock"
                                    disabled={sources(line).length === 0}
                                >
                                    Servir de existencias
                                </option>
                                <option value="purchase">Comprar</option>
                                <option value="reject">Rechazar</option>
                            </select>
                        </label>
                        {data.decision !== 'reject' && (
                            <label className="grid gap-1">
                                Cantidad
                                <Input
                                    required
                                    type="number"
                                    min="0.001"
                                    step="0.001"
                                    max={line.quantity}
                                    value={data.quantity}
                                    onChange={(event) =>
                                        setLine(index, {
                                            quantity: event.target.value,
                                        })
                                    }
                                />
                            </label>
                        )}
                        {data.decision === 'stock' && (
                            <label className="grid gap-1">
                                Sale de
                                <select
                                    required
                                    className={control}
                                    value={data.warehouse_id}
                                    onChange={(event) =>
                                        setLine(index, {
                                            warehouse_id: event.target.value,
                                        })
                                    }
                                >
                                    <option value="">Seleccionar</option>
                                    {sources(line).map((source) => (
                                        <option
                                            key={source.warehouse_id}
                                            value={source.warehouse_id}
                                        >
                                            {
                                                warehouses.find(
                                                    (warehouse) =>
                                                        warehouse.id ===
                                                        source.warehouse_id,
                                                )?.name
                                            }{' '}
                                            (hay {units(source.available)})
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {data.decision === 'purchase' && (
                            <label className="grid gap-1">
                                Proveedor
                                <select
                                    required
                                    className={control}
                                    value={data.supplier_id}
                                    onChange={(event) =>
                                        setLine(index, {
                                            supplier_id: event.target.value,
                                        })
                                    }
                                >
                                    <option value="">Seleccionar</option>
                                    {options.suppliers.map((supplier) => (
                                        <option
                                            key={supplier.id}
                                            value={supplier.id}
                                        >
                                            {supplier.legal_name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {!line.product && data.decision === 'purchase' && (
                            <label className="grid gap-1 sm:col-span-2">
                                Producto del catálogo
                                <select
                                    required
                                    className={control}
                                    value={data.product_id}
                                    onChange={(event) =>
                                        setLine(index, {
                                            product_id: event.target.value,
                                        })
                                    }
                                >
                                    <option value="">Seleccionar</option>
                                    {products.map((option) => (
                                        <option
                                            key={option.id}
                                            value={option.id}
                                        >
                                            {option.name} · {option.sku}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {data.decision === 'stock' &&
                            product?.track_serials &&
                            request.warehouse &&
                            data.warehouse_id !==
                                String(request.warehouse.id) && (
                                <label className="grid gap-1 sm:col-span-2 lg:col-span-4">
                                    Números de serie, uno por línea
                                    <textarea
                                        required
                                        rows={3}
                                        className="rounded-md border bg-transparent px-3 py-2"
                                        value={data.serials}
                                        onChange={(event) =>
                                            setLine(index, {
                                                serials: event.target.value,
                                            })
                                        }
                                    />
                                </label>
                            )}
                    </fieldset>
                );
            })}
            <label className="grid max-w-xl gap-1">
                {allRejected ? 'Motivo del rechazo' : 'Nota (opcional)'}
                <Input
                    required={allRejected}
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
            <div className="flex flex-wrap items-center gap-3">
                <Button disabled={form.processing}>
                    {allRejected ? 'Rechazar solicitud' : 'Aplicar decisión'}
                </Button>
                {!allRejected && (
                    <p className="text-muted-foreground">
                        Lo que se compra queda como borrador de petición al
                        proveedor; no se envía nada.
                    </p>
                )}
            </div>
        </form>
    );
}

function CreateRequest({ products, warehouses }: Options) {
    const [open, setOpen] = useState(false);
    const blankLine = { product_id: '', free_text: '', quantity: '1' };
    const form = useForm({
        warehouse_id: String(warehouses[0]?.id ?? ''),
        needed_by: '',
        urgency: 'normal',
        notes: '',
        lines: [blankLine],
    });
    const setLine = (index: number, values: Partial<typeof blankLine>) =>
        form.setData(
            'lines',
            form.data.lines.map((line, position) =>
                position === index ? { ...line, ...values } : line,
            ),
        );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Plus /> Nueva solicitud
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Nueva solicitud de material</DialogTitle>
                    <DialogDescription>
                        Elige el producto o descríbelo si no está en el
                        catálogo.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4 text-sm"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/inventory/requests', {
                            onSuccess: () => {
                                form.reset();
                                setOpen(false);
                            },
                        });
                    }}
                >
                    <div className="grid gap-3 sm:grid-cols-3">
                        <label className="grid gap-1">
                            Almacén de destino
                            <select
                                required
                                className={control}
                                value={form.data.warehouse_id}
                                onChange={(event) =>
                                    form.setData(
                                        'warehouse_id',
                                        event.target.value,
                                    )
                                }
                            >
                                {warehouses.map((warehouse) => (
                                    <option
                                        key={warehouse.id}
                                        value={warehouse.id}
                                    >
                                        {warehouse.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="grid gap-1">
                            Se necesita el
                            <Input
                                type="date"
                                value={form.data.needed_by}
                                onChange={(event) =>
                                    form.setData(
                                        'needed_by',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label className="grid gap-1">
                            Urgencia
                            <select
                                className={control}
                                value={form.data.urgency}
                                onChange={(event) =>
                                    form.setData('urgency', event.target.value)
                                }
                            >
                                <option value="normal">Normal</option>
                                <option value="urgent">Urgente</option>
                            </select>
                        </label>
                    </div>
                    {form.data.lines.map((line, index) => (
                        <div
                            key={index}
                            className="grid items-end gap-3 border-t pt-3 sm:grid-cols-[2fr_2fr_1fr_auto]"
                        >
                            <label className="grid gap-1">
                                Producto
                                <select
                                    className={control}
                                    value={line.product_id}
                                    onChange={(event) =>
                                        setLine(index, {
                                            product_id: event.target.value,
                                            free_text: '',
                                        })
                                    }
                                >
                                    <option value="">
                                        No está en el catálogo
                                    </option>
                                    {products.map((product) => (
                                        <option
                                            key={product.id}
                                            value={product.id}
                                        >
                                            {product.name} · {product.sku}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="grid gap-1">
                                Descripción
                                <Input
                                    required={!line.product_id}
                                    disabled={!!line.product_id}
                                    maxLength={255}
                                    value={line.free_text}
                                    onChange={(event) =>
                                        setLine(index, {
                                            free_text: event.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="grid gap-1">
                                Cantidad
                                <Input
                                    required
                                    type="number"
                                    min="0.001"
                                    step="0.001"
                                    value={line.quantity}
                                    onChange={(event) =>
                                        setLine(index, {
                                            quantity: event.target.value,
                                        })
                                    }
                                />
                            </label>
                            <Button
                                type="button"
                                variant="ghost"
                                disabled={form.data.lines.length === 1}
                                onClick={() =>
                                    form.setData(
                                        'lines',
                                        form.data.lines.filter(
                                            (_, position) => position !== index,
                                        ),
                                    )
                                }
                            >
                                Quitar
                            </Button>
                        </div>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        className="w-fit"
                        onClick={() =>
                            form.setData('lines', [
                                ...form.data.lines,
                                blankLine,
                            ])
                        }
                    >
                        <Plus /> Añadir material
                    </Button>
                    <label className="grid gap-1">
                        Notas
                        <Input
                            maxLength={2000}
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                    </label>
                    {Object.entries(form.errors).map(([key, message]) => (
                        <InputError key={key} message={message} />
                    ))}
                    <Button className="w-fit" disabled={form.processing}>
                        Crear solicitud
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
