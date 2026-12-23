import { useForm } from '@inertiajs/react';
import type { Order } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import { scheduleInput } from '@/lib/business-time';
import { proposedDates } from '@/lib/operations/calendar';
import type { Proposal } from '@/lib/operations/calendar';

/** Moves an order in time for people who cannot change its technician or vehicle. */
export function OrderDatesForm({
    order,
    onClose,
    proposal,
}: {
    order: Order;
    onClose: () => void;
    proposal?: Proposal;
}) {
    const dates = proposedDates(order, proposal?.day);
    const form = useForm({
        scheduled_start: dates.start,
        scheduled_end: dates.end,
        reschedule_reason: '',
        confirm_warnings: false,
        expected_updated_at: order.updated_at,
    });
    const protection = useOperationsFormProtection(() => form);
    const errors = form.errors as Record<string, string>;
    const warnings = errors.schedule_warnings;
    // Confirming a warning only counts for the dates that were checked.
    const setDate = (
        field: 'scheduled_start' | 'scheduled_end',
        value: string,
    ) =>
        form.setData((values) => ({
            ...values,
            [field]: value,
            confirm_warnings: false,
        }));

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

                    form.transform((values) => ({
                        ...values,
                        scheduled_start: scheduleInput(
                            values.scheduled_start,
                            order.scheduled_start,
                        ),
                        scheduled_end: scheduleInput(
                            values.scheduled_end,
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
                <h3>{order.number} · Reprogramar</h3>
                <p className="ops-hint">
                    La orden conserva su técnico y su vehículo. Solo
                    administración puede cambiarlos.
                </p>
                <label>
                    Inicio
                    <input
                        required
                        type="datetime-local"
                        value={form.data.scheduled_start}
                        onChange={(event) =>
                            setDate('scheduled_start', event.target.value)
                        }
                    />
                </label>
                <label>
                    Fin previsto
                    <input
                        required
                        type="datetime-local"
                        value={form.data.scheduled_end}
                        onChange={(event) =>
                            setDate('scheduled_end', event.target.value)
                        }
                    />
                </label>
                <label className="ops-wide">
                    Motivo
                    <input
                        required
                        value={form.data.reschedule_reason}
                        onChange={(event) =>
                            form.setData(
                                'reschedule_reason',
                                event.target.value,
                            )
                        }
                    />
                </label>
                {warnings && (
                    <div className="ops-warning" role="alert">
                        <span>{warnings}</span>
                        <label className="ops-check">
                            <input
                                type="checkbox"
                                checked={form.data.confirm_warnings}
                                onChange={(event) =>
                                    form.setData(
                                        'confirm_warnings',
                                        event.target.checked,
                                    )
                                }
                            />{' '}
                            Planificar igualmente. Quedará registrado con el
                            motivo indicado.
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
                <Button disabled={form.processing}>Reprogramar</Button>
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
