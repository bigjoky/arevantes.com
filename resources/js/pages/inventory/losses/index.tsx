import { Head, Link, useForm } from '@inertiajs/react';
import { PackageX } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { writeOffPartyLabels } from '@/lib/supply/write-offs';

type Loss = {
    id: number;
    quantity: string;
    reason: string;
    notes: string | null;
    serials: string | null;
    status: string;
    has_photo: boolean;
    available_quantity: number | null;
    decision_notes: string | null;
    created_at: string;
    user: { name: string };
    reviewer: { name: string } | null;
    product: { sku: string; name: string };
    warehouse: { code: string; name: string };
    work_order: { number: string } | null;
    stock_write_off: { id: number; number: string } | null;
};
type Quarantine = { id: number; name: string };
type Props = {
    losses: {
        data: Loss[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    counts: Record<string, number>;
    activeStatus: string;
    quarantineWarehouses: Quarantine[];
};

const statuses: Record<string, string> = {
    pending: 'Pendientes',
    confirmed: 'Confirmadas',
    rejected: 'Rechazadas',
    cancelled: 'Canceladas',
};
const reasons: Record<string, string> = {
    broken: 'Rotura',
    lost: 'Pérdida',
    defective: 'Defectuoso',
    expired: 'Caducado',
    other: 'Otro motivo',
};
const units = (value: string | number) =>
    Number(value).toLocaleString('es-ES', { maximumFractionDigits: 3 });

export default function StockLossesIndex({
    losses,
    counts,
    activeStatus,
    quarantineWarehouses,
}: Props) {
    return (
        <>
            <Head title="Mermas comunicadas" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-xl font-semibold">
                        Mermas comunicadas
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Enviadas desde la app. Las existencias no cambian hasta
                        que confirmas la merma: entonces el material pasa a
                        cuarentena y sigue en Mermas para darlo de baja o
                        recuperarlo.
                    </p>
                </header>
                <nav className="grid grid-cols-2 border-y sm:grid-cols-4">
                    {Object.entries(statuses).map(([status, label]) => (
                        <Link
                            key={status}
                            href={`/inventory/losses?status=${status}`}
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
                    {losses.data.map((loss) => (
                        <LossRow
                            key={loss.id}
                            loss={loss}
                            quarantineWarehouses={quarantineWarehouses}
                        />
                    ))}
                    {losses.data.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <PackageX className="size-6" />
                            No hay mermas en este estado.
                        </div>
                    )}
                </section>
                {(losses.prev_page_url || losses.next_page_url) && (
                    <div className="flex gap-2">
                        {losses.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={losses.prev_page_url}>
                                    Anteriores
                                </Link>
                            </Button>
                        )}
                        {losses.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={losses.next_page_url}>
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

type RowProps = { loss: Loss; quarantineWarehouses: Quarantine[] };

function LossRow({ loss, quarantineWarehouses }: RowProps) {
    return (
        <article className="grid gap-4 py-4 lg:grid-cols-2">
            <div className="grid content-start gap-1 text-sm">
                <h2 className="font-medium">
                    {units(loss.quantity)} × {loss.product.name}{' '}
                    <span className="text-muted-foreground">
                        {loss.product.sku}
                    </span>
                </h2>
                <p>
                    {reasons[loss.reason] ?? loss.reason} ·{' '}
                    {loss.warehouse.name}
                    {loss.work_order && ` · ${loss.work_order.number}`}
                </p>
                <p className="text-muted-foreground">
                    {loss.user.name} ·{' '}
                    {new Date(loss.created_at).toLocaleString('es-ES', {
                        dateStyle: 'short',
                        timeStyle: 'short',
                    })}
                </p>
                {loss.notes && (
                    <p className="whitespace-pre-line">{loss.notes}</p>
                )}
                {loss.serials && (
                    <p>Series: {loss.serials.split('\n').join(', ')}</p>
                )}
                {loss.has_photo && (
                    <a
                        href={`/inventory/losses/${loss.id}/photo`}
                        target="_blank"
                        rel="noreferrer"
                        className="w-fit underline underline-offset-2"
                    >
                        Ver foto
                    </a>
                )}
            </div>
            {loss.status === 'pending' ? (
                <Review
                    loss={loss}
                    quarantineWarehouses={quarantineWarehouses}
                />
            ) : (
                <div className="text-sm text-muted-foreground">
                    {loss.reviewer && <p>Revisada por {loss.reviewer.name}</p>}
                    {loss.stock_write_off && (
                        <Link
                            href={`/inventory/write-offs/${loss.stock_write_off.id}`}
                            className="underline underline-offset-2"
                        >
                            {loss.stock_write_off.number}
                        </Link>
                    )}
                    {loss.decision_notes && <p>{loss.decision_notes}</p>}
                </div>
            )}
        </article>
    );
}

function Review({ loss, quarantineWarehouses }: RowProps) {
    const confirm = useForm({
        quarantine_warehouse_id: String(quarantineWarehouses[0]?.id ?? ''),
        responsible_party: 'unknown',
    });
    const reject = useForm({ decision_notes: '' });
    const confirmErrors = confirm.errors as Record<string, string | undefined>;
    const processing = confirm.processing || reject.processing;
    const insufficient =
        loss.available_quantity !== null &&
        loss.available_quantity < Number(loss.quantity);

    return (
        <div className="grid content-start gap-3">
            <p
                className={`text-sm ${insufficient ? 'text-amber-700' : 'text-muted-foreground'}`}
            >
                Disponible en el almacén: {units(loss.available_quantity ?? 0)}
                {insufficient &&
                    '. No alcanza para apartar la merma: revisa las reservas o las existencias.'}
            </p>
            <form
                className="grid gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    confirm.post(`/inventory/losses/${loss.id}/confirm`, {
                        preserveScroll: true,
                    });
                }}
            >
                {quarantineWarehouses.length === 0 ? (
                    <p className="text-sm text-amber-700">
                        Falta un almacén no utilizable donde apartar el
                        material.{' '}
                        <Link
                            href="/inventory/warehouses"
                            className="underline underline-offset-2"
                        >
                            Crear almacén
                        </Link>
                    </p>
                ) : (
                    <label className="grid gap-1 text-sm">
                        Apartar en
                        <select
                            required
                            className="h-9 rounded-md border bg-transparent px-3"
                            value={confirm.data.quarantine_warehouse_id}
                            onChange={(event) =>
                                confirm.setData(
                                    'quarantine_warehouse_id',
                                    event.target.value,
                                )
                            }
                        >
                            {quarantineWarehouses.map((warehouse) => (
                                <option key={warehouse.id} value={warehouse.id}>
                                    {warehouse.name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                <label className="grid gap-1 text-sm">
                    Responsable
                    <select
                        required
                        className="h-9 rounded-md border bg-transparent px-3"
                        value={confirm.data.responsible_party}
                        onChange={(event) =>
                            confirm.setData(
                                'responsible_party',
                                event.target.value,
                            )
                        }
                    >
                        {Object.entries(writeOffPartyLabels).map(
                            ([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ),
                        )}
                    </select>
                </label>
                <Button
                    className="w-fit"
                    disabled={
                        processing ||
                        insufficient ||
                        quarantineWarehouses.length === 0
                    }
                >
                    Confirmar y apartar
                </Button>
                <InputError
                    message={
                        confirmErrors.lines ??
                        confirmErrors.serials ??
                        confirmErrors.photo ??
                        confirmErrors.quarantine_warehouse_id ??
                        confirmErrors.responsible_party
                    }
                />
            </form>
            <form
                className="grid gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    reject.post(`/inventory/losses/${loss.id}/reject`, {
                        preserveScroll: true,
                    });
                }}
            >
                <label className="grid gap-1 text-sm">
                    Motivo del rechazo
                    <input
                        required
                        minLength={3}
                        maxLength={2000}
                        className="h-9 rounded-md border bg-transparent px-3"
                        value={reject.data.decision_notes}
                        onChange={(event) =>
                            reject.setData('decision_notes', event.target.value)
                        }
                    />
                </label>
                <InputError message={reject.errors.decision_notes} />
                <Button
                    variant="outline"
                    className="w-fit"
                    disabled={processing}
                >
                    Rechazar
                </Button>
            </form>
        </div>
    );
}
