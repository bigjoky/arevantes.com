import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Card, Pagination } from '@/components/operations/workspace';
import {
    ConsumeOrderMaterial,
    ReserveOrderMaterial,
} from '@/components/supply/order-materials';
import type {
    MaterialOptions,
    ReservedMaterial,
} from '@/components/supply/order-materials';
import { Button } from '@/components/ui/button';

type PlanRow = {
    product_id: number | null;
    sku: string | null;
    description: string;
    planned_quantity: number;
    actual_quantity: number;
    available_quantity: number;
    reserved_quantity: number;
    inbound_quantity: number;
    shortage_quantity: number;
    planned_cost?: number;
    actual_cost?: number;
    is_unplanned: boolean;
};
export type MaterialsData = {
    content: {
        data: ReservedMaterial[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    materialPlan: {
        material_required: boolean;
        material_ready: boolean;
        material_ready_on: string | null;
        personnel_ready: boolean;
        vehicle_ready: boolean;
        vehicle_status: string;
        vehicle_issues: string[];
        qualified_count: number;
        rows: PlanRow[];
        totals: { planned_cost: number; actual_cost: number } | null;
    };
    purchases: { id: number; number: string; type: string; status: string }[];
    canConsume: boolean;
    canRelease: boolean;
    materialOptions: MaterialOptions | null;
    suppliers: {
        id: number;
        legal_name: string;
        trade_name: string | null;
    }[];
};

const reservations: Record<string, string> = {
    active: 'Reservado',
    consumed: 'Consumido',
    released: 'Liberado',
    cancelled: 'Cancelado',
    expired: 'Caducado',
};
const purchaseTypes: Record<string, string> = {
    purchase_rfq: 'Solicitud',
    purchase_order: 'Pedido',
};
const number = (value: number) =>
    value.toLocaleString('es-ES', { maximumFractionDigits: 3 });
const euros = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });

