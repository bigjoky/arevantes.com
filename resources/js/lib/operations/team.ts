export type Slot = { start: string; end: string };
/** Shifts by day, from Monday («1») to Sunday («7»). */
export type Week = Record<string, Slot[]>;

export const weekdays = [
    'Lunes',
    'Martes',
    'Miércoles',
    'Jueves',
    'Viernes',
    'Sábado',
    'Domingo',
];
export const maxSlots = 4;
export const usualShift: Slot = { start: '08:00', end: '16:00' };

/** The server keeps the end of the day as 24:00; a time field can only show it as 00:00. */
export const endToInput = (end: string) => (end === '24:00' ? '00:00' : end);
export const inputToEnd = (end: string) => (end === '00:00' ? '24:00' : end);

export function fullWeek(schedule: Week | null | undefined): Week {
    return Object.fromEntries(
        weekdays.map((_, index) => [
            String(index + 1),
            (schedule?.[String(index + 1)] ?? []).map((slot) => ({ ...slot })),
        ]),
    );
}

/** The same shifts on several days; the other days keep theirs. */
export function applyShifts(week: Week, days: string[], slots: Slot[]): Week {
    return {
        ...week,
        ...Object.fromEntries(
            days.map((day) => [day, slots.map((slot) => ({ ...slot }))]),
        ),
    };
}

const filled = (slots: Slot[]) =>
    slots.filter((slot) => slot.start || slot.end);

/** Days whose shifts are incomplete, inverted or overlapping. */
export function wrongDays(week: Week): string[] {
    return Object.keys(week).filter((day) => {
        const slots = filled(week[day]);

        return slots.some(
            (slot, index) =>
                !slot.start ||
                !slot.end ||
                slot.start >= slot.end ||
                (index > 0 && slot.start < slots[index - 1].end),
        );
    });
}

/** What is saved: no shift at all means «not configured», not «never works». */
export function savedWeek(week: Week): Week | null {
    const days = Object.entries(week).map(
        ([day, slots]) => [day, filled(slots)] as const,
    );

    return days.some(([, slots]) => slots.length > 0)
        ? Object.fromEntries(days)
        : null;
}

/** Consecutive days with the same shifts, to read a week in one line. */
export function weekSummary(
    schedule: Week | null | undefined,
): { from: number; to: number; shifts: string }[] {
    const groups: { from: number; to: number; shifts: string }[] = [];

    weekdays.forEach((_, index) => {
        const shifts = filled(schedule?.[String(index + 1)] ?? [])
            .map((slot) => `${slot.start}–${slot.end}`)
            .join(', ');
        const last = groups.at(-1);

        if (!shifts) {
            return;
        }

        if (last && last.to === index - 1 && last.shifts === shifts) {
            last.to = index;
        } else {
            groups.push({ from: index, to: index, shifts });
        }
    });

    return groups;
}

export function duration(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return (
        [hours && `${hours} h`, rest && `${rest} min`]
            .filter(Boolean)
            .join(' ') || '0 min'
    );
}

/** An internal identifier nobody has to type, unique among the ones in use. */
export function keyFor(label: string, taken: string[]): string {
    const base =
        label
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 80) || 'item';
    let key = base;

    for (let n = 2; taken.includes(key); n++) {
        key = `${base}_${n}`;
    }

    return key;
}
