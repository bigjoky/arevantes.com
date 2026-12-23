import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import { useSupplyConfirmation } from './confirm-operation';
import { qty } from './workspace';

export type MaterialOptions = {
    products: { id: number; name: string; unit?: { symbol: string } | null }[];
    warehouses: { id: number; name: string }[];
};
export type ReservedMaterial = {
    id: number;
    quantity: string;
    consumed_quantity?: string;
    status?: string;
    product?: {
        name: string;
        track_serials?: boolean;
        unit?: { symbol: string } | null;
    };
    warehouse?: { name: string };
};

export function ReserveOrderMaterial({
    orderId,
    options,
}: {
    orderId: number;
    options: MaterialOptions;
}) {
    const form = useForm({
        warehouse_id: '',
        product_id: '',
        quantity: '',
        reserved_until: '',
    });
    const protection = useOperationsFormProtection(() => form);
    const confirmation = useSupplyConfirmation();

    return (
        <>
            {protection.confirmation}
            {confirmation.dialog}
            <form
                className="supply-operation-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    confirmation.confirm(() => {
                        if (!protection.beginSubmit()) {
                            return;
                        }

                        form.post(`/work-orders/${orderId}/materials`, {
                            preserveScroll: true,
                            onSuccess: () => protection.saved(),
                            onFinish: protection.finishSubmit,
                        });
                    });
                }}
            >
                <h3>Reservar material para esta orden</h3>
                <label>
                    Producto
                    <select
                        required
                        value={form.data.product_id}
                        onChange={(e) =>
                            form.setData('product_id', e.target.value)
                        }
                    >
                        <option value="">Seleccionar</option>
                        {options.products.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name} {p.unit?.symbol}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Almacén de origen
                    <select
                        required
                        value={form.data.warehouse_id}
                        onChange={(e) =>
                            form.setData('warehouse_id', e.target.value)
                        }
                    >
                        <option value="">Seleccionar</option>
                        {options.warehouses.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Cantidad
                    <input
                        required
                        type="number"
                        step="0.001"
                        min="0.001"
                        value={form.data.quantity}
                        onChange={(e) =>
                            form.setData('quantity', e.target.value)
                        }
                    />
                </label>
                <label>
                    Reservado hasta
                    <input
                        type="datetime-local"
                        value={form.data.reserved_until}
                        onChange={(e) =>
                            form.setData('reserved_until', e.target.value)
                        }
                    />
                </label>
                {Object.entries(form.errors).map(([key, error]) => (
                    <InputError key={key} message={error} />
                ))}
                <p>
                    La reserva no entrega ni consume material. El servidor
                    comprobará la disponibilidad del almacén y las condiciones
                    de la instalación.
                </p>
                <Button disabled={form.processing}>Reservar material</Button>
            </form>
        </>
    );
}

export function ConsumeOrderMaterial({
    orderId,
    row,
}: {
    orderId: number;
    row: ReservedMaterial;
}) {
    const form = useForm({
        quantity: '',
        serials: '',
        operation_key: crypto.randomUUID(),
    });
    const protection = useOperationsFormProtection(() => form);
    const confirmation = useSupplyConfirmation();

    return (
        <>
            {protection.confirmation}
            {confirmation.dialog}
            <form
                className="supply-operation-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    confirmation.confirm(() => {
                        if (!protection.beginSubmit()) {
                            return;
                        }

                        form.post(
                            `/work-orders/${orderId}/materials/${row.id}/consume`,
                            {
                                preserveScroll: true,
                                onSuccess: () => {
                                    const clean = {
                                        quantity: '',
                                        serials: '',
                                        operation_key: crypto.randomUUID(),
                                    };
                                    form.setDefaults(clean);
                                    protection.saved();
                                    form.setData(clean);
                                },
                                onFinish: protection.finishSubmit,
                            },
                        );
                    });
                }}
            >
                <h3>{row.product?.name}</h3>
                <p>
                    {row.warehouse?.name} · Reservado: {qty(row.quantity)}{' '}
                    {row.product?.unit?.symbol} · Consumido:{' '}
                    {qty(row.consumed_quantity ?? '0')}{' '}
                    {row.product?.unit?.symbol}
                </p>
                <label>
                    Cantidad a consumir
                    <input
                        required
                        type="number"
                        min="0.001"
                        step="0.001"
                        value={form.data.quantity}
                        onChange={(e) =>
                            form.setData('quantity', e.target.value)
                        }
                    />
                </label>
                <label>
                    Números de serie
                    <input
                        value={form.data.serials}
                        onChange={(e) =>
                            form.setData('serials', e.target.value)
                        }
                    />
                </label>
                {Object.entries(form.errors).map(([key, error]) => (
                    <InputError key={key} message={error} />
                ))}
                <Button disabled={form.processing}>Registrar consumo</Button>
            </form>
        </>
    );
}

