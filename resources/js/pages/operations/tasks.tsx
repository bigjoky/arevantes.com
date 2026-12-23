import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import {
    ActivityDialog,
    activityEditable,
    changeStatus,
} from '@/components/operations/activity-dialog';
import type {
    Activity,
    ActivityOptions,
} from '@/components/operations/activity-dialog';
import {
    Card,
    Frame,
    Pagination,
    date,
} from '@/components/operations/workspace';
import type { Page } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import {
    activityStatuses,
    activityTypes,
    priorities,
} from '@/lib/operations/calendar';
import { operationsOrderUrl } from '@/lib/operations/navigation';

type Filters = Record<string, string | number | undefined>;
type Props = Omit<ActivityOptions, 'owners'> & {
    activities: Page<Activity>;
    metrics: Record<'today' | 'overdue' | 'blocked' | 'unassigned', number>;
    users: ActivityOptions['owners'];
    filters: Filters;
};

const path = '/operations/tasks';
const shortcuts: [keyof Props['metrics'], string, Filters][] = [
    ['today', 'Para hoy', { due: 'today' }],
    ['overdue', 'Vencidas', { due: 'overdue' }],
    ['blocked', 'Bloqueadas', { status: 'blocked' }],
    ['unassigned', 'Sin responsable', { owner: 0 }],
];
const url = (filters: Filters) => {
    const query = new URLSearchParams();
    Object.entries(filters).forEach(
        ([key, value]) =>
            value !== undefined &&
            value !== '' &&
            query.set(key, String(value)),
    );

    return query.size ? `${path}?${query}` : path;
};

