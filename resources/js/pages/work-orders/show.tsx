import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    OrderActions,
    OrderDetailsForm,
} from '@/components/operations/order-actions';
import {
    CustomerSignature,
    MissingToClose,
} from '@/components/operations/order-closing';
import type { Completion } from '@/components/operations/order-closing';
import { OrderCrew } from '@/components/operations/order-crew';
import { OrderFiles } from '@/components/operations/order-files';
import type { OrderFile } from '@/components/operations/order-files';
import { OrderHours } from '@/components/operations/order-hours';
import type { HoursData } from '@/components/operations/order-hours';
import { OrderMaterials } from '@/components/operations/order-material-plan';
import type { MaterialsData } from '@/components/operations/order-material-plan';
import {
    Badge,
    Card,
    completeTask,
    date,
    Frame,
    kinds,
    Pagination,
    Progress,
    RescheduleOrder,
} from '@/components/operations/workspace';
import type { Order, Workspace } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import type { CrewPerson, CrewRole } from '@/lib/operations/crew';
import {
    operationsOrderUrl,
    operationsReturnUrl,
} from '@/lib/operations/navigation';

type WorkData = {
    tab: 'work';
    planningIssues: string[];
    canPublish: boolean;
    canSign: boolean;
    tasks: {
        id: number;
        label: string;
        is_required: boolean;
        completed_at: string | null;
        notes: string | null;
    }[];
    files: OrderFile[];
};
type HistoryData = {
    tab: 'history';
    content: {
        data: {
            id: number;
            event: string;
            created_at: string;
            user: { name: string } | null;
            crew: { name: string; roles: string[] }[] | null;
            confirmation: { reason: string; warnings: string[] } | null;
        }[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    vehicleHistory: {
        id: number;
        reason: string;
        created_at: string;
        actor: { name: string } | null;
        previous_vehicle: { registration: string; name: string } | null;
        next_vehicle: { registration: string; name: string } | null;
    }[];
    scheduleHistory: {
        id: number;
        reason: string;
        created_at: string;
        old_scheduled_start: string | null;
        old_scheduled_end: string | null;
        new_scheduled_start: string | null;
        new_scheduled_end: string | null;
        actor: { name: string } | null;
        previous_technician: { name: string } | null;
        next_technician: { name: string } | null;
    }[];
};
type Props = Workspace & {
    order: Order;
    completion: Completion;
    runningTimer: { id: number; started_at: string } | null;
    transitions: string[];
    crewRoles: CrewRole[];
    crewPeople: CrewPerson[];
    canLead: boolean;
    canStart: boolean;
} & (
        | WorkData
        | (MaterialsData & { tab: 'materials' })
        | (HoursData & { tab: 'hours' })
        | HistoryData
    );

const tabs = [
    ['work', 'Trabajo'],
    ['materials', 'Materiales'],
    ['hours', 'Horas'],
    ['history', 'Historial'],
] as const;
const events: Record<string, string> = {
    created: 'Orden creada',
    updated: 'Orden modificada',
    deleted: 'Orden eliminada',
    crew_changed: 'Equipo cambiado',
    schedule_warning_confirmed: 'Planificada con avisos confirmados',
};

export default function Detail(data: Props) {
    const o = data.order;
    const { url } = usePage();
    const returnTo = operationsReturnUrl(
        new URL(url, 'https://operations.invalid').searchParams.get(
            'return_to',
        ),
    );
    const orderLink = (tab?: string) => operationsOrderUrl(o.id, returnTo, tab);
    const [panel, setPanel] = useState<'schedule' | 'details' | null>(null);
    const open = !['completed', 'cancelled'].includes(o.status);
    const blockedReason =
        o.status === 'blocked'
            ? o.activities?.find((item) => item.blocked_reason)?.blocked_reason
            : null;

    return (
        <Frame
            title={o.number}
            description={`${o.title} · ${kinds[o.kind] ?? o.kind}`}
            actions={
                open && (
                    <div className="flex flex-wrap gap-2">
                        {data.canManage &&
                            ['planned', 'blocked'].includes(o.status) && (
                                <Button
                                    variant="outline"
                                    disabled={panel !== null}
                                    onClick={() => setPanel('schedule')}
                                >
                                    Reprogramar
                                </Button>
                            )}
                        {data.canLead && (
                            <Button
                                variant="outline"
                                disabled={panel !== null}
                                onClick={() => setPanel('details')}
                            >
                                Editar datos
                            </Button>
                        )}
                    </div>
                )
            }
        >
            <div className="flex flex-wrap items-center gap-3">
                <Link className="ops-back" href={returnTo}>
                    ← Volver
                </Link>
                <Badge status={o.status} />
            </div>
            {blockedReason && (
                <p className="ops-warning">
                    Motivo del bloqueo: {blockedReason}
                </p>
            )}
            {panel === 'schedule' && (
                <RescheduleOrder
                    order={o}
                    data={data}
                    onClose={() => setPanel(null)}
                />
            )}
            {panel === 'details' && (
                <OrderDetailsForm order={o} onClose={() => setPanel(null)} />
            )}
            {open ? (
                <MissingToClose
                    completion={data.completion}
                    tab={data.tab}
                    tabLink={orderLink}
                >
                    {panel === null && (
                        <OrderActions
                            order={o}
                            transitions={data.transitions}
                        />
                    )}
                </MissingToClose>
            ) : (
                data.transitions.length > 0 && (
                    <OrderActions order={o} transitions={data.transitions} />
                )
            )}
            <nav className="ops-tabs" aria-label="Secciones de la orden">
                {tabs.map(([key, label]) => (
                    <Link
                        className={data.tab === key ? 'active' : ''}
                        aria-current={data.tab === key ? 'page' : undefined}
                        key={key}
                        href={orderLink(key)}
                        preserveScroll
                    >
                        {label}
                    </Link>
                ))}
            </nav>
            {data.tab === 'work' && (
                <Work
                    order={o}
                    data={data}
                    completion={data.completion}
                    open={open}
                    crewPeople={data.crewPeople}
                    crewRoles={data.crewRoles}
                    canEditCrew={open && data.canAssign}
                />
            )}
            {data.tab === 'materials' && (
                <div id="materiales" className="grid gap-3">
                    <OrderMaterials
                        orderId={o.id}
                        installationId={o.installation.id}
                        data={data}
                        open={open}
                    />
                </div>
            )}
            {data.tab === 'hours' && (
                <div id="horas">
                    <OrderHours
                        orderId={o.id}
                        data={data}
                        canManage={data.canManage}
                        running={data.runningTimer}
                        canStart={data.canStart}
                    />
                </div>
            )}
            {data.tab === 'history' && <History data={data} />}
        </Frame>
    );
}

function Work({
    order: o,
    data,
    completion,
    open,
    crewPeople,
    crewRoles,
    canEditCrew,
}: {
    order: Order;
    data: WorkData;
    completion: Completion;
    open: boolean;
    crewPeople: CrewPerson[];
    crewRoles: CrewRole[];
    canEditCrew: boolean;
}) {
    const customer = o.installation.customer;
    const address = [
        o.installation.site_address_line_1,
        o.installation.site_city,
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <>
            {data.planningIssues.length > 0 && (
                <div className="ops-warning" role="status">
                    <strong>Avisos de planificación</strong>
                    {data.planningIssues.map((issue) => (
                        <span key={issue}>{issue}</span>
                    ))}
                </div>
            )}
            <div className="ops-work-top">
                <Card title="Datos de la orden">
                    <dl className="ops-info">
                        <dt>Proyecto</dt>
                        <dd>
                            <Link
                                href={`/execution/projects/${o.installation.id}`}
                            >
                                {[
                                    o.installation.project_reference,
                                    o.installation.site_name,
                                ]
                                    .filter(Boolean)
                                    .join(' · ') || o.installation.id}
                            </Link>
                        </dd>
                        <dt>Cliente</dt>
                        <dd>
                            {customer ? (
                                <Link href={`/people/${customer.id}`}>
                                    {customer.company_name ??
                                        [
                                            customer.first_name,
                                            customer.last_name,
                                        ]
                                            .filter(Boolean)
                                            .join(' ')}
                                </Link>
                            ) : (
                                '—'
                            )}
                        </dd>
                        <dt>Dirección</dt>
                        <dd>
                            {address ? (
                                <a
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`}
                                >
                                    {address}
                                </a>
                            ) : (
                                'Dirección no registrada'
                            )}
                        </dd>
                        <dt>Previsto</dt>
                        <dd>
                            {o.scheduled_start
                                ? `${date(o.scheduled_start)} – ${date(o.scheduled_end)}`
                                : 'Sin planificar'}
                        </dd>
                        <dt>Responsable</dt>
                        <dd>{o.assigned_user?.name ?? 'Sin asignar'}</dd>
                        {o.vehicle && (
                            <>
                                <dt>Vehículo</dt>
                                <dd>
                                    {o.vehicle.registration} · {o.vehicle.name}
                                </dd>
                            </>
                        )}
                    </dl>
                </Card>
                <Card title="Instrucciones">
                    <p className="whitespace-pre-wrap">
                        {o.instructions || 'Sin instrucciones registradas'}
                    </p>
                    {o.completion_notes && (
                        <>
                            <h3>Notas de finalización</h3>
                            <p className="whitespace-pre-wrap">
                                {o.completion_notes}
                            </p>
                        </>
                    )}
                </Card>
            </div>
            <OrderCrew
                key={o.updated_at}
                order={o}
                candidates={crewPeople}
                roles={crewRoles}
                canEdit={canEditCrew}
            />
            <div id="tareas">
                <Card title="Tareas">
                    {data.tasks.length > 0 ? (
                        <Progress
                            done={
                                data.tasks.filter((task) => task.completed_at)
                                    .length
                            }
                            total={data.tasks.length}
                        />
                    ) : (
                        <p className="ops-empty">Sin tareas registradas.</p>
                    )}
                    {data.tasks.map((task) => (
                        <div className="ops-backlog" key={task.id}>
                            <label className="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    checked={!!task.completed_at}
                                    disabled={!open}
                                    onChange={(event) =>
                                        completeTask(
                                            o.id,
                                            task.id,
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    {task.label}
                                    {task.is_required && (
                                        <small>Obligatoria</small>
                                    )}
                                    {task.notes && <small>{task.notes}</small>}
                                </span>
                            </label>
                        </div>
                    ))}
                </Card>
            </div>
            <OrderFiles
                orderId={o.id}
                files={data.files}
                completion={completion}
                canPublish={data.canPublish}
            />
            <CustomerSignature
                orderId={o.id}
                completion={completion}
                open={open}
                canSign={data.canSign}
            />
        </>
    );
}

function History({ data }: { data: HistoryData }) {
    return (
        <>
            {data.scheduleHistory.length > 0 && (
                <Card title="Cambios de planificación">
                    {data.scheduleHistory.map((revision) => (
                        <div className="ops-backlog" key={revision.id}>
                            <span>
                                {revision.reason}
                                <small>
                                    {revision.previous_technician?.name ??
                                        'Sin asignar'}{' '}
                                    · {date(revision.old_scheduled_start)} –{' '}
                                    {date(revision.old_scheduled_end)}
                                </small>
                                <small>
                                    →{' '}
                                    {revision.next_technician?.name ??
                                        'Sin asignar'}{' '}
                                    · {date(revision.new_scheduled_start)} –{' '}
                                    {date(revision.new_scheduled_end)}
                                </small>
                            </span>
                            <span>
                                {revision.actor?.name ?? '—'} ·{' '}
                                {date(revision.created_at)}
                            </span>
                        </div>
                    ))}
                </Card>
            )}
            {data.vehicleHistory.length > 0 && (
                <Card title="Cambios de vehículo">
                    {data.vehicleHistory.map((revision) => (
                        <div className="ops-backlog" key={revision.id}>
                            <span>
                                {revision.previous_vehicle?.registration ?? '—'}{' '}
                                → {revision.next_vehicle?.registration ?? '—'}
                                <small>{revision.reason}</small>
                            </span>
                            <span>
                                {revision.actor?.name ?? '—'} ·{' '}
                                {date(revision.created_at)}
                            </span>
                        </div>
                    ))}
                </Card>
            )}
            <Card title="Actividad">
                {data.content.data.map((item) => (
                    <div className="ops-backlog" key={item.id}>
                        <span>
                            {events[item.event] ?? item.event}
                            {item.crew?.map((person) => (
                                <small key={person.name}>
                                    <span translate="no">{person.name}</span>
                                    {person.roles.map((role) => (
                                        <span key={role}>
                                            {' · '}
                                            <span>{role}</span>
                                        </span>
                                    ))}
                                </small>
                            ))}
                            {item.confirmation && (
                                <small>
                                    {item.confirmation.reason} ·{' '}
                                    {item.confirmation.warnings.join(' ')}
                                </small>
                            )}
                        </span>
                        <span>
                            {item.user?.name ?? '—'} · {date(item.created_at)}
                        </span>
                    </div>
                ))}
                {data.content.total ? (
                    <Pagination page={data.content} />
                ) : (
                    <p className="ops-empty">Todavía no hay actividad.</p>
                )}
            </Card>
        </>
    );
}
