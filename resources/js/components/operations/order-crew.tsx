import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CrewFields } from '@/components/operations/crew-fields';
import { Card } from '@/components/operations/workspace';
import type { Order } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { useLiveQuery } from '@/hooks/use-live-query';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import {
    companionProblems,
    memberName,
    savedCrew,
    userKey,
} from '@/lib/operations/crew';
import type {
    CrewDecision,
    CrewMember,
    CrewPerson,
    CrewRole,
} from '@/lib/operations/crew';

export function OrderCrew({
    order,
    candidates,
    roles,
    canEdit,
}: {
    order: Order;
    candidates: CrewPerson[];
    roles: CrewRole[];
    canEdit: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const crew = order.crew ?? [];
    const label = (role: string) =>
        roles.find((item) => item.value === role)?.label ?? role;
    const inCharge = userKey(order.assigned_user_id);
    const people = [
        ...(order.assigned_user
            ? [{ key: inCharge!, name: order.assigned_user.name }]
            : []),
        ...crew
            .filter((member) => member.key !== inCharge)
            .map((member) => ({
                key: member.key,
                name: memberName(member, []),
            })),
    ];

    return (
        <div id="equipo">
            <Card title="Quién va">
                {editing ? (
                    <CrewForm
                        order={order}
                        candidates={candidates}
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
                                crew.find((member) => member.key === person.key)
                                    ?.roles ?? [];

                            return (
                                <div className="ops-backlog" key={person.key}>
                                    <span>
                                        <b translate="no">{person.name}</b>
                                        {person.key === inCharge && (
                                            <small>Responsable</small>
                                        )}
                                        {person.key.startsWith('person:') && (
                                            <small>Sin usuario</small>
                                        )}
                                        {person.key.startsWith('external:') && (
                                            <small>Externo</small>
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
    candidates,
    roles,
    onClose,
}: {
    order: Order;
    candidates: CrewPerson[];
    roles: CrewRole[];
    onClose: () => void;
}) {
    const initial: CrewMember[] = (order.crew ?? []).map((member) => ({
        key: member.key,
        name: member.name,
        roles: member.roles ?? [],
    }));
    const form = useForm({
        crew: initial,
        schedule_warning_reason: '',
        expected_updated_at: order.updated_at,
    });
    const dated = !!order.scheduled_start && !!order.scheduled_end;
    const check = useLiveQuery<{
        companions: CrewDecision[];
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
        (member) => !initial.some((item) => item.key === member.key),
    );
    const { blocked, warnings } = companionProblems(
        added,
        userKey(order.assigned_user_id),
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
                        crew: savedCrew(
                            values.crew,
                            userKey(order.assigned_user_id),
                        ),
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
                    people={candidates}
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
