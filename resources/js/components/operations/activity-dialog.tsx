import { Form, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { ScheduleWarningReason } from '@/components/operations/schedule-warning-reason';
import {
    availabilityLabel,
    date,
    kinds,
} from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { businessDateTimeInput, scheduleInput } from '@/lib/business-time';
import {
    activityStatuses,
    activityTypes,
    priorities,
} from '@/lib/operations/calendar';

export type Activity = {
    id: number;
    title: string;
    type: string;
    status: string;
    priority: string;
    notes: string | null;
    blocked_reason: string | null;
    starts_at: string | null;
    due_at: string | null;
    updated_at: string;
    vehicle_id: number | null;
    vehicle_required: boolean;
    opportunity_id?: number | null;
    installation: {
        id: number;
        project_reference: string | null;
        site_name: string | null;
    } | null;
    person?: { first_name: string; last_name: string | null } | null;
    assigned_user: { id: number; name: string } | null;
    work_order?: { id: number; number: string } | null;
};
export type ActivityOptions = {
    installations: {
        id: number;
        project_reference: string | null;
        site_name: string | null;
    }[];
    vehicles: { id: number; name: string; registration: string }[];
    owners: { id: number; name: string; role: string }[];
    canManage: boolean;
    currentUserId: number;
};
type Check = {
    vehicles: {
        id: number;
        name: string;
        registration: string;
        status: string;
        issues: string[];
    }[];
    assignee: { status: string; issues: string[] } | null;
};
type VehicleChange = {
    id: number;
    reason: string;
    actor: { name: string } | null;
    previous_vehicle: { registration: string } | null;
    next_vehicle: { registration: string } | null;
};

const roles: Record<string, string> = {
    admin: 'Administración',
    commercial: 'Comercial',
    technician: 'Técnico',
};
const options = (labels: Record<string, string>) =>
    Object.entries(labels).map(([value, label]) => (
        <option key={value} value={value}>
            {label}
        </option>
    ));
export const activityEditable = (
    activity: Activity,
    { canManage, currentUserId }: ActivityOptions,
) =>
    !activity.work_order &&
    (canManage || activity.assigned_user?.id === currentUserId);

function Field({
    label,
    error,
    wide = false,
    children,
}: {
    label: string;
    error?: string;
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <label className={wide ? 'ops-wide' : undefined}>
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}

/** The only form for visits and tasks, from the calendar and from the task list. */
export function ActivityDialog({
    activity,
    defaultType = 'task',
    onClose,
    ...context
}: ActivityOptions & {
    activity?: Activity;
    defaultType?: string;
    onClose: () => void;
}) {
    const { installations, vehicles, owners, canManage, currentUserId } =
        context;
    const [status, setStatus] = useState(activity?.status ?? 'pending');
    const [vehicle, setVehicle] = useState(String(activity?.vehicle_id ?? ''));
    const [required, setRequired] = useState(
        activity?.vehicle_required ?? false,
    );
    const [check, setCheck] = useState<Check | null>(null);
    const [checkError, setCheckError] = useState('');
    const [history, setHistory] = useState<VehicleChange[] | null>(null);
    const [converting, setConverting] = useState(false);
    const editing = Boolean(activity);
    // Without permission over installations, an existing activity only changes state and notes.
    const full = canManage || !editing;
    const vehicleReady = vehicle
        ? check?.vehicles.find((item) => String(item.id) === vehicle)
              ?.status === 'available' &&
          check.assignee?.status !== 'unavailable'
        : !required;
    const untouchedVehicle =
        editing &&
        vehicle === String(activity?.vehicle_id ?? '') &&
        required === activity?.vehicle_required;
    const closed = ['completed', 'cancelled'].includes(status);
    const [datesTouched, setDatesTouched] = useState(false);
    const ready =
        vehicleReady || (untouchedVehicle && (closed || !datesTouched));
    // Already consulted: ask for the reason now instead of after a rejected attempt.
    const knownWarnings =
        !closed &&
        (vehicle || required) &&
        !(untouchedVehicle && !datesTouched) &&
        ['warning', 'unknown'].includes(check?.assignee?.status ?? '')
            ? check?.assignee?.issues.join(' ')
            : undefined;

    async function checkVehicles(form: HTMLFormElement) {
        const values = new FormData(form);
        const start = String(values.get('starts_at') ?? '');
        const end = String(values.get('due_at') ?? '');
        setCheckError('');
        setCheck(null);

        if (!start || !end) {
            setCheckError('Indica primero el inicio y el fin.');

            return;
        }

        const query = new URLSearchParams({
            starts_at: scheduleInput(start, activity?.starts_at),
            ends_at: scheduleInput(end, activity?.due_at),
        });
        const assignee = String(values.get('assigned_user_id') ?? '');

        if (assignee) {
            query.set('assignee_id', assignee);
        }

        if (activity) {
            query.set('except_activity_id', String(activity.id));
        }

        const response = await fetch(
            `/operations/vehicles/availability?${query}`,
            { headers: { Accept: 'application/json' } },
        ).catch(() => null);

        if (!response?.ok) {
            setCheckError(
                'No se pudo comprobar la disponibilidad del vehículo.',
            );

            return;
        }

        const result = await response.json();
        const now = new FormData(form);

        // An answer about dates or a person already changed is worthless.
        if (
            form.isConnected &&
            now.get('starts_at') === start &&
            now.get('due_at') === end &&
            String(now.get('assigned_user_id') ?? '') === assignee
        ) {
            setCheck({
                vehicles: result.vehicles,
                assignee: assignee ? result.assignee : null,
            });
        }
    }

    if (activity && converting) {
        return <ConvertDialog activity={activity} onClose={onClose} />;
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="ops-workspace ops-dialog max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {activity
                            ? activity.title
                            : defaultType === 'visit'
                              ? 'Nueva visita'
                              : 'Nueva tarea'}
                    </DialogTitle>
                    <DialogDescription>
                        {activity
                            ? [
                                  activityTypes[activity.type],
                                  activity.installation?.project_reference ??
                                      activity.installation?.site_name,
                                  activity.person &&
                                      [
                                          activity.person.first_name,
                                          activity.person.last_name,
                                      ]
                                          .filter(Boolean)
                                          .join(' '),
                              ]
                                  .filter(Boolean)
                                  .join(' · ')
                            : 'Con inicio y fin aparece en el calendario; sin ellos, en Tareas.'}
                    </DialogDescription>
                </DialogHeader>
                {activity && (
                    <div className="ops-dialog-actions">
                        {!closed && status === activity.status && (
                            <Button
                                size="sm"
                                onClick={() =>
                                    changeStatus(activity, 'completed', onClose)
                                }
                            >
                                Completar
                            </Button>
                        )}
                        {canManage &&
                            activity.installation &&
                            !['completed', 'cancelled'].includes(
                                activity.status,
                            ) && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setConverting(true)}
                                >
                                    Convertir en orden
                                </Button>
                            )}
                        {activity.opportunity_id && (
                            <Button size="sm" variant="outline" asChild>
                                <Link
                                    href={`/opportunities/${activity.opportunity_id}`}
                                >
                                    Abrir oportunidad
                                </Link>
                            </Button>
                        )}
                        {canManage && (
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive"
                                onClick={() =>
                                    window.confirm(
                                        '¿Eliminar esta actividad? Dejará de verse en el calendario y en Tareas.',
                                    ) &&
                                    router.delete(
                                        `/operations/activities/${activity.id}`,
                                        {
                                            preserveScroll: true,
                                            onSuccess: onClose,
                                        },
                                    )
                                }
                            >
                                Eliminar
                            </Button>
                        )}
                    </div>
                )}
                <Form
                    action={
                        activity
                            ? `/operations/activities/${activity.id}`
                            : '/operations/activities'
                    }
                    method={activity ? 'patch' : 'post'}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    transform={(values) => ({
                        ...values,
                        ...(values.starts_at
                            ? {
                                  starts_at: scheduleInput(
                                      String(values.starts_at),
                                      activity?.starts_at,
                                  ),
                              }
                            : {}),
                        ...(values.due_at
                            ? {
                                  due_at: scheduleInput(
                                      String(values.due_at),
                                      activity?.due_at,
                                  ),
                              }
                            : {}),
                    })}
                    className="ops-dialog-form"
                >
                    {({ errors, processing, clearErrors }) => (
                        <>
                            {activity && canManage && (
                                <input
                                    type="hidden"
                                    name="expected_updated_at"
                                    value={activity.updated_at}
                                />
                            )}
                            {full && (
                                <>
                                    <Field
                                        label="Título"
                                        error={errors.title}
                                        wide
                                    >
                                        <input
                                            name="title"
                                            required
                                            maxLength={255}
                                            defaultValue={activity?.title}
                                        />
                                    </Field>
                                    <Field label="Tipo" error={errors.type}>
                                        <select
                                            name="type"
                                            defaultValue={
                                                activity?.type ?? defaultType
                                            }
                                        >
                                            {options(activityTypes)}
                                        </select>
                                    </Field>
                                    <Field
                                        label="Prioridad"
                                        error={errors.priority}
                                    >
                                        <select
                                            name="priority"
                                            defaultValue={
                                                activity?.priority ?? 'normal'
                                            }
                                        >
                                            {options(priorities)}
                                        </select>
                                    </Field>
                                    <Field
                                        label="Inicio"
                                        error={errors.starts_at}
                                    >
                                        <input
                                            type="datetime-local"
                                            name="starts_at"
                                            defaultValue={businessDateTimeInput(
                                                activity?.starts_at ?? null,
                                            )}
                                            onChange={() => {
                                                setCheck(null);
                                                setDatesTouched(true);
                                            }}
                                        />
                                    </Field>
                                    <Field
                                        label="Fin o vencimiento"
                                        error={
                                            errors.due_at ??
                                            errors.scheduled_start ??
                                            errors.scheduled_end
                                        }
                                    >
                                        <input
                                            type="datetime-local"
                                            name="due_at"
                                            defaultValue={businessDateTimeInput(
                                                activity?.due_at ?? null,
                                            )}
                                            onChange={() => {
                                                setCheck(null);
                                                setDatesTouched(true);
                                            }}
                                        />
                                    </Field>
                                    {canManage ? (
                                        <Field
                                            label="Responsable"
                                            error={errors.assigned_user_id}
                                        >
                                            <select
                                                name="assigned_user_id"
                                                defaultValue={
                                                    activity
                                                        ? (activity
                                                              .assigned_user
                                                              ?.id ?? '')
                                                        : currentUserId
                                                }
                                                onChange={() => {
                                                    setCheck(null);
                                                    setDatesTouched(true);
                                                }}
                                            >
                                                <option value="">
                                                    Sin asignar
                                                </option>
                                                {owners.map((user) => (
                                                    <option
                                                        key={user.id}
                                                        value={user.id}
                                                    >
                                                        {user.name} ·{' '}
                                                        {roles[user.role]}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    ) : (
                                        <input
                                            type="hidden"
                                            name="assigned_user_id"
                                            value={currentUserId}
                                        />
                                    )}
                                    <Field
                                        label="Proyecto"
                                        error={errors.installation_id}
                                    >
                                        <select
                                            name="installation_id"
                                            defaultValue={
                                                activity?.installation?.id ?? ''
                                            }
                                        >
                                            <option value="">
                                                Sin proyecto
                                            </option>
                                            {activity?.installation &&
                                                !installations.some(
                                                    (item) =>
                                                        item.id ===
                                                        activity.installation!
                                                            .id,
                                                ) && (
                                                    <option
                                                        value={
                                                            activity
                                                                .installation.id
                                                        }
                                                    >
                                                        {activity.installation
                                                            .project_reference ??
                                                            activity
                                                                .installation
                                                                .site_name ??
                                                            activity
                                                                .installation
                                                                .id}
                                                    </option>
                                                )}
                                            {installations.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.project_reference ??
                                                        item.site_name ??
                                                        item.id}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                </>
                            )}
                            {editing && (
                                <Field label="Estado" error={errors.status}>
                                    <select
                                        name="status"
                                        value={status}
                                        onChange={(event) =>
                                            setStatus(event.target.value)
                                        }
                                    >
                                        {options(activityStatuses)}
                                    </select>
                                </Field>
                            )}
                            {editing && status === 'blocked' && (
                                <Field
                                    label="Motivo del bloqueo"
                                    error={errors.blocked_reason}
                                    wide
                                >
                                    <input
                                        name="blocked_reason"
                                        required
                                        maxLength={1000}
                                        defaultValue={
                                            activity?.blocked_reason ?? ''
                                        }
                                    />
                                </Field>
                            )}
                            <Field label="Notas" error={errors.notes} wide>
                                <textarea
                                    name="notes"
                                    rows={3}
                                    defaultValue={activity?.notes ?? ''}
                                />
                            </Field>
                            {canManage && (
                                <details
                                    className="ops-wide"
                                    open={Boolean(
                                        activity?.vehicle_id ||
                                        activity?.vehicle_required ||
                                        errors.vehicle_id ||
                                        errors.vehicle_change_reason,
                                    )}
                                >
                                    <summary>Vehículo</summary>
                                    <div className="ops-dialog-form">
                                        <Field
                                            label="Vehículo asignado"
                                            error={errors.vehicle_id}
                                        >
                                            <select
                                                name="vehicle_id"
                                                value={vehicle}
                                                onChange={(event) =>
                                                    setVehicle(
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Sin vehículo
                                                </option>
                                                {vehicles.map((item) => (
                                                    <option
                                                        key={item.id}
                                                        value={item.id}
                                                    >
                                                        {item.registration} ·{' '}
                                                        {item.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <input
                                            type="hidden"
                                            name="vehicle_required"
                                            value={required ? '1' : '0'}
                                        />
                                        <label className="ops-check">
                                            <input
                                                type="checkbox"
                                                checked={required}
                                                onChange={(event) =>
                                                    setRequired(
                                                        event.target.checked,
                                                    )
                                                }
                                            />{' '}
                                            Hace falta un vehículo
                                        </label>
                                        {editing && (
                                            <Field
                                                label="Motivo del cambio de vehículo"
                                                error={
                                                    errors.vehicle_change_reason
                                                }
                                                wide
                                            >
                                                <input
                                                    name="vehicle_change_reason"
                                                    maxLength={1000}
                                                />
                                            </Field>
                                        )}
                                        <div className="ops-wide ops-dialog-actions">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={(event) =>
                                                    checkVehicles(
                                                        event.currentTarget
                                                            .form!,
                                                    )
                                                }
                                            >
                                                Consultar disponibilidad
                                            </Button>
                                            {activity && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={async () => {
                                                        const response =
                                                            await fetch(
                                                                `/operations/activities/${activity.id}/vehicle-history`,
                                                                {
                                                                    headers: {
                                                                        Accept: 'application/json',
                                                                    },
                                                                },
                                                            ).catch(() => null);

                                                        if (response?.ok) {
                                                            setHistory(
                                                                (
                                                                    await response.json()
                                                                ).history,
                                                            );
                                                        } else {
                                                            setCheckError(
                                                                'No se pudo consultar el historial de vehículos.',
                                                            );
                                                        }
                                                    }}
                                                >
                                                    Ver historial de vehículos
                                                </Button>
                                            )}
                                        </div>
                                        {checkError && (
                                            <p
                                                role="alert"
                                                className="ops-wide"
                                            >
                                                {checkError}
                                            </p>
                                        )}
                                        {check && (
                                            <div
                                                aria-live="polite"
                                                className="ops-wide"
                                            >
                                                {check.assignee && (
                                                    <p>
                                                        Responsable ·{' '}
                                                        {availabilityLabel(
                                                            check.assignee
                                                                .status,
                                                        )}{' '}
                                                        {check.assignee.issues.join(
                                                            ' ',
                                                        )}
                                                    </p>
                                                )}
                                                {check.vehicles.map((item) => (
                                                    <p key={item.id}>
                                                        {item.registration} ·{' '}
                                                        {item.name} ·{' '}
                                                        {availabilityLabel(
                                                            item.status,
                                                        )}{' '}
                                                        {item.issues.join(' ')}
                                                    </p>
                                                ))}
                                            </div>
                                        )}
                                        {history && (
                                            <div className="ops-wide">
                                                {history.length === 0 && (
                                                    <p>
                                                        Sin cambios de vehículo.
                                                    </p>
                                                )}
                                                {history.map((item) => (
                                                    <p key={item.id}>
                                                        {item.actor?.name ??
                                                            '—'}{' '}
                                                        ·{' '}
                                                        {item.previous_vehicle
                                                            ?.registration ??
                                                            '—'}{' '}
                                                        →{' '}
                                                        {item.next_vehicle
                                                            ?.registration ??
                                                            '—'}{' '}
                                                        · {item.reason}
                                                    </p>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                </details>
                            )}
                            <InputError message={errors.expected_updated_at} />
                            <ScheduleWarningReason
                                warnings={
                                    errors.schedule_warnings ?? knownWarnings
                                }
                                onPlanChange={() =>
                                    clearErrors('schedule_warnings')
                                }
                            />
                            {canManage && !ready && (
                                <p className="ops-wide">
                                    {vehicle
                                        ? 'Consulta la disponibilidad del vehículo antes de guardar.'
                                        : 'Elige un vehículo o indica que no hace falta.'}
                                </p>
                            )}
                            <div className="ops-wide ops-dialog-actions">
                                <Button
                                    disabled={
                                        processing || (canManage && !ready)
                                    }
                                >
                                    {editing ? 'Guardar cambios' : 'Crear'}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export function changeStatus(
    activity: Activity,
    status: string,
    onSuccess?: () => void,
) {
    router.patch(
        `/operations/activities/${activity.id}`,
        { status },
        { preserveScroll: true, onSuccess },
    );
}

function ConvertDialog({
    activity,
    onClose,
}: {
    activity: Activity;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="ops-workspace ops-dialog">
                <DialogHeader>
                    <DialogTitle>Convertir en orden de trabajo</DialogTitle>
                    <DialogDescription>
                        {activity.title} · {date(activity.starts_at)}. La orden
                        conserva fecha, responsable, vehículo y notas.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={`/operations/activities/${activity.id}/work-order`}
                    method="post"
                    onSuccess={onClose}
                    transform={(values) => ({
                        ...values,
                        scheduled_end: values.scheduled_end
                            ? scheduleInput(
                                  String(values.scheduled_end),
                                  activity.due_at,
                              )
                            : null,
                    })}
                    className="ops-dialog-form"
                >
                    {({ errors, processing, clearErrors }) => (
                        <>
                            <Field label="Tipo de trabajo" error={errors.kind}>
                                <select
                                    name="kind"
                                    defaultValue={
                                        activity.type === 'visit'
                                            ? 'survey'
                                            : 'installation'
                                    }
                                >
                                    {options(kinds)}
                                </select>
                            </Field>
                            <Field
                                label="Fin previsto"
                                error={
                                    errors.scheduled_end ??
                                    errors.scheduled_start ??
                                    errors.assigned_user_id ??
                                    errors.vehicle_id
                                }
                            >
                                <input
                                    type="datetime-local"
                                    name="scheduled_end"
                                    defaultValue={businessDateTimeInput(
                                        activity.due_at,
                                    )}
                                />
                            </Field>
                            <ScheduleWarningReason
                                warnings={errors.schedule_warnings}
                                onPlanChange={() =>
                                    clearErrors('schedule_warnings')
                                }
                            />
                            <div className="ops-wide ops-dialog-actions">
                                <Button disabled={processing}>
                                    Crear orden
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
