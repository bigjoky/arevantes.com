import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CrewFields } from '@/components/operations/crew-fields';
import { Card } from '@/components/operations/workspace';
import type { Order } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { useLiveQuery } from '@/hooks/use-live-query';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import { companionProblems, savedCrew } from '@/lib/operations/crew';
import type { CrewMember, CrewRole } from '@/lib/operations/crew';

type Person = { id: number; name: string };

export function OrderCrew({
    order,
    users,
    roles,
    canEdit,
}: {
    order: Order;
    users: Person[];
    roles: CrewRole[];
    canEdit: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const crew = order.crew ?? [];
    const label = (role: string) =>
        roles.find((item) => item.value === role)?.label ?? role;
    const people = [
        ...(order.assigned_user
            ? [{ ...order.assigned_user, inCharge: true }]
            : []),
        ...crew
            .filter((member) => member.user_id !== order.assigned_user_id)
            .map((member) => ({
                id: member.user_id,
                name: member.user?.name ?? `#${member.user_id}`,
                inCharge: false,
            })),
    ];

    return (
        <div id="equipo">
            <Card title="Quién va">
                {editing ? (
                    <CrewForm
                        order={order}
                        users={users}
                        roles={roles}
                        onClose={() => setEditing(false)}
                    />
                ) : (
                    <>
                        {people.length === 0 && (
                            <p className="ops-empty">
                                Todavía no hay nadie asignado.
                            </p>
                        )}
                        {people.map((person) => {
                            const own =
                                crew.find(
                                    (member) => member.user_id === person.id,
                                )?.roles ?? [];

                            return (
                                <div className="ops-backlog" key={person.id}>
                                    <span>
                                        <b translate="no">{person.name}</b>
                                        {person.inCharge && (
                                            <small>Responsable</small>
                                        )}
                                    </span>
                                    <span className="ops-crew-tags">
                                        {own.length ? (
                                            own.map((role) => (
                                                <span key={role}>
                                                    {label(role)}
                                                </span>
                                            ))
                                        ) : (
                                            <small>Sin función indicada</small>
                                        )}
                                    </span>
                                </div>
                            );
                        })}
                        {canEdit && (
                            <Button
                                type="button"
                                variant="outline"
                                className="mt-3"
                                onClick={() => setEditing(true)}
                            >
                                Cambiar equipo
                            </Button>
                        )}
                    </>
                )}
            </Card>
        </div>
    );
}

function CrewForm({
    order,
    users,
    roles,
    onClose,
}: {
    order: Order;
    users: Person[];
    roles: CrewRole[];
    onClose: () => void;
}) {
    const initial: CrewMember[] = (order.crew ?? []).map((member) => ({
        user_id: member.user_id,
        roles: member.roles ?? [],
    }));
    const form = useForm({
        crew: initial,
        schedule_warning_reason: '',
        expected_updated_at: order.updated_at,
    });
    const dated = !!order.scheduled_start && !!order.scheduled_end;
    const check = useLiveQuery<{
        companions: (Person & { status: string; issues: string[] })[];
    }>(
        dated
            ? `/operations/planning/${order.id}/availability?${new URLSearchParams(
                  {
                      scheduled_start: order.scheduled_start!,
                      scheduled_end: order.scheduled_end!,
                  },
              )}`
            : null,
        0,
    );
    const added = form.data.crew.filter(
        (member) => !initial.some((item) => item.user_id === member.user_id),
    );
    const { blocked, warnings } = companionProblems(
        added,
        order.assigned_user_id,
        check.data?.companions,
    );
    const errors = form.errors as Record<string, string>;
    const needsReason = warnings.length > 0 || !!errors.schedule_warnings;
    const protection = useOperationsFormProtection(() => form);

    return (
        <>
            {protection.confirmation}
            <form
                className="ops-crew-form"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (blocked.length > 0 || !protection.beginSubmit()) {
                        return;
                    }

                    form.transform((values) => ({
                        ...values,
                        crew: savedCrew(values.crew, order.assigned_user_id),
                        schedule_warning_reason: needsReason
                            ? values.schedule_warning_reason
                            : '',
                    }));
                    form.put(`/work-orders/${order.id}/crew`, {
                        preserveScroll: true,
                        onSuccess: () => protection.saved(onClose),
                        onFinish: protection.finishSubmit,
                    });
                }}
            >
                <p className="ops-hint">
                    Marca lo que hace cada persona en este trabajo. La persona
                    responsable se cambia al reprogramar.
                </p>
                <CrewFields
                    responsible={order.assigned_user}
                    users={users}
                    roles={roles}
                    value={form.data.crew}
                    onChange={(crew) => form.setData('crew', crew)}
                    decisions={check.data?.companions}
                />
                {check.loading && (
                    <p role="status">Comprobando disponibilidad…</p>
                )}
                {needsReason && (
                    <div className="ops-warning">
                        <span role="alert">
                            {errors.schedule_warnings ||
                                warnings
                                    .map(
                                        (item) =>
                                            `${item.name}: ${item.issues.join(' ')}`,
                                    )
                                    .join(' ')}
                        </span>
                        <label>
                            <span>Motivo para planificar igualmente</span>
                            <input
                                required
                                maxLength={1000}
                                value={form.data.schedule_warning_reason}
                                onChange={(event) =>
                                    form.setData(
                                        'schedule_warning_reason',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                    </div>
                )}
                {Object.entries(errors)
                    .filter(([key]) => key !== 'schedule_warnings')
                    .map(([key, error]) => (
                        <p role="alert" key={key}>
                            {error}
                        </p>
                    ))}
                {blocked.length > 0 && (
                    <p role="status">
                        Hay personas del equipo que no están disponibles en esa
                        fecha.
                    </p>
                )}
                <div className="ops-dialog-actions">
                    <Button disabled={form.processing || blocked.length > 0}>
                        Guardar equipo
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => protection.requestClose(onClose)}
                    >
                        Cancelar
                    </Button>
                </div>
            </form>
        </>
    );
}
