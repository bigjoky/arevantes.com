import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { BulkReschedule } from '@/components/operations/bulk-reschedule';
import {
    Frame,
    Filters,
    NewOrder,
    Badge,
    OrderCards,
    Pagination,
    kinds,
    statuses,
    date,
} from '@/components/operations/workspace';
import type { Order, Workspace } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import {
    operationsOrderUrl,
    operationsFilterUrl,
} from '@/lib/operations/navigation';
export default function List(
    data: Workspace & { counts: Record<string, number> },
) {
    const { url } = usePage();
    const page = data.orders as Exclude<Workspace['orders'], Array<unknown>>;
    const [selected, setSelected] = useState<number[]>([]);
    const [bulk, setBulk] = useState(false);
    const movable = (order: Order) =>
        ['planned', 'blocked'].includes(order.status);
    // Only what is on screen can be moved, even if the page or filters change.
    const chosen = page.data.filter(
        (order) => movable(order) && selected.includes(order.id),
    );
    const candidates = page.data.filter(movable);
    const selector = (order: Order) =>
        data.canManage &&
        movable(order) && (
            <input
                type="checkbox"
                aria-label={`Seleccionar ${order.number}`}
                checked={selected.includes(order.id)}
                onChange={(event) =>
                    setSelected(
                        event.target.checked
                            ? [...selected, order.id]
                            : selected.filter((id) => id !== order.id),
                    )
                }
            />
        );

    return (
        <Frame
            title="Órdenes de trabajo"
            description="Gestiona y realiza el seguimiento de todos los trabajos de instalación y mantenimiento."
            actions={<NewOrder canManage={data.canManage} />}
        >
            <Filters data={data} />
            <nav className="ops-tabs">
                <Link
                    className={!data.filters.status ? 'active' : ''}
                    href={operationsFilterUrl(url)}
                >
                    Todas
                </Link>
                {data.statuses.map((s) => (
                    <Link
                        className={data.filters.status === s ? 'active' : ''}
                        key={s}
                        href={operationsFilterUrl(url, s)}
                    >
                        {statuses[s]} <b>{data.counts[s] ?? 0}</b>
                    </Link>
                ))}
            </nav>
            {data.canManage && chosen.length > 0 && !bulk && (
                <div className="flex flex-wrap items-center gap-3">
                    <span>Órdenes seleccionadas: {chosen.length}</span>
                    <Button onClick={() => setBulk(true)}>
                        Reprogramar seleccionadas
                    </Button>
                    <Button variant="outline" onClick={() => setSelected([])}>
                        Quitar selección
                    </Button>
                </div>
            )}
            {bulk && (
                <BulkReschedule
                    orders={chosen}
                    onClose={() => {
                        setBulk(false);
                        setSelected([]);
                    }}
                />
            )}
            <section className="ops-card">
                <div className="ops-table-desktop">
                    <table>
                        <thead>
                            <tr>
                                {data.canManage && (
                                    <th>
                                        <input
                                            type="checkbox"
                                            aria-label="Seleccionar todas las órdenes de esta página"
                                            disabled={!candidates.length}
                                            checked={
                                                candidates.length > 0 &&
                                                chosen.length ===
                                                    candidates.length
                                            }
                                            onChange={(event) =>
                                                setSelected(
                                                    event.target.checked
                                                        ? candidates.map(
                                                              (order) =>
                                                                  order.id,
                                                          )
                                                        : [],
                                                )
                                            }
                                        />
                                    </th>
                                )}
                                {[
                                    'Referencia',
                                    'Tipo',
                                    'Instalación / Proyecto',
                                    'Cliente',
                                    'Técnico',
                                    'Estado',
                                    'Inicio',
                                    'Fin previsto',
                                ].map((c) => (
                                    <th key={c}>{c}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {page.data.map((o) => (
                                <tr key={o.id}>
                                    {data.canManage && <td>{selector(o)}</td>}
                                    <td>
                                        <Link
                                            href={operationsOrderUrl(o.id, url)}
                                        >
                                            {o.number}
                                        </Link>
                                        <small>{o.title}</small>
                                    </td>
                                    <td>{kinds[o.kind] ?? o.kind}</td>
                                    <td>
                                        {o.installation.site_name}
                                        <small>
                                            {o.installation.project_reference}
                                        </small>
                                    </td>
                                    <td>
                                        {o.installation.customer
                                            ?.company_name ??
                                            o.installation.customer
                                                ?.first_name ??
                                            '—'}
                                    </td>
                                    <td>
                                        {o.assigned_user?.name ?? 'Sin asignar'}
                                    </td>
                                    <td>
                                        <Badge status={o.status} />
                                    </td>
                                    <td>{date(o.scheduled_start)}</td>
                                    <td>{date(o.scheduled_end)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="ops-list-mobile">
                    {page.data.length > 0 && (
                        <OrderCards orders={page.data} select={selector} />
                    )}
                </div>
                {!page.total && (
                    <p className="ops-empty">
                        No hay órdenes de trabajo para estos filtros.
                    </p>
                )}
                <Pagination page={page} />
            </section>
        </Frame>
    );
}
