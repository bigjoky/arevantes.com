import { Link, router, usePage } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    MapPin,
    Plus,
    TriangleAlert,
    Users,
} from 'lucide-react';
import { Fragment, useState } from 'react';
import type { DragEvent } from 'react';
import {
    ActivityDialog,
    activityEditable,
} from '@/components/operations/activity-dialog';
import type { Activity } from '@/components/operations/activity-dialog';
import {
    Card,
    Frame,
    NewOrder,
    Pagination,
    RescheduleOrder,
    date,
    kinds,
    statuses,
} from '@/components/operations/workspace';
import type { Order, Page, Workspace } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useLocale } from '@/hooks/use-locale';
import { useIsMobile } from '@/hooks/use-mobile';
import {
    activityStatuses,
    activityTypes,
    byFirstDay,
    onDay,
} from '@/lib/operations/calendar';
import type { Proposal } from '@/lib/operations/calendar';
import { teamIds, teamNames } from '@/lib/operations/crew';
import { operationsOrderUrl } from '@/lib/operations/navigation';

type Visit = Activity & {
    start_day: string;
    end_day: string;
    vehicle?: { registration: string } | null;
};
type PersonDay = {
    date: string;
    slots: { start: string; end: string }[] | null;
    holiday: string | null;
    absence: string | null;
    vacation: boolean | null;
    occupied_minutes: number | null;
    available_minutes: number | null;
    conflict: boolean;
};
type Forecast = {
    weeks: {
        week_start: string;
        planned_minutes: number;
        available_minutes: number;
        utilization_percent: number;
        overload_minutes: number;
        technicians: { name: string; overload_minutes: number }[];
    }[];
};
type Props = Omit<Workspace, 'orders'> & {
    orders: Order[];
    activities: Visit[];
    backlog: Page<Order>;
    days: string[];
    range: {
        start: string;
        end: string;
        anchor: string;
        previous: string;
        next: string;
    };
    people: { id: number; name: string }[];
    owners: { id: number; name: string; role: string }[];
    holidays: Record<string, string>;
    calendarUser: { id: number; name: string } | null;
    calendarDays: PersonDay[];
    capacityForecast?: Forecast;
    truncated: boolean;
};
type CalendarEvent = {
    key: string;
    startDay: string;
    endDay: string;
    at: string;
    /** Everyone it belongs to; null means that nobody is in charge. */
    userIds: (number | null)[];
    order?: Order;
    visit?: Visit;
};

const path = '/operations/calendar';
const views = [
    ['day', 'Día'],
    ['week', 'Semana'],
    ['month', 'Mes'],
    ['list', 'Lista'],
];
const movable = (order: Order) => ['planned', 'blocked'].includes(order.status);
const hours = (minutes: number) =>
    `${(minutes / 60).toLocaleString('es-ES', { maximumFractionDigits: 1 })} h`;

