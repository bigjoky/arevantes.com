import { useForm } from '@inertiajs/react';
import type { Order } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import {
    addScheduleMinutes,
    businessDateTimeInput,
    scheduleInput,
} from '@/lib/business-time';

/** Moves the selected orders to one day, keeping each one's time, duration and technician. */
export function BulkReschedule({
    orders,
    onClose,
}: {
    orders: Order[];
    onClose: () => void;
}) {
    const form = useForm({ date: '', reason: '', confirm_warnings: false });
    const protection = useOperationsFormProtection(() => form);
    const errors = form.errors as Record<string, string>;
    const warnings = errors.schedule_warnings;
    const items = (day: string) =>
        orders.map((order, index) => {
            const start = scheduleInput(
                order.scheduled_start
                    ? `${day}T${businessDateTimeInput(order.scheduled_start).slice(11, 16)}`
                    : addScheduleMinutes(`${day}T08:00`, index * 60),
                order.scheduled_start,
            );
            const minutes =
                order.scheduled_start && order.scheduled_end
                    ? (Date.parse(order.scheduled_end) -
                          Date.parse(order.scheduled_start)) /
                      60000
                    : (order.estimated_duration_minutes ?? 60);

            return {
                work_order_id: order.id,
                assigned_user_id: order.assigned_user_id,
                scheduled_start: start,
                scheduled_end: addScheduleMinutes(start, minutes),
            };
        });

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
                        reason: values.reason,
                        confirm_warnings: values.confirm_warnings,
                        items: items(values.date),
                    }));
                    form.patch('/work-orders/bulk-reschedule', {
                        preserveScroll: true,
                        onSuccess: () => protection.saved(onClose),
                        onFinish: protection.finishSubmit,
                    });
                }}
            >
                <h3>Órdenes que se reprograman: {orders.length}</h3>
                <p className="ops-hint">
                    {orders.map((order) => order.number).join(', ')}. Cada orden
                    conserva su hora, su duración y su técnico.
                </p>
                <label>
                    Nuevo día
                    <input
                        required
                        type="date"
                        value={form.data.date}
                        onChange={(event) =>
                            form.setData((values) => ({
                                ...values,
                                date: event.target.value,
                                confirm_warnings: false,
                            }))
                        }
                    />
                </label>
                <label className="ops-wide">
                    Motivo
                    <input
                        required
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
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
                            />
                            Reprogramar de todos modos. El motivo quedará en el
                            historial.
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
                <Button disabled={form.processing || !orders.length}>
                    Reprogramar
                </Button>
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
