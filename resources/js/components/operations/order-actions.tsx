import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { kinds } from '@/components/operations/workspace';
import type { Order } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';

const labels: Record<string, string> = {
    in_progress: 'Empezar',
    completed: 'Finalizar',
    blocked: 'Bloquear',
    planned: 'Volver a planificada',
    cancelled: 'Cancelar orden',
};

/** One main step for each state; the rest stay available as secondary buttons. */
export function OrderActions({
    order,
    transitions,
}: {
    order: Order;
    transitions: string[];
}) {
    const [target, setTarget] = useState<string | null>(null);
    const form = useForm({ completion_notes: '', blocked_reason: '' });
    const protection = useOperationsFormProtection(() => form);
    const main = ['completed', 'in_progress'].find(
        (status) =>
            transitions.includes(status) &&
            (status !== 'completed' || order.status === 'in_progress'),
    );
    const others = transitions.filter((status) => status !== main);
    const send = (status: string) => {
        if (!protection.beginSubmit()) {
            return;
        }

        form.transform((values) => ({
            status,
            completion_notes:
                status === 'completed'
                    ? values.completion_notes
                    : (order.completion_notes ?? ''),
            blocked_reason: status === 'blocked' ? values.blocked_reason : '',
            expected_updated_at: order.updated_at,
        }));
        form.patch(`/work-orders/${order.id}`, {
            preserveScroll: true,
            onSuccess: () => protection.saved(() => setTarget(null)),
            onFinish: protection.finishSubmit,
        });
    };
    const choose = (status: string) => {
        form.clearErrors();

        if (status === 'in_progress') {
            setTarget(null);
            send(status);

            return;
        }

        if (status === 'completed') {
            form.setData('completion_notes', order.completion_notes ?? '');
        }

        setTarget(status);
    };

    if (!transitions.length) {
        return null;
    }

    return (
        <div className="grid gap-3">
            {protection.confirmation}
            <div className="flex flex-wrap gap-2">
                {main && (
                    <Button
                        disabled={form.processing}
                        onClick={() => choose(main)}
                    >
                        {order.status === 'blocked' && main === 'in_progress'
                            ? 'Reanudar'
                            : labels[main]}
                    </Button>
                )}
                {others.map((status) => (
                    <Button
                        key={status}
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => choose(status)}
                    >
                        {labels[status] ?? status}
                    </Button>
                ))}
            </div>
            {target && (
                <form
                    className="ops-schedule-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        send(target);
                    }}
                >
                    <h3>{labels[target] ?? target}</h3>
                    {target === 'completed' && (
                        <label className="ops-wide">
                            Notas de finalización
                            <textarea
                                required
                                value={form.data.completion_notes}
                                onChange={(event) =>
                                    form.setData(
                                        'completion_notes',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                    )}
                    {target === 'blocked' && (
                        <label className="ops-wide">
                            Motivo del bloqueo
                            <input
                                required
                                maxLength={1000}
                                value={form.data.blocked_reason}
                                onChange={(event) =>
                                    form.setData(
                                        'blocked_reason',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                    )}
                    <Button disabled={form.processing}>Confirmar</Button>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            protection.requestClose(() => {
                                form.resetAndClearErrors();
                                setTarget(null);
                            })
                        }
                    >
                        Volver
                    </Button>
                </form>
            )}
            {[...new Set(Object.values(form.errors))].map((error) => (
                <p role="alert" className="text-destructive" key={error}>
                    {error}
                </p>
            ))}
        </div>
    );
}

export function OrderDetailsForm({
    order,
    onClose,
}: {
    order: Order;
    onClose: () => void;
}) {
    const form = useForm({
        title: order.title,
        kind: order.kind,
        estimated_duration_minutes: String(
            order.estimated_duration_minutes ?? '',
        ),
        service_zone: order.service_zone ?? '',
        required_skills: (order.required_skills ?? []).join(', '),
        instructions: order.instructions ?? '',
    });
    const protection = useOperationsFormProtection(() => form);

    return (
        <>
            {protection.confirmation}
            <form
                className="ops-schedule-form"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (!protection.beginSubmit()) {
                        return;
                    }

                    form.patch(`/work-orders/${order.id}/details`, {
                        preserveScroll: true,
                        onSuccess: () => protection.saved(onClose),
                        onFinish: protection.finishSubmit,
                    });
                }}
            >
                <h3>Editar datos de la orden</h3>
                <label>
                    Título
                    <input
                        required
                        maxLength={255}
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                    />
                </label>
                <label>
                    Tipo
                    <select
                        value={form.data.kind}
                        onChange={(event) =>
                            form.setData('kind', event.target.value)
                        }
                    >
                        {Object.entries(kinds).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Duración prevista (minutos)
                    <input
                        type="number"
                        min="1"
                        max="1440"
                        value={form.data.estimated_duration_minutes}
                        onChange={(event) =>
                            form.setData(
                                'estimated_duration_minutes',
                                event.target.value,
                            )
                        }
                    />
                </label>
                <label>
                    Zona de servicio
                    <input
                        maxLength={100}
                        value={form.data.service_zone}
                        onChange={(event) =>
                            form.setData('service_zone', event.target.value)
                        }
                    />
                </label>
                <label>
                    Cualificaciones necesarias, separadas por comas
                    <input
                        value={form.data.required_skills}
                        onChange={(event) =>
                            form.setData('required_skills', event.target.value)
                        }
                    />
                </label>
                <label className="ops-wide">
                    Instrucciones
                    <textarea
                        value={form.data.instructions}
                        onChange={(event) =>
                            form.setData('instructions', event.target.value)
                        }
                    />
                </label>
                {Object.values(form.errors).map((error) => (
                    <p role="alert" key={error}>
                        {error}
                    </p>
                ))}
                <Button disabled={form.processing}>Guardar cambios</Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => protection.requestClose(onClose)}
                >
                    Cancelar
                </Button>
            </form>
        </>
    );
}