export function OrderMaterials({
    orderId,
    installationId,
    data,
    open,
}: {
    orderId: number;
    installationId: number;
    data: MaterialsData;
    open: boolean;
}) {
    const [reserving, setReserving] = useState(false);
    const [releasing, setReleasing] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const plan = data.materialPlan;
    const vehicle =
        plan.vehicle_status === 'not_required'
            ? 'No hace falta'
            : plan.vehicle_ready
              ? 'Disponible'
              : plan.vehicle_status === 'unknown'
                ? 'Sin datos para confirmarlo'
                : 'Pendiente o no disponible';

    return (
        <>
            {open && (
                <Card title="Preparación">
                    <dl className="ops-info">
                        <dt>Material</dt>
                        <dd>
                            {!plan.material_required
                                ? 'Sin material previsto'
                                : plan.material_ready
                                  ? 'Listo para la fecha prevista'
                                  : 'Falta material para la fecha prevista'}
                            {!plan.material_ready &&
                                plan.material_ready_on &&
                                ` · Completo el ${new Date(`${plan.material_ready_on}T12:00:00`).toLocaleDateString('es-ES')}`}
                        </dd>
                        <dt>Técnico</dt>
                        <dd>
                            {plan.personnel_ready
                                ? 'Asignado y cualificado'
                                : `Sin confirmar · Técnicos cualificados: ${plan.qualified_count}`}
                        </dd>
                        <dt>Vehículo</dt>
                        <dd>
                            {vehicle} {plan.vehicle_issues.join(' ')}
                        </dd>
                    </dl>
                </Card>
            )}
            <Card title="Material previsto">
                {plan.rows.length > 0 ? (
                    <div className="overflow-x-auto">
                        <table>
                            <thead>
                                <tr>
                                    <th>Material</th>
                                    <th>Previsto</th>
                                    <th>Usado</th>
                                    <th>Reservado</th>
                                    <th>Libre en almacén</th>
                                    <th>En camino</th>
                                    <th>Falta</th>
                                    {plan.totals && <th>Coste previsto</th>}
                                    {plan.totals && <th>Coste real</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {plan.rows.map((row, index) => (
                                    <tr key={row.product_id ?? `x${index}`}>
                                        <td>
                                            {row.description}
                                            <small>
                                                {row.is_unplanned
                                                    ? 'No previsto'
                                                    : row.sku}
                                            </small>
                                        </td>
                                        <td>{number(row.planned_quantity)}</td>
                                        <td>{number(row.actual_quantity)}</td>
                                        <td>{number(row.reserved_quantity)}</td>
                                        <td>
                                            {number(row.available_quantity)}
                                        </td>
                                        <td>{number(row.inbound_quantity)}</td>
                                        <td>
                                            {row.shortage_quantity > 0 ? (
                                                <strong className="ops-badge ops-blocked">
                                                    {number(
                                                        row.shortage_quantity,
                                                    )}
                                                </strong>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                        {plan.totals && (
                                            <td>
                                                {euros(row.planned_cost ?? 0)}
                                            </td>
                                        )}
                                        {plan.totals && (
                                            <td>
                                                {euros(row.actual_cost ?? 0)}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <p className="ops-empty">
                        El presupuesto aceptado no incluye material de almacén.
                    </p>
                )}
                {plan.totals && plan.rows.length > 0 && (
                    <p>
                        Previsto {euros(plan.totals.planned_cost)} · Real{' '}
                        {euros(plan.totals.actual_cost)} · Diferencia{' '}
                        {euros(
                            plan.totals.actual_cost - plan.totals.planned_cost,
                        )}
                    </p>
                )}
                {data.purchases.length > 0 && (
                    <p className="flex flex-wrap gap-3">
                        <span>Compras de esta orden:</span>
                        {data.purchases.map((purchase) => (
                            <Link
                                key={purchase.id}
                                href={`/purchases/${purchase.id}`}
                            >
                                {purchaseTypes[purchase.type] ?? 'Compra'}{' '}
                                {purchase.number}
                            </Link>
                        ))}
                    </p>
                )}
                {open && data.suppliers.length > 0 && (
                    <RequestShortage
                        orderId={orderId}
                        suppliers={data.suppliers}
                    />
                )}
            </Card>
            <Card title="Reservas de almacén">
                {data.content.data.map((row) => (
                    <div key={row.id} className="grid gap-2">
                        {row.status === 'active' && data.canConsume && open ? (
                            <ConsumeOrderMaterial orderId={orderId} row={row} />
                        ) : (
                            <div className="ops-backlog">
                                <span>
                                    {row.product?.name}
                                    <small>{row.warehouse?.name}</small>
                                </span>
                                <span>
                                    {number(Number(row.quantity))} ·{' '}
                                    {reservations[row.status ?? ''] ??
                                        row.status}
                                    {Number(row.consumed_quantity) > 0 &&
                                        ` · Consumido ${number(Number(row.consumed_quantity))}`}
                                </span>
                            </div>
                        )}
                        {row.status === 'active' && data.canRelease && (
                            <Button
                                size="sm"
                                className="justify-self-start"
                                variant={
                                    releasing === row.id
                                        ? 'destructive'
                                        : 'ghost'
                                }
                                disabled={busy}
                                onClick={() =>
                                    releasing === row.id
                                        ? router.delete(
                                              `/work-orders/${orderId}/materials/${row.id}`,
                                              {
                                                  preserveScroll: true,
                                                  onStart: () => setBusy(true),
                                                  onFinish: () => {
                                                      setBusy(false);
                                                      setReleasing(null);
                                                  },
                                              },
                                          )
                                        : setReleasing(row.id)
                                }
                            >
                                {releasing === row.id
                                    ? 'Confirmar: liberar reserva'
                                    : 'Liberar reserva'}
                            </Button>
                        )}
                    </div>
                ))}
                {!data.content.total && (
                    <p className="ops-empty">
                        No hay material reservado para esta orden.
                    </p>
                )}
                {data.content.last_page > 1 && (
                    <Pagination page={data.content} />
                )}
                {data.canRelease && open && !data.materialOptions && (
                    <p>
                        Solo el técnico asignado o un administrador puede
                        reservar material para esta orden.
                    </p>
                )}
                {data.canRelease && (
                    <Link
                        className="ops-back my-3 block"
                        href={`/inventory?view=needs&installation=${installationId}`}
                    >
                        Consultar necesidades de la instalación
                    </Link>
                )}
                {data.materialOptions && open && (
                    <div className="grid gap-3">
                        <div className="flex flex-wrap items-center gap-3">
                            {plan.material_required && (
                                <Button
                                    disabled={busy}
                                    onClick={() =>
                                        router.post(
                                            `/work-orders/${orderId}/materials/reserve-kit`,
                                            {},
                                            {
                                                preserveScroll: true,
                                                onStart: () => setBusy(true),
                                                onFinish: () => setBusy(false),
                                            },
                                        )
                                    }
                                >
                                    Reservar todo lo previsto
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                onClick={() => setReserving(!reserving)}
                            >
                                Reservar otro material
                            </Button>
                        </div>
                        {reserving && (
                            <ReserveOrderMaterial
                                orderId={orderId}
                                options={data.materialOptions}
                            />
                        )}
                    </div>
                )}
            </Card>
        </>
    );
}

function RequestShortage({
    orderId,
    suppliers,
}: {
    orderId: number;
    suppliers: MaterialsData['suppliers'];
}) {
    const form = useForm({ supplier_id: '' });

    return (
        <form
            className="ops-schedule-form"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/work-orders/${orderId}/materials/procure`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <label>
                Pedir lo que falta a
                <select
                    required
                    value={form.data.supplier_id}
                    onChange={(event) =>
                        form.setData('supplier_id', event.target.value)
                    }
                >
                    <option value="">Seleccionar proveedor</option>
                    {suppliers.map((supplier) => (
                        <option key={supplier.id} value={supplier.id}>
                            {supplier.trade_name || supplier.legal_name}
                        </option>
                    ))}
                </select>
            </label>
            <Button variant="outline" disabled={form.processing}>
                Crear solicitud de compra
            </Button>
            {Object.values(form.errors).map((error) => (
                <p role="alert" key={error}>
                    {error}
                </p>
            ))}
        </form>
    );
}
