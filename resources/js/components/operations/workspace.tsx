import '../../../css/operations-mobile.css';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    CheckCircle2,
    ClipboardList,
    Clock3,
    Plus,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useCustomerNavigation } from '@/components/customers/use-customer-navigation';
import { OrderDatesForm } from '@/components/operations/order-dates';
import { PageShell, PageHeader } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import { scheduleInput } from '@/lib/business-time';
import { proposedDates } from '@/lib/operations/calendar';
import type { Proposal } from '@/lib/operations/calendar';
import { operationsOrderUrl } from '@/lib/operations/navigation';

export type Order = {
    id: number;
    number: string;
    title: string;
    kind: string;
    status: string;
    scheduled_start: string | null;
    scheduled_end: string | null;
    updated_at: string;
    scheduled_start_day?: string;
    scheduled_end_day?: string;
    estimated_duration_minutes: number | null;
    assigned_user_id: number | null;
    vehicle_id: number | null;
    vehicle_required: boolean;
    vehicle: {
        id: number;
        name: string;
        registration: string;
        status: string;
    } | null;
    assigned_user: { id: number; name: string } | null;
    installation: {
        id: number;
        project_reference: string | null;
        site_name: string | null;
        site_address_line_1: string | null;
        site_city: string | null;
        customer: {
            id: number;
            company_name: string | null;
            first_name: string;
            last_name: string | null;
        } | null;
    };
    checklist_items_count: number;
    completed_tasks_count: number;
    activities?: { priority: string; blocked_reason?: string | null }[];
    planning_issues?: { message: string }[];
    instructions: string | null;
    completion_notes: string | null;
    required_skills?: string[] | null;
    service_zone?: string | null;
    completed_at: string | null;
};
export type Page<T> = {
    data: T[];
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export type Workspace = {
    orders: Order[] | Page<Order>;
    users: { id: number; name: string }[];
    installations?: {
        service_type?: string;
        id: number;
        project_reference: string | null;
        site_name: string | null;
    }[];
    vehicles: {
        id: number;
        registration: string;
        name: string;
        status: string;
    }[];
    canManage: boolean;
    canAssign: boolean;
    filters: Record<string, string>;
    statuses: string[];
    kinds: string[];
    timezone: string;
};
export const statuses: Record<string, string> = {
    planned: 'Planificada',
    in_progress: 'En ejecución',
    blocked: 'Bloqueada',
    completed: 'Finalizada',
    cancelled: 'Cancelada',
};
export const kinds: Record<string, string> = {
    survey: 'Visita técnica',
    installation: 'Instalación',
    commissioning: 'Puesta en marcha',
    maintenance: 'Mantenimiento',
    repair: 'Reparación',
};
export function date(value: string | null) {
    return value
        ? new Date(value).toLocaleString('es-ES', {
              timeZone: 'Europe/Madrid',
              day: '2-digit',
              month: '2-digit',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';
}
export function Badge({ status }: { status: string }) {
    return (
        <span className={`ops-badge ops-${status}`}>
            {statuses[status] ?? status}
        </span>
    );
}
export function Card({
    title,
    href,
    children,
}: {
    title: string;
    href?: string;
    children: ReactNode;
}) {
    return (
        <section className="ops-card">
            <header>
                <h2>{title}</h2>
                {href && <Link href={href}>Ver todos ›</Link>}
            </header>
            {children}
        </section>
    );
}
export function Empty() {
    return <p className="ops-empty">No hay trabajos para esta selección.</p>;
}
export function Pagination({ page }: { page: Page<unknown> }) {
    return (
        <footer className="ops-pagination">
            <span>
                {page.total} resultados · Página {page.current_page} de{' '}
                {page.last_page}
            </span>
            <div>
                {page.prev_page_url && (
                    <Link href={page.prev_page_url}>← Anterior</Link>
                )}
                {page.next_page_url && (
                    <Link href={page.next_page_url}>Siguiente →</Link>
                )}
            </div>
        </footer>
    );
}
export function OrderCards({
    orders,
    select,
}: {
    orders: Order[];
    select?: (order: Order) => ReactNode;
}) {
    const { url } = usePage();

    return orders.length ? (
        <div className="ops-order-cards">
            {orders.map((o) => (
                <div
                    key={o.id}
                    className={select ? 'ops-selectable' : undefined}
                >
                    {select?.(o)}
                    <Link
                        className="ops-order-card"
                        href={operationsOrderUrl(o.id, url)}
                    >
                        <ClipboardList size={18} />
                        <div>
                            <strong>{o.number}</strong>
                            <p>{o.title}</p>
                            <small>
                                {o.installation.site_name} ·{' '}
                                {o.assigned_user?.name ?? 'Sin asignar'}{' '}
                                {o.vehicle
                                    ? `· ${o.vehicle.registration} · ${o.vehicle.name}`
                                    : ''}
                            </small>
                        </div>
                        <div>
                            <Badge status={o.status} />
                            <small>{date(o.scheduled_start)}</small>
                        </div>
                    </Link>
                </div>
            ))}
        </div>
    ) : (
        <Empty />
    );
}
export function Frame({
    title,
    description,
    actions,
    children,
}: {
    title: string;
    description: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    const loading = useCustomerNavigation();

    return (
        <PageShell className="ops-workspace" aria-busy={loading}>
            {loading && <p role="status">Cargando operaciones…</p>}
            <Head title={title} />
            <PageHeader
                title={title}
                description={description}
                breadcrumbs={[
                    { title: 'Operaciones', href: '/operations' },
                    { title, href: '/operations' },
                ]}
                primaryAction={actions}
            />
            {children}
        </PageShell>
    );
}
export function availabilityLabel(status: string) {
    return (
        {
            available: 'Disponible',
            warning: 'Disponible con avisos',
            unknown: 'Faltan datos para confirmarlo',
        }[status] ?? 'No disponible'
    );
}
/** Administrators plan technician, vehicle and dates; everyone else only moves the dates. */
export function RescheduleOrder({
    order,
    data,
    onClose,
    proposal,
}: {
    order: Order;
    data: Pick<Workspace, 'users' | 'vehicles' | 'canAssign'>;
    onClose: () => void;
    proposal?: Proposal;
}) {
    return data.canAssign ? (
        <ScheduleForm
            order={order}
            users={data.users}
            vehicles={data.vehicles}
            onClose={onClose}
            proposal={proposal}
        />
    ) : (
        <OrderDatesForm order={order} onClose={onClose} proposal={proposal} />
    );
}
function ScheduleForm({
    order,
    users,
    vehicles,
    onClose,
    proposal: suggested,
}: {
    order: Order;
    users: Workspace['users'];
    vehicles: Workspace['vehicles'];
    onClose: () => void;
    proposal?: Proposal;
}) {
    const dates = proposedDates(order, suggested?.day);
    const form = useForm({
        assigned_user_id: String(
            suggested?.userId ?? order.assigned_user_id ?? '',
        ),
        vehicle_id: String(order.vehicle_id ?? ''),
        vehicle_required: order.vehicle_required ?? false,
        scheduled_start: dates.start,
        scheduled_end: dates.end,
        reschedule_reason: '',
        expected_updated_at: order.updated_at,
    });

    const [availability, setAvailability] = useState<{
        signature: string;
        vehicles: {
            id: number;
            name: string;
            registration: string;
            status: string;
            issues: string[];
        }[];
        technicians: {
            id: number;
            name: string;
            status: string;
            issues: string[];
            required_skills: string[];
            daily_load: {
                date: string;
                occupied_minutes: number;
                proposed_minutes: number;
                capacity_minutes: number;
            }[];
            daily_capacity_minutes: number | null;
        }[];
    } | null>(null);
    const [checking, setChecking] = useState(false);
    const [checkError, setCheckError] = useState('');
    const [confirmedProposal, setConfirmedProposal] = useState('');
    const signature = JSON.stringify([
        form.data.scheduled_start,
        form.data.scheduled_end,
        form.data.vehicle_id,
        form.data.vehicle_required,
    ]);
    const checked = availability?.signature === signature;
    const candidate = checked
        ? availability.technicians.find(
              (tech) => String(tech.id) === form.data.assigned_user_id,
          )
        : undefined;
    // Confirming a warning only counts for the exact proposal that was checked.
    const proposal = `${signature}·${form.data.assigned_user_id}`;
    const needsConfirmation =
        candidate?.status === 'warning' || candidate?.status === 'unknown';
    const technicianReady =
        candidate?.status === 'available' ||
        (needsConfirmation && confirmedProposal === proposal);
    const vehicleDecision = checked
        ? availability.vehicles.find(
              (item) => String(item.id) === form.data.vehicle_id,
          )
        : undefined;
    const vehicleReady = !form.data.vehicle_id
        ? !form.data.vehicle_required
        : vehicleDecision?.status === 'available';
    const protection = useOperationsFormProtection(() => form);

    return (
        <>
            {protection.confirmation}
            <form
                className="ops-schedule-form"
                onSubmit={(e) => {
                    e.preventDefault();

                    if (
                        !technicianReady ||
                        !vehicleReady ||
                        !protection.beginSubmit()
                    ) {
                        return;
                    }

                    form.transform((d) => ({
                        ...d,
                        confirm_warnings: needsConfirmation,
                        scheduled_start: scheduleInput(
                            d.scheduled_start,
                            order.scheduled_start,
                        ),
                        scheduled_end: scheduleInput(
                            d.scheduled_end,
                            order.scheduled_end,
                        ),
                    }));
                    form.patch(`/work-orders/${order.id}/schedule`, {
                        preserveScroll: true,
                        onSuccess: () => protection.saved(onClose),
                        onFinish: protection.finishSubmit,
                    });
                }}
            >
                <h3>{order.number} · Asignar / reprogramar</h3>
                <label>
                    Técnico
                    <select
                        required
                        value={form.data.assigned_user_id}
                        onChange={(e) =>
                            form.setData('assigned_user_id', e.target.value)
                        }
                    >
                        <option value="">Seleccionar</option>
                        {users.map((u) => (
                            <option key={u.id} value={u.id}>
                                {u.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Inicio
                    <input
                        required
                        type="datetime-local"
                        value={form.data.scheduled_start}
                        onChange={(e) =>
                            form.setData('scheduled_start', e.target.value)
                        }
                    />
                </label>
                <label>
                    Fin previsto
                    <input
                        required
                        type="datetime-local"
                        value={form.data.scheduled_end}
                        onChange={(e) =>
                            form.setData('scheduled_end', e.target.value)
                        }
                    />
                </label>
                <label>
                    Vehículo
                    <select
                        value={form.data.vehicle_id}
                        onChange={(e) =>
                            form.setData('vehicle_id', e.target.value)
                        }
                    >
                        <option value="">Sin vehículo</option>
                        {vehicles.map((vehicle) => (
                            <option key={vehicle.id} value={vehicle.id}>
                                {vehicle.registration} · {vehicle.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    <input
                        type="checkbox"
                        checked={form.data.vehicle_required}
                        onChange={(e) =>
                            form.setData('vehicle_required', e.target.checked)
                        }
                    />{' '}
                    Vehículo necesario para esta intervención
                </label>
                <label>
                    Motivo
                    <input
                        required
                        value={form.data.reschedule_reason}
                        onChange={(e) =>
                            form.setData('reschedule_reason', e.target.value)
                        }
                    />
                </label>
                {Object.values(form.errors).map((error) => (
                    <p role="alert" key={error}>
                        {error}
                    </p>
                ))}
                <Button
                    type="button"
                    disabled={
                        checking ||
                        !form.data.scheduled_start ||
                        !form.data.scheduled_end
                    }
                    onClick={async () => {
                        setChecking(true);
                        setCheckError('');

                        try {
                            const query = new URLSearchParams({
                                scheduled_start: scheduleInput(
                                    form.data.scheduled_start,
                                    order.scheduled_start,
                                ),
                                scheduled_end: scheduleInput(
                                    form.data.scheduled_end,
                                    order.scheduled_end,
                                ),
                                vehicle_id: form.data.vehicle_id,
                                vehicle_required: form.data.vehicle_required
                                    ? '1'
                                    : '0',
                            });
                            const response = await fetch(
                                `/operations/planning/${order.id}/availability?${query}`,
                                { headers: { Accept: 'application/json' } },
                            );

                            if (!response.ok) {
                                throw new Error(
                                    'No se pudo comprobar la disponibilidad. Revisa la franja horaria.',
                                );
                            }

                            const result = await response.json();
                            setAvailability({
                                signature,
                                technicians: result.technicians,
                                vehicles: result.vehicles,
                            });
                        } catch (error) {
                            setCheckError(
                                error instanceof Error
                                    ? error.message
                                    : 'Error de disponibilidad',
                            );
                        } finally {
                            setChecking(false);
                        }
                    }}
                >
                    Consultar disponibilidad
                </Button>
                {checkError && <p role="alert">{checkError}</p>}
                {checked && (
                    <div aria-live="polite">
                        {availability.vehicles.map((vehicle) => (
                            <p key={vehicle.id}>
                                <strong>
                                    {vehicle.registration} · {vehicle.name}
                                </strong>{' '}
                                · {availabilityLabel(vehicle.status)}{' '}
                                {vehicle.issues.join(' ')}
                            </p>
                        ))}
                        {availability.technicians.map((tech) => (
                            <div key={tech.id} className="mb-2 text-foreground">
                                <strong>{tech.name}</strong> ·{' '}
                                {availabilityLabel(tech.status)}
                                {tech.required_skills.length > 0 &&
                                    ` · ${tech.required_skills.join(', ')}`}
                                {tech.daily_capacity_minutes != null &&
                                    ` · Capacidad: ${tech.daily_capacity_minutes} min/día`}
                                {tech.daily_load.map((load) => (
                                    <span className="block" key={load.date}>
                                        {load.date} · Carga:{' '}
                                        {load.occupied_minutes} min · Propuesta:{' '}
                                        {load.proposed_minutes} min
                                    </span>
                                ))}
                                {tech.issues.map((issue) => (
                                    <span className="block" key={issue}>
                                        {issue}
                                    </span>
                                ))}
                            </div>
                        ))}
                    </div>
                )}
                {needsConfirmation && candidate && (
                    <div className="ops-warning">
                        <strong>{candidate.name}</strong>
                        {candidate.issues.map((issue) => (
                            <span key={issue}>{issue}</span>
                        ))}
                        <label>
                            <input
                                type="checkbox"
                                checked={confirmedProposal === proposal}
                                onChange={(e) =>
                                    setConfirmedProposal(
                                        e.target.checked ? proposal : '',
                                    )
                                }
                            />{' '}
                            Planificar igualmente. Quedará registrado con el
                            motivo indicado.
                        </label>
                    </div>
                )}
                <Button
                    disabled={
                        form.processing || !technicianReady || !vehicleReady
                    }
                >
                    Confirmar planificación
                </Button>
                <Button
                    variant="outline"
                    type="button"
                    onClick={() => protection.requestClose(onClose)}
                >
                    Cancelar
                </Button>
            </form>
        </>
    );
}
export function Filters({ data }: { data: Workspace }) {
    return (
        <form className="ops-filters" method="get" action="/work-orders">
            <label>
                Buscar
                <input
                    name="q"
                    placeholder="Buscar órdenes de trabajo…"
                    defaultValue={data.filters.q}
                />
            </label>
            <details className="ops-filter-more">
                <summary>Más filtros</summary>
                <div className="ops-filter-options">
                    <label>
                        Estado
                        <select
                            name="status"
                            defaultValue={data.filters.status ?? ''}
                        >
                            <option value="">Todos</option>
                            {data.statuses.map((s) => (
                                <option key={s} value={s}>
                                    {statuses[s]}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Tipo
                        <select
                            name="kind"
                            defaultValue={data.filters.kind ?? ''}
                        >
                            <option value="">Todos</option>
                            {data.kinds.map((k) => (
                                <option key={k} value={k}>
                                    {kinds[k]}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Técnico
                        <select
                            name="owner"
                            defaultValue={data.filters.owner ?? ''}
                        >
                            <option value="">Todos</option>
                            {data.users.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="ops-mine-filter">
                        <input
                            type="checkbox"
                            name="mine"
                            value="1"
                            defaultChecked={!!data.filters.mine}
                        />{' '}
                        Mis trabajos
                    </label>
                    <label>
                        Inicio desde
                        <input
                            type="date"
                            name="date_from"
                            defaultValue={data.filters.date_from ?? ''}
                        />
                    </label>
                    <label>
                        Inicio hasta
                        <input
                            type="date"
                            name="date_to"
                            defaultValue={data.filters.date_to ?? ''}
                        />
                    </label>
                    <label>
                        Por página
                        <select
                            name="per_page"
                            defaultValue={data.filters.per_page ?? '15'}
                        >
                            {[10, 15, 30, 50].map((size) => (
                                <option value={size} key={size}>
                                    {size}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
            </details>
            <Button variant="outline">Filtrar</Button>
            <Link href="/work-orders">Limpiar</Link>
        </form>
    );
}
export function NewOrder({ canManage }: { canManage: boolean }) {
    return canManage ? (
        <Button asChild>
            <Link href="/work-orders/create">
                <Plus size={16} /> Nueva orden de trabajo
            </Link>
        </Button>
    ) : null;
}
export function Progress({ done, total }: { done: number; total: number }) {
    return (
        <div className="ops-progress">
            <progress
                aria-label="Progreso de tareas"
                max={total || 1}
                value={done}
            />
            <span>
                {done} de {total} completadas
            </span>
        </div>
    );
}
export const metricIcons = [
    CalendarDays,
    Clock3,
    Wrench,
    ClipboardList,
    CheckCircle2,
];
export function completeTask(orderId: number, id: number, completed: boolean) {
    router.patch(
        `/work-orders/${orderId}/checklist/${id}`,
        { completed },
        { preserveScroll: true },
    );
}