export default function TasksPage(data: Props) {
    const { url: current } = usePage();
    const [selected, setSelected] = useState<Activity | 'new' | null>(null);
    const [blocking, setBlocking] = useState<Activity | null>(null);
    const { filters } = data;
    const context: ActivityOptions = { ...data, owners: data.users };
    const linked = Boolean(
        filters.focus || filters.installation || filters.planning_request,
    );
    const filter = (changes: Filters) =>
        router.get(url({ ...filters, focus: undefined, ...changes }));

    return (
        <Frame
            title="Tareas"
            description="Tareas, llamadas y recordatorios. Lo que tiene inicio y fin está en el calendario."
            actions={
                <Button onClick={() => setSelected('new')}>
                    <Plus size={16} /> Nueva tarea
                </Button>
            }
        >
            {linked ? (
                <p className="ops-hint">
                    {filters.planning_request
                        ? `Tareas de la solicitud de planificación ${filters.planning_request}.`
                        : filters.installation
                          ? `Tareas y visitas de ${data.installations.find((item) => item.id === filters.installation)?.project_reference ?? 'este proyecto'}.`
                          : 'Actividad seleccionada.'}{' '}
                    <Link href={path} className="underline">
                        Ver todas las tareas
                    </Link>
                </p>
            ) : (
                <nav className="ops-task-counts" aria-label="Resumen de tareas">
                    {shortcuts
                        .filter(
                            ([key]) =>
                                key !== 'unassigned' || data.users.length > 1,
                        )
                        .map(([key, label, target]) => (
                            <Link
                                key={key}
                                href={url(target)}
                                aria-current={
                                    current === url(target) ? 'page' : undefined
                                }
                            >
                                <strong>{data.metrics[key]}</strong> {label}
                            </Link>
                        ))}
                </nav>
            )}
            <form
                className="ops-filters"
                onSubmit={(event) => {
                    event.preventDefault();
                    filter({
                        q: String(
                            new FormData(event.currentTarget).get('q') ?? '',
                        ),
                    });
                }}
            >
                <label>
                    Buscar
                    <input
                        name="q"
                        maxLength={100}
                        placeholder="Título o notas"
                        defaultValue={filters.q ?? ''}
                    />
                </label>
                <details
                    className="ops-filter-more"
                    open={Boolean(
                        filters.type || filters.priority || filters.owner,
                    )}
                >
                    <summary>Más filtros</summary>
                    <div className="ops-filter-options">
                        <Choice
                            label="Estado"
                            value={filters.status}
                            onChange={(status) => filter({ status })}
                            options={[
                                ['active', 'Abiertas'],
                                ...Object.entries(activityStatuses),
                                ['all', 'Todos'],
                            ]}
                        />
                        <Choice
                            label="Tipo"
                            value={filters.type}
                            onChange={(type) => filter({ type })}
                            options={[
                                ['', 'Sin hueco en el calendario'],
                                ...Object.entries(activityTypes),
                                ['all', 'Todos'],
                            ]}
                        />
                        <Choice
                            label="Prioridad"
                            value={filters.priority}
                            onChange={(priority) => filter({ priority })}
                            options={[
                                ['', 'Todas'],
                                ...Object.entries(priorities),
                            ]}
                        />
                        {data.users.length > 1 && (
                            <Choice
                                label="Responsable"
                                value={filters.owner}
                                onChange={(owner) => filter({ owner })}
                                options={[
                                    ['', 'Todos'],
                                    ['0', 'Sin responsable'],
                                    ...data.users.map((user) => [
                                        String(user.id),
                                        user.name,
                                    ]),
                                ]}
                            />
                        )}
                    </div>
                </details>
                <Button variant="outline">Buscar</Button>
                <Link href={path}>Limpiar</Link>
            </form>
            <Card title={`${data.activities.total} en la lista`}>
                {data.activities.data.map((activity) => {
                    const late =
                        activity.due_at &&
                        !['completed', 'cancelled'].includes(activity.status) &&
                        new Date(activity.due_at) < new Date();
                    const editable = activityEditable(activity, context);
                    const open = !['completed', 'cancelled'].includes(
                        activity.status,
                    );

                    return (
                        <div className="ops-task" key={activity.id}>
                            <div>
                                {editable ? (
                                    <button
                                        type="button"
                                        className="ops-task-title"
                                        onClick={() => setSelected(activity)}
                                    >
                                        {activity.title}
                                    </button>
                                ) : (
                                    <b>{activity.title}</b>
                                )}
                                <small>
                                    {[
                                        activityTypes[activity.type],
                                        activity.installation
                                            ?.project_reference ??
                                            activity.installation?.site_name,
                                        activity.person &&
                                            [
                                                activity.person.first_name,
                                                activity.person.last_name,
                                            ]
                                                .filter(Boolean)
                                                .join(' '),
                                        activity.assigned_user?.name ??
                                            'Sin responsable',
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </small>
                                {activity.blocked_reason && (
                                    <small className="text-destructive">
                                        Bloqueada: {activity.blocked_reason}
                                    </small>
                                )}
                            </div>
                            <div className="ops-task-state">
                                <span
                                    className={`ops-badge ops-${activity.status === 'pending' ? 'planned' : activity.status}`}
                                >
                                    {activityStatuses[activity.status]}
                                </span>
                                {activity.priority === 'high' && (
                                    <span className="ops-badge ops-blocked">
                                        Prioridad alta
                                    </span>
                                )}
                                <small
                                    className={
                                        late ? 'text-destructive' : undefined
                                    }
                                >
                                    {activity.due_at || activity.starts_at
                                        ? `${late ? 'Venció el ' : ''}${date(activity.due_at ?? activity.starts_at)}`
                                        : 'Sin fecha'}
                                </small>
                            </div>
                            <div className="ops-task-actions">
                                {activity.work_order && (
                                    <Button size="sm" variant="outline" asChild>
                                        <Link
                                            href={operationsOrderUrl(
                                                activity.work_order.id,
                                                current,
                                            )}
                                        >
                                            {activity.work_order.number}
                                        </Link>
                                    </Button>
                                )}
                                {editable &&
                                    open &&
                                    activity.status !== 'in_progress' && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                changeStatus(
                                                    activity,
                                                    'in_progress',
                                                )
                                            }
                                        >
                                            Empezar
                                        </Button>
                                    )}
                                {editable &&
                                    open &&
                                    activity.status !== 'blocked' && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                setBlocking(activity)
                                            }
                                        >
                                            Bloquear
                                        </Button>
                                    )}
                                {editable && open && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            changeStatus(activity, 'completed')
                                        }
                                    >
                                        Completar
                                    </Button>
                                )}
                            </div>
                            {blocking?.id === activity.id && (
                                <BlockForm
                                    activity={activity}
                                    onClose={() => setBlocking(null)}
                                />
                            )}
                        </div>
                    );
                })}
                {!data.activities.total && (
                    <p className="ops-empty">
                        No hay tareas con estos filtros.
                    </p>
                )}
                {data.activities.last_page > 1 && (
                    <Pagination page={data.activities} />
                )}
            </Card>
            {selected && (
                <ActivityDialog
                    {...context}
                    activity={selected === 'new' ? undefined : selected}
                    onClose={() => setSelected(null)}
                />
            )}
        </Frame>
    );
}

function BlockForm({
    activity,
    onClose,
}: {
    activity: Activity;
    onClose: () => void;
}) {
    const form = useForm({ status: 'blocked', blocked_reason: '' });

    return (
        <form
            className="ops-task-block"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch(`/operations/activities/${activity.id}`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                });
            }}
        >
            <label>
                ¿Qué falta para poder seguir?
                <input
                    autoFocus
                    required
                    maxLength={1000}
                    value={form.data.blocked_reason}
                    onChange={(event) =>
                        form.setData('blocked_reason', event.target.value)
                    }
                />
            </label>
            {form.errors.blocked_reason && (
                <p role="alert">{form.errors.blocked_reason}</p>
            )}
            <Button size="sm" disabled={form.processing}>
                Bloquear tarea
            </Button>
            <Button size="sm" type="button" variant="outline" onClick={onClose}>
                Cancelar
            </Button>
        </form>
    );
}

function Choice({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value?: string | number;
    options: string[][];
    onChange: (value: string) => void;
}) {
    return (
        <label>
            {label}
            <select
                value={String(value ?? '')}
                onChange={(event) => onChange(event.target.value)}
            >
                {options.map(([key, text]) => (
                    <option key={key} value={key}>
                        {text}
                    </option>
                ))}
            </select>
        </label>
    );
}
