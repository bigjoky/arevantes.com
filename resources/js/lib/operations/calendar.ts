import {
    addScheduleMinutes,
    businessDateTimeInput,
    scheduleInput,
} from '../business-time';

export const activityTypes: Record<string, string> = {
    task: 'Tarea',
    visit: 'Visita',
    reminder: 'Recordatorio',
    call: 'Llamada',
    email: 'Correo',
    meeting: 'Reunión',
};
export const activityStatuses: Record<string, string> = {
    pending: 'Pendiente',
    in_progress: 'En curso',
    blocked: 'Bloqueada',
    completed: 'Completada',
    cancelled: 'Cancelada',
};
export const priorities: Record<string, string> = {
    low: 'Baja',
    normal: 'Normal',
    high: 'Alta',
};

export type Proposal = { day?: string; userId?: number | null };
type Dated = {
    scheduled_start: string | null;
    scheduled_end: string | null;
    estimated_duration_minutes: number | null;
};

/** Dates to offer when an order is moved to a day: same time and same length, or 08:00 if it had none. */
export function proposedDates(order: Dated, day?: string) {
    const start = businessDateTimeInput(order.scheduled_start);
    const end = businessDateTimeInput(order.scheduled_end);

    if (!day || start.slice(0, 10) === day) {
        return { start, end };
    }

    const minutes =
        order.scheduled_start && order.scheduled_end
            ? (Date.parse(order.scheduled_end) -
                  Date.parse(order.scheduled_start)) /
              60000
            : (order.estimated_duration_minutes ?? 60);
    const moved = `${day}T${start.slice(11) || '08:00'}`;

    return {
        start: moved,
        end: businessDateTimeInput(
            addScheduleMinutes(
                scheduleInput(moved, order.scheduled_start),
                minutes,
            ),
        ),
    };
}

/** The end proposed for a start, by the usual length of the work. */
export function endAfter(start: string, minutes = 60): string {
    const end =
        start && businessDateTimeInput(addScheduleMinutes(start, minutes));

    // While a year is being typed there is no real date yet.
    return /^[1-9]\d{3}-/.test(end) ? end : '';
}

type Spanning = { startDay: string; endDay: string };

/** Everything that touches a day, so work of several days appears on each of them. */
export function onDay<T extends Spanning>(events: T[], day: string): T[] {
    return events.filter(
        (event) => event.startDay <= day && event.endDay >= day,
    );
}

/** One entry per event for lists: on its first visible day only. */
export function byFirstDay<T extends Spanning>(events: T[], days: string[]) {
    return days
        .map((day, index) => ({
            day,
            events: events.filter((event) =>
                index === 0
                    ? event.startDay <= day && event.endDay >= day
                    : event.startDay === day,
            ),
        }))
        .filter((group) => group.events.length > 0);
}