/** Quitar lo que no se ha usado y devolver al almacén lo que se apuntó como usado. */
export function RemoveOrderMaterial({
    orderId,
    row,
    canRelease,
    canReturn,
}: {
    orderId: number;
    row: ReservedMaterial;
    canRelease: boolean;
    canReturn: boolean;
}) {
    const used = Number(row.consumed_quantity ?? 0);
    const release = useForm({ reason: '' });
    const giveBack = useForm({
        quantity: '',
        serials: '',
        reason: '',
        operation_key: crypto.randomUUID(),
    });
    const unit = row.product?.unit?.symbol;

    return (
        <div className="grid w-full gap-3 text-sm">
            {canRelease && row.status === 'active' && (
                <details>
                    <summary className="cursor-pointer">
                        Quitar lo que no se ha usado
                    </summary>
                    <form
                        className="supply-operation-form"
                        onSubmit={(event) => {
                            event.preventDefault();
                            release.delete(
                                `/work-orders/${orderId}/materials/${row.id}`,
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <p>
                            Deja de estar reservado y vuelve a estar disponible
                            en {row.warehouse?.name}.
                            {used > 0 &&
                                ` Lo ya usado (${qty(used)} ${unit ?? ''}) sigue en la orden.`}
                        </p>
                        <label>
                            Motivo (opcional)
                            <input
                                maxLength={500}
                                value={release.data.reason}
                                onChange={(e) =>
                                    release.setData('reason', e.target.value)
                                }
                            />
                        </label>
                        {Object.entries(release.errors).map(([key, error]) => (
                            <InputError key={key} message={error} />
                        ))}
                        <Button variant="outline" disabled={release.processing}>
                            Quitar de la orden
                        </Button>
                    </form>
                </details>
            )}
            {canReturn && used > 0 && (
                <details>
                    <summary className="cursor-pointer">
                        Devolver al almacén
                    </summary>
                    <form
                        className="supply-operation-form"
                        onSubmit={(event) => {
                            event.preventDefault();
                            giveBack.post(
                                `/work-orders/${orderId}/materials/${row.id}/return`,
                                {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        giveBack.setData({
                                            quantity: '',
                                            serials: '',
                                            reason: '',
                                            operation_key: crypto.randomUUID(),
                                        }),
                                },
                            );
                        }}
                    >
                        <p>
                            Usado: {qty(used)} {unit}. Lo que devuelvas entra en{' '}
                            {row.warehouse?.name} y deja de contar como gasto de
                            la orden.
                        </p>
                        <label>
                            Cantidad a devolver
                            <input
                                required
                                type="number"
                                min="0.001"
                                max={used}
                                step="0.001"
                                value={giveBack.data.quantity}
                                onChange={(e) =>
                                    giveBack.setData('quantity', e.target.value)
                                }
                            />
                        </label>
                        {row.product?.track_serials && (
                            <label>
                                Números de serie, uno por línea
                                <textarea
                                    required
                                    value={giveBack.data.serials}
                                    onChange={(e) =>
                                        giveBack.setData(
                                            'serials',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        )}
                        <label>
                            Motivo (opcional)
                            <input
                                maxLength={500}
                                value={giveBack.data.reason}
                                onChange={(e) =>
                                    giveBack.setData('reason', e.target.value)
                                }
                            />
                        </label>
                        {Object.entries(giveBack.errors).map(([key, error]) => (
                            <InputError key={key} message={error} />
                        ))}
                        <Button
                            variant="outline"
                            disabled={giveBack.processing}
                        >
                            Devolver al almacén
                        </Button>
                    </form>
                </details>
            )}
        </div>
    );
}