export default function CalendarPage(data: Props) {
    const { url, props } = usePage<{
        auth: { user: { id: number; role: string } };
    }>();
    const mobile = useIsMobile(1024);
    const { locale } = useLocale();
    const [moving, setMoving] = useState<{
        order: Order;
        proposal?: Proposal;
    } | null>(null);
    const [dragged, setDragged] = useState<Order | null>(null);
    const [visit, setVisit] = useState<Visit | 'new' | null>(null);
    const view = data.filters.view ?? 'week';
    const user = props.auth.user;
    const context = {
        installations: data.installations ?? [],
        vehicles: data.vehicles,
        owners: data.owners,
        canManage: data.canManage,
        currentUserId: user.id,
    };
    const events: CalendarEvent[] = [
        ...data.orders.map((order) => ({
            key: `order-${order.id}`,
            startDay: order.scheduled_start_day!,
            endDay: order.scheduled_end_day!,
            at: order.scheduled_start!,
            userIds: teamIds(order),
            order,
        })),
        ...data.activities.map((item) => ({
            key: `visit-${item.id}`,
            startDay: item.start_day,
            endDay: item.end_day,
            at: (item.starts_at ?? item.due_at)!,
            userIds: [item.assigned_user?.id ?? null],
            visit: item,
        })),
    ].sort((a, b) => Date.parse(a.at) - Date.parse(b.at));
    const today = new Intl.DateTimeFormat('en-CA', {
        timeZone: data.timezone,
    }).format(new Date());
    const format = (day: string, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(locale === 'es' ? 'es-ES' : 'en-GB', {
            timeZone: 'UTC',
            ...options,
        }).format(new Date(`${day}T12:00:00Z`));
    const time = (value: string) =>
        new Date(value).toLocaleTimeString('es-ES', {
            timeZone: data.timezone,
            hour: '2-digit',
            minute: '2-digit',
        });
    const link = (changes: Record<string, string>) => {
        const query = new URLSearchParams({
            ...data.filters,
            week: data.range.anchor,
            ...changes,
        });
        [...query].forEach(([key, value]) => !value && query.delete(key));

        return `${path}?${query}`;
    };
    const go = (changes: Record<string, string>) =>
        router.get(link(changes), {}, { preserveScroll: true });
    const dragProps = (order: Order) =>
        data.canManage && movable(order) && !mobile
            ? {
                  draggable: true,
                  onDragStart: (event: DragEvent) => {
                      event.dataTransfer.effectAllowed = 'move';
                      event.dataTransfer.setData('text/plain', order.number);
                      setDragged(order);
                  },
                  onDragEnd: () => setDragged(null),
              }
            : {};
    const dropProps = (proposal: Proposal) =>
        dragged
            ? {
                  onDragOver: (event: DragEvent) => event.preventDefault(),
                  onDrop: (event: DragEvent) => {
                      event.preventDefault();
                      setMoving({ order: dragged, proposal });
                      setDragged(null);
                  },
              }
            : {};
    const title =
        view === 'month'
            ? format(data.range.anchor, { month: 'long', year: 'numeric' })
            : view === 'day'
              ? format(data.range.start, {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                })
              : `${format(data.range.start, { day: 'numeric', month: 'short' })} – ${format(data.range.end, { day: 'numeric', month: 'short', year: 'numeric' })}`;
    const personDays = new Map(data.calendarDays.map((day) => [day.date, day]));
    const dayNotes = (day: string) => (
        <DayNotes holiday={data.holidays[day]} person={personDays.get(day)} />
    );

    const chip = (event: CalendarEvent, day: string, small = false) => {
        // On its later days, work of several days shows that it continues, not its starting time.
        const when = event.startDay < day ? '→' : time(event.at);
        const { order, visit: item } = event;

        if (item) {
            return (
                <button
                    type="button"
                    key={event.key}
                    className={`ops-event ops-event-visit ${item.status === 'completed' ? 'ops-event-done' : ''}`}
                    onClick={() => setVisit(item)}
                >
                    <b>
                        {when} {item.title}
                    </b>
                    {!small && (
                        <>
                            <small>
                                {activityTypes[item.type]} ·{' '}
                                {activityStatuses[item.status]}
                            </small>
                            {item.vehicle && (
                                <small>{item.vehicle.registration}</small>
                            )}
                        </>
                    )}
                </button>
            );
        }

        const issues = order!.planning_issues ?? [];

        return (
            <div
                key={event.key}
                className={`ops-event ops-${order!.status} ${order!.status === 'completed' ? 'ops-event-done' : ''}`}
                {...dragProps(order!)}
            >
                <Link
                    href={operationsOrderUrl(order!.id, url)}
                    draggable={false}
                >
                    <b>
                        {when} {order!.title}
                    </b>
                    {!small && (
                        <>
                            <small>
                                {order!.number} · {statuses[order!.status]}
                            </small>
                            {order!.installation.site_name && (
                                <small>
                                    <MapPin size={11} />{' '}
                                    {order!.installation.site_name}
                                </small>
                            )}
                            {teamNames(order!).length > 1 && (
                                <small translate="no">
                                    <Users size={11} />{' '}
                                    {teamNames(order!).join(', ')}
                                </small>
                            )}
                            {order!.vehicle && (
                                <small>{order!.vehicle.registration}</small>
                            )}
                        </>
                    )}
                </Link>
                {issues.length > 0 && (
                    <Issues issues={issues} compact={small} />
                )}
                {!small && data.canManage && movable(order!) && (
                    <button
                        type="button"
                        className="ops-event-move"
                        onClick={() => setMoving({ order: order! })}
                    >
                        {order!.assigned_user_id ? 'Reprogramar' : 'Asignar'}
                    </button>
                )}
            </div>
        );
    };

    const unassigned = events.some((event) => event.userIds.includes(null));
    const rows: { id: number | null; name: string }[] = [
        ...(unassigned ? [{ id: null, name: 'Sin asignar' }] : []),
        ...data.people,
    ];
    const persons = [
        ...data.owners,
        ...data.people.filter(
            (item) => !data.owners.some((owner) => owner.id === item.id),
        ),
    ];
    const groups = byFirstDay(events, data.days);

    return (
        <Frame
            title="Calendario"
            description="Órdenes, visitas y reuniones de todo el equipo, y lo que falta por planificar."
            actions={
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" onClick={() => setVisit('new')}>
                        <Plus size={16} /> Nueva visita
                    </Button>
                    <NewOrder canManage={data.canManage} />
                </div>
            }
        >
            <div className="ops-calendar-bar">
                <div className="ops-calendar-range">
                    <Button asChild variant="outline" size="icon">
                        <Link
                            href={link({ week: data.range.previous })}
                            aria-label="Periodo anterior"
                        >
                            <ChevronLeft />
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={link({ week: today })}>Hoy</Link>
                    </Button>
                    <Button asChild variant="outline" size="icon">
                        <Link
                            href={link({ week: data.range.next })}
                            aria-label="Periodo siguiente"
                        >
                            <ChevronRight />
                        </Link>
                    </Button>
                    <h2 aria-live="polite">{title}</h2>
                </div>
                <nav className="ops-segments" aria-label="Vista del calendario">
                    {views.map(([value, label]) => (
                        <Link
                            key={value}
                            href={link({ view: value })}
                            aria-current={view === value ? 'page' : undefined}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
            </div>
            <div className="ops-filters ops-calendar-filters">
                {persons.length > 1 && (
                    <Choice
                        label="Persona"
                        value={data.filters.owner}
                        empty="Todo el equipo"
                        options={persons.map((item) => [
                            String(item.id),
                            item.name,
                        ])}
                        onChange={(owner) => go({ owner })}
                    />
                )}
                <details
                    className="ops-filter-more"
                    open={['kind', 'status', 'vehicle', 'installation'].some(
                        (key) => data.filters[key],
                    )}
                >
                    <summary>Más filtros</summary>
                    <div className="ops-filter-options">
                        <Choice
                            label="Tipo"
                            value={data.filters.kind}
                            empty="Todos"
                            options={data.kinds.map((kind) => [
                                kind,
                                kinds[kind] ?? kind,
                            ])}
                            onChange={(kind) => go({ kind })}
                        />
                        <Choice
                            label="Estado"
                            value={data.filters.status}
                            empty="Todas menos canceladas"
                            options={data.statuses.map((status) => [
                                status,
                                statuses[status] ?? status,
                            ])}
                            onChange={(status) => go({ status })}
                        />
                        <Choice
                            label="Vehículo"
                            value={data.filters.vehicle}
                            empty="Todos"
                            options={data.vehicles.map((vehicle) => [
                                String(vehicle.id),
                                `${vehicle.registration} · ${vehicle.name}`,
                            ])}
                            onChange={(vehicle) => go({ vehicle })}
                        />
                        <Choice
                            label="Proyecto"
                            value={data.filters.installation}
                            empty="Todos"
                            options={(data.installations ?? []).map((item) => [
                                String(item.id),
                                item.project_reference ??
                                    item.site_name ??
                                    String(item.id),
                            ])}
                            onChange={(installation) => go({ installation })}
                        />
                    </div>
                </details>
            </div>
            {data.truncated && (
                <p role="status" className="ops-warning">
                    Hay más trabajo del que cabe en esta vista. Elige un periodo
                    más corto o una persona.
                </p>
            )}
            <div className="ops-planning-layout">
                <section className="ops-card" aria-label={title}>
                    {mobile || view === 'list' ? (
                        <>
                            {(data.calendarUser && data.days.length <= 7
                                ? data.days.map((day) => ({
                                      day,
                                      events:
                                          groups.find(
                                              (group) => group.day === day,
                                          )?.events ?? [],
                                  }))
                                : groups
                            ).map((group) => (
                                <div className="ops-day" key={group.day}>
                                    <h3
                                        className={
                                            group.day === today
                                                ? 'ops-today'
                                                : undefined
                                        }
                                    >
                                        {format(group.day, {
                                            weekday: 'long',
                                            day: 'numeric',
                                            month: 'long',
                                        })}
                                    </h3>
                                    {dayNotes(group.day)}
                                    {group.events.map((event) => (
                                        <div
                                            className="ops-day-event"
                                            key={event.key}
                                        >
                                            {chip(event, group.day)}
                                            <small>
                                                {(event.order
                                                    ? teamNames(
                                                          event.order,
                                                      ).join(', ')
                                                    : event.visit?.assigned_user
                                                          ?.name) ||
                                                    'Sin asignar'}
                                                {event.endDay !==
                                                    event.startDay &&
                                                    ` · hasta el ${format(event.endDay, { day: 'numeric', month: 'long' })}`}
                                            </small>
                                        </div>
                                    ))}
                                </div>
                            ))}
                            {!events.length && (
                                <p className="ops-empty">
                                    No hay nada programado en este periodo.
                                </p>
                            )}
                        </>
                    ) : view === 'month' ? (
                        <div className="ops-month">
                            {data.days.slice(0, 7).map((day) => (
                                <strong key={day}>
                                    {format(day, { weekday: 'short' })}
                                </strong>
                            ))}
                            {data.days.map((day) => {
                                const items = onDay(events, day);

                                return (
                                    <div
                                        key={day}
                                        className={
                                            day.slice(0, 7) !==
                                            data.range.anchor.slice(0, 7)
                                                ? 'ops-other-month'
                                                : undefined
                                        }
                                        {...dropProps({ day })}
                                    >
                                        <Link
                                            href={link({
                                                view: 'day',
                                                week: day,
                                            })}
                                            className={`ops-month-day ${day === today ? 'ops-today' : ''}`}
                                            aria-label={format(day, {
                                                weekday: 'long',
                                                day: 'numeric',
                                                month: 'long',
                                            })}
                                        >
                                            {Number(day.slice(8))}
                                        </Link>
                                        {dayNotes(day)}
                                        {items
                                            .slice(0, items.length > 4 ? 3 : 4)
                                            .map((event) =>
                                                chip(event, day, true),
                                            )}
                                        {items.length > 4 && (
                                            <Link
                                                className="ops-more"
                                                href={link({
                                                    view: 'day',
                                                    week: day,
                                                })}
                                            >
                                                +{items.length - 3} más
                                            </Link>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    ) : (
                        <div
                            className="ops-week"
                            style={{
                                gridTemplateColumns: `120px repeat(${data.days.length}, minmax(${data.days.length > 1 ? 104 : 0}px, 1fr))`,
                            }}
                        >
                            <strong>Persona</strong>
                            {data.days.map((day) => (
                                <strong
                                    key={day}
                                    className={
                                        day === today ? 'ops-today' : undefined
                                    }
                                >
                                    <Link
                                        href={link({ view: 'day', week: day })}
                                    >
                                        {format(day, {
                                            weekday: 'short',
                                            day: 'numeric',
                                        })}
                                    </Link>
                                    {dayNotes(day)}
                                </strong>
                            ))}
                            {rows.length === 0 && (
                                <p
                                    className="ops-empty"
                                    style={{ gridColumn: '1 / -1' }}
                                >
                                    No hay técnicos ni trabajo en este periodo.
                                </p>
                            )}
                            {rows.map((row) => (
                                <Fragment key={row.id ?? 'none'}>
                                    <strong>
                                        {row.id === null ? (
                                            <span className="ops-unassigned">
                                                {row.name}
                                            </span>
                                        ) : (
                                            <Link
                                                href={link({
                                                    owner: String(row.id),
                                                })}
                                                title="Ver solo su calendario"
                                            >
                                                {row.name}
                                            </Link>
                                        )}
                                    </strong>
                                    {data.days.map((day) => (
                                        <div
                                            key={day}
                                            className={
                                                dragged
                                                    ? 'ops-droppable'
                                                    : undefined
                                            }
                                            {...dropProps({
                                                day,
                                                userId: row.id,
                                            })}
                                        >
                                            {onDay(events, day)
                                                .filter((event) =>
                                                    event.userIds.includes(
                                                        row.id,
                                                    ),
                                                )
                                                .map((event) =>
                                                    chip(event, day),
                                                )}
                                        </div>
                                    ))}
                                </Fragment>
                            ))}
                        </div>
                    )}
                    {!mobile &&
                        data.canManage &&
                        view !== 'list' &&
                        data.orders.some(movable) && (
                            <p className="ops-calendar-hint">
                                Arrastra una orden a otro día
                                {data.canAssign ? ' o a otra persona' : ''}.
                                Antes de guardar podrás revisar la hora y la
                                disponibilidad.
                            </p>
                        )}
                </section>
                <Card title={`Por planificar (${data.backlog.total})`}>
                    {data.backlog.data.map((order) => (
                        <div
                            className="ops-backlog"
                            key={order.id}
                            {...dragProps(order)}
                        >
                            <Link
                                href={operationsOrderUrl(order.id, url)}
                                draggable={false}
                            >
                                <b>{order.title}</b>
                                <small>
                                    {order.number}
                                    {order.installation.site_name &&
                                        ` · ${order.installation.site_name}`}
                                </small>
                                <small>
                                    {order.scheduled_start &&
                                    order.scheduled_end
                                        ? `Sin técnico · ${date(order.scheduled_start)}`
                                        : 'Sin fecha'}
                                </small>
                            </Link>
                            {data.canManage && movable(order) && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setMoving({ order })}
                                >
                                    {data.canAssign ? 'Asignar' : 'Programar'}
                                </Button>
                            )}
                        </div>
                    ))}
                    {!data.backlog.total && (
                        <p className="ops-empty">Todo está planificado.</p>
                    )}
                    {data.backlog.last_page > 1 && (
                        <Pagination page={data.backlog} />
                    )}
                </Card>
            </div>
            {user.role !== 'commercial' && (
                <Capacity
                    forecast={data.capacityForecast}
                    format={format}
                    scenarios={data.canAssign}
                />
            )}
            {moving && (
                <Dialog open>
                    <DialogContent
                        className="ops-workspace ops-dialog max-h-[90vh] overflow-y-auto sm:max-w-2xl [&>button]:hidden"
                        onEscapeKeyDown={(event) => event.preventDefault()}
                        onInteractOutside={(event) => event.preventDefault()}
                    >
                        <DialogTitle>{moving.order.title}</DialogTitle>
                        <DialogDescription>
                            {moving.order.installation.site_name ??
                                moving.order.number}
                        </DialogDescription>
                        <RescheduleOrder
                            order={moving.order}
                            proposal={moving.proposal}
                            data={data}
                            onClose={() => setMoving(null)}
                        />
                    </DialogContent>
                </Dialog>
            )}
            {visit &&
                (visit === 'new' || activityEditable(visit, context) ? (
                    <ActivityDialog
                        {...context}
                        activity={visit === 'new' ? undefined : visit}
                        defaultType="visit"
                        onClose={() => setVisit(null)}
                    />
                ) : null)}
        </Frame>
    );
}

function Choice({
    label,
    value,
    empty,
    options,
    onChange,
}: {
    label: string;
    value?: string;
    empty: string;
    options: string[][];
    onChange: (value: string) => void;
}) {
    return (
        <label>
            {label}
            <select
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">{empty}</option>
                {options.map(([key, text]) => (
                    <option key={key} value={key}>
                        {text}
                    </option>
                ))}
            </select>
        </label>
    );
}

function Issues({
    issues,
    compact,
}: {
    issues: { message: string }[];
    compact: boolean;
}) {
    const text = issues.map((issue) => issue.message).join(' ');

    return compact ? (
        <span className="ops-event-issue" title={text}>
            <TriangleAlert size={11} aria-label={text} />
        </span>
    ) : (
        <details className="ops-event-issue">
            <summary>
                <TriangleAlert size={11} />{' '}
                {issues.length === 1 ? '1 aviso' : `${issues.length} avisos`}
            </summary>
            {issues.map((issue) => (
                <small key={issue.message}>{issue.message}</small>
            ))}
        </details>
    );
}

/** Holiday for everyone; shifts, absences and free time only with one person chosen. */
function DayNotes({
    holiday,
    person,
}: {
    holiday?: string;
    person?: PersonDay;
}) {
    return (
        <>
            {holiday && (
                <small className="ops-holiday">Festivo · {holiday}</small>
            )}
            {person && (
                <>
                    <small>
                        {person.slots === null
                            ? 'Horario no configurado'
                            : person.slots.length === 0
                              ? 'Sin turno'
                              : person.slots
                                    .map((slot) => `${slot.start}–${slot.end}`)
                                    .join(' · ')}
                    </small>
                    {person.absence && (
                        <small className="ops-holiday">
                            {person.vacation ? 'Vacaciones' : 'Ausencia'}
                            {person.absence === 'pending' && ' por aprobar'}
                        </small>
                    )}
                    {person.available_minutes !== null &&
                        !!person.slots?.length && (
                            <small>
                                Libre: {hours(person.available_minutes)}
                            </small>
                        )}
                    {person.conflict && (
                        <small className="text-destructive">
                            Trabajo fuera de turno
                        </small>
                    )}
                </>
            )}
        </>
    );
}

function Capacity({
    forecast,
    format,
    scenarios,
}: {
    scenarios: boolean;
    forecast?: Forecast;
    format: (day: string, options: Intl.DateTimeFormatOptions) => string;
}) {
    return (
        <details
            className="ops-card ops-capacity"
            onToggle={(event) =>
                event.currentTarget.open &&
                !forecast &&
                router.reload({ only: ['capacityForecast'] })
            }
        >
            <summary>Carga de trabajo de las próximas seis semanas</summary>
            {!forecast ? (
                <p role="status">Calculando…</p>
            ) : (
                <div className="ops-capacity-weeks">
                    {forecast.weeks.map((week) => {
                        const over = week.technicians.filter(
                            (person) => person.overload_minutes > 0,
                        );

                        return (
                            <div key={week.week_start}>
                                <strong>
                                    Semana del{' '}
                                    {format(week.week_start, {
                                        day: 'numeric',
                                        month: 'short',
                                    })}
                                </strong>
                                <progress
                                    max={100}
                                    value={Math.min(
                                        week.utilization_percent,
                                        100,
                                    )}
                                    aria-label="Ocupación"
                                />
                                <small>
                                    {week.utilization_percent} % ·{' '}
                                    {hours(week.planned_minutes)} de{' '}
                                    {hours(week.available_minutes)}
                                </small>
                                {over.length > 0 && (
                                    <small className="text-destructive">
                                        Con exceso:{' '}
                                        {over
                                            .map((person) => person.name)
                                            .join(', ')}
                                    </small>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}
            {scenarios && (
                <p className="ops-calendar-hint">
                    <Link href="/planning-scenarios" className="underline">
                        Simular escenarios
                    </Link>{' '}
                    ·{' '}
                    <Link href="/planning-requests" className="underline">
                        Solicitudes de planificación
                    </Link>
                </p>
            )}
        </details>
    );
}
