/** Dates are always "YYYY-MM-DD" and are read in UTC, so no time zone can move them. */
export type HolidayScope = 'national' | 'regional' | 'local' | 'company';
export type CalendarHoliday = {
    date: string;
    name: string;
    scope: HolidayScope;
};

const DAY = 86_400_000;
const time = (date: string) => Date.parse(`${date}T00:00:00Z`);
const iso = (value: number) => new Date(value).toISOString().slice(0, 10);

export const addDays = (date: string, days: number) =>
    iso(time(date) + days * DAY);
/** Monday is 0. */
export const weekday = (date: string) =>
    (new Date(time(date)).getUTCDay() + 6) % 7;
export const isWeekend = (date: string) => weekday(date) > 4;

export function monthDays(year: number, month: number): string[] {
    const first = Date.UTC(year, month, 1);
    const count = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();

    return Array.from({ length: count }, (_, day) => iso(first + day * DAY));
}

export function range(from: string, to: string): string[] {
    const [start, end] = from <= to ? [from, to] : [to, from];

    return Array.from(
        { length: (time(end) - time(start)) / DAY + 1 },
        (_, day) => addDays(start, day),
    );
}

/** The same rule as LeaveDayCalculator: calendar days, or Monday to Friday without holidays. */
export const countDays = (
    from: string,
    to: string,
    method: string,
    holidays: ReadonlySet<string>,
) =>
    range(from, to).filter(
        (date) =>
            method === 'calendar_days' ||
            (!isWeekend(date) && !holidays.has(date)),
    ).length;

export type Bridge = {
    start: string;
    end: string;
    days: number;
    take: string;
    name: string;
};

/** A single working day between days off: taking it gives a longer break. */
export function bridges(year: number, holidays: CalendarHoliday[]): Bridge[] {
    const names = new Map(holidays.map(({ date, name }) => [date, name]));
    const off = (date: string) => isWeekend(date) || names.has(date);

    return range(`${year}-01-01`, `${year}-12-31`).flatMap((take) => {
        let start = take;
        let end = take;

        if (off(take)) {
            return [];
        }

        while (off(addDays(start, -1))) {
            start = addDays(start, -1);
        }

        while (off(addDays(end, 1))) {
            end = addDays(end, 1);
        }

        if (start === take || end === take) {
            return [];
        }

        const name = range(start, end)
            .filter((date) => !isWeekend(date) && names.has(date))
            .map((date) => names.get(date))
            .join(' · ');

        return name
            ? [{ start, end, days: range(start, end).length, take, name }]
            : [];
    });
}
