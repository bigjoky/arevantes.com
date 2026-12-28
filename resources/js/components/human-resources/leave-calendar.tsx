import '@/../css/leave-calendar.css';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    bridges,
    countDays,
    isWeekend,
    monthDays,
    weekday,
} from '@/lib/leave-calendar';
import type { CalendarHoliday, HolidayScope } from '@/lib/leave-calendar';

export type LeaveCalendarData = {
    year: number;
    years: number[];
    town: {
        code: string;
        name: string;
        province: string | null;
        region: string | null;
        source: 'contract' | 'center' | 'main';
    } | null;
    holidays: CalendarHoliday[];
    unconfirmed: CalendarHoliday[];
    local_known: boolean;
    leave: {
        start_date: string;
        end_date: string;
        status: string;
        type?: string;
    }[];
    vacation: {
        day_count_method: string;
        limited: boolean;
        entitlement: number;
        accrued: number;
        carryover: number;
        adjustment: number;
        used: number;
        pending: number;
        requestable: number;
    } | null;
};

const scopes: Record<HolidayScope, string> = {
    national: 'Nacional',
    regional: 'Autonómico',
    local: 'Local',
    company: 'De la empresa',
};
const sources = {
    contract: 'municipio de contratación',
    center: 'municipio del centro de trabajo',
    main: 'municipio del almacén principal',
};
const format = (date: string, options: Intl.DateTimeFormatOptions) =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString('es-ES', {
        timeZone: 'UTC',
        ...options,
    });
const long = (date: string) =>
    format(date, { weekday: 'long', day: 'numeric', month: 'long' });
const short = (date: string) =>
    format(date, { weekday: 'short', day: 'numeric', month: 'short' });
const decimal = (value: number) =>
    value.toLocaleString('es-ES', { maximumFractionDigits: 2 });
const days = (value: number) =>
    `${decimal(value)} ${value === 1 ? 'día' : 'días'}`;

/** The year of a person: their holidays, their leave and how many days a period would take. */
export function LeaveCalendar({
    calendar,
    onYear,
    action,
}: {
    calendar: LeaveCalendarData;
    onYear: (year: number) => void;
    action?: (period: { start: string; end: string }) => ReactNode;
}) {
    const { year, holidays, unconfirmed, town, vacation } = calendar;
    const [period, setPeriod] = useState({ year, start: '', end: '' });
    // Only the holidays of the year on screen are known, so a period never outlives it.
    const { start, end } =
        period.year === year ? period : { start: '', end: '' };
    const byDate = new Map(holidays.map((day) => [day.date, day]));
    const doubtful = new Map(unconfirmed.map((day) => [day.date, day]));
    const off = new Set(byDate.keys());
    const method = vacation?.day_count_method ?? 'working_days';
    const last = end || start;
    const taken = start ? countDays(start, last, method, off) : 0;
    const left = vacation ? vacation.requestable - taken : 0;
    const overlaps = calendar.leave.some(
        (leave) => start && leave.start_date <= last && leave.end_date >= start,
    );
    const doubts = unconfirmed.filter(
        ({ date }) =>
            start && date >= start && date <= last && !isWeekend(date),
    );
    const longWeekends = bridges(year, holidays);

    const choose = (from: string, to: string) =>
        setPeriod(
            to && to < from
                ? { year, start: to, end: from }
                : { year, start: from, end: to },
        );
    const pick = (date: string) =>
        start && !end ? choose(start, date) : choose(date, '');

    return (
        <div className="leave-calendar">
            <div className="leave-calendar-head">
                <p>
                    {town ? (
                        <>
                            <strong>
                                {[
                                    town.name,
                                    town.province !== town.name &&
                                        town.province,
                                    town.region,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </strong>
                            <small>Festivos del {sources[town.source]}</small>
                        </>
                    ) : (
                        <strong>Municipio sin definir</strong>
                    )}
                </p>
                <div role="group" aria-label="Año" className="leave-years">
                    {calendar.years.map((item) => (
                        <button
                            key={item}
                            type="button"
                            aria-pressed={item === year}
                            onClick={() => onYear(item)}
                        >
                            {item}
                        </button>
                    ))}
                </div>
            </div>

            {(!town || !calendar.local_known) && (
                <p className="leave-notice" role="status">
                    {town
                        ? `No constan los festivos locales de ${town.name} en ${year}. El recuento puede tener algún día de más.`
                        : 'Sin municipio solo cuentan los festivos comunes. Administración puede indicarlo en la ficha laboral.'}
                </p>
            )}

            <div className="leave-planner">
                <label>
                    Desde
                    <input
                        type="date"
                        min={`${year}-01-01`}
                        max={`${year}-12-31`}
                        value={start}
                        onChange={(event) => choose(event.target.value, end)}
                    />
                </label>
                <label>
                    Hasta
                    <input
                        type="date"
                        min={start || `${year}-01-01`}
                        max={`${year}-12-31`}
                        value={last}
                        disabled={!start}
                        onChange={(event) => choose(start, event.target.value)}
                    />
                </label>
                <div className="leave-result" aria-live="polite">
                    {start ? (
                        <>
                            <strong>
                                {days(taken)}{' '}
                                {method === 'calendar_days'
                                    ? taken === 1
                                        ? 'natural'
                                        : 'naturales'
                                    : taken === 1
                                      ? 'laborable'
                                      : 'laborables'}
                            </strong>
                            <span>
                                {short(start)}
                                {last !== start && ` — ${short(last)}`}
                            </span>
                        </>
                    ) : (
                        <span>
                            Pulsa el primer y el último día en el calendario
                            para saber cuántos días gastas.
                        </span>
                    )}
                </div>
                {vacation?.limited && (
                    <div className="leave-result">
                        <strong className={left < 0 ? 'leave-over' : undefined}>
                            {left < 0
                                ? `Faltan ${days(-left)}`
                                : start
                                  ? `Te ${left === 1 ? 'quedaría' : 'quedarían'} ${days(left)}`
                                  : `${days(left)} ${left === 1 ? 'disponible' : 'disponibles'}`}
                        </strong>
                        <span>
                            {decimal(vacation.used)} aprobados ·{' '}
                            {decimal(vacation.pending)} pendientes · saldo de{' '}
                            {year}
                        </span>
                    </div>
                )}
                {start && (
                    <div className="leave-actions">
                        {action?.({ start, end: last })}
                        <button type="button" onClick={() => choose('', '')}>
                            Borrar
                        </button>
                    </div>
                )}
            </div>
            {!vacation && (
                <p className="leave-notice" role="status">
                    No hay una política de vacaciones activa: se cuentan días
                    laborables, sin saldo.
                </p>
            )}
            {overlaps && (
                <p className="leave-notice" role="status">
                    Ese periodo coincide con una ausencia ya registrada.
                </p>
            )}
            {doubts.length > 0 && (
                <p className="leave-notice" role="status">
                    {doubts.map(({ name }) => name).join(', ')}: publicado, pero
                    la empresa aún no lo ha confirmado. Cuenta como laborable.
                </p>
            )}

            <ul className="leave-legend" aria-label="Leyenda">
                {(Object.keys(scopes) as HolidayScope[])
                    .filter(
                        (scope) =>
                            scope !== 'company' ||
                            holidays.some((day) => day.scope === scope),
                    )
                    .map((scope) => (
                        <li key={scope}>
                            <i data-scope={scope} />
                            {scopes[scope]}
                        </li>
                    ))}
                {unconfirmed.length > 0 && (
                    <li>
                        <i data-doubtful />
                        Sin confirmar
                    </li>
                )}
                <li>
                    <i data-leave="approved" />
                    Ausencia aprobada
                </li>
                <li>
                    <i data-leave="pending" />
                    Ausencia pendiente
                </li>
            </ul>

            <div className="leave-months">
                {Array.from({ length: 12 }, (_, month) => {
                    const dates = monthDays(year, month);

                    return (
                        <section key={month}>
                            <h3>
                                {format(dates[0], { month: 'long' })}
                                <small>
                                    {countDays(
                                        dates[0],
                                        dates[dates.length - 1],
                                        'working_days',
                                        off,
                                    )}{' '}
                                    laborables
                                </small>
                            </h3>
                            <div className="leave-grid">
                                {['L', 'M', 'X', 'J', 'V', 'S', 'D'].map(
                                    (letter) => (
                                        <abbr key={letter} aria-hidden="true">
                                            {letter}
                                        </abbr>
                                    ),
                                )}
                                {dates.map((date, index) => {
                                    const holiday = byDate.get(date);
                                    const doubt = doubtful.get(date);
                                    const leave = calendar.leave.find(
                                        (item) =>
                                            item.start_date <= date &&
                                            item.end_date >= date,
                                    );
                                    const text = [
                                        long(date),
                                        holiday &&
                                            `${holiday.name} (${scopes[holiday.scope].toLowerCase()})`,
                                        doubt &&
                                            `${doubt.name} (sin confirmar)`,
                                        leave &&
                                            (leave.status === 'approved'
                                                ? 'ausencia aprobada'
                                                : 'ausencia pendiente'),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ');

                                    return (
                                        <button
                                            key={date}
                                            type="button"
                                            // The two date fields do the same from the keyboard.
                                            tabIndex={-1}
                                            title={text}
                                            aria-label={text}
                                            aria-pressed={
                                                start !== '' &&
                                                date >= start &&
                                                date <= last
                                            }
                                            data-weekend={
                                                isWeekend(date) || undefined
                                            }
                                            data-scope={holiday?.scope}
                                            data-doubtful={
                                                doubt ? true : undefined
                                            }
                                            data-leave={leave?.status}
                                            style={
                                                index === 0
                                                    ? {
                                                          gridColumnStart:
                                                              weekday(date) + 1,
                                                      }
                                                    : undefined
                                            }
                                            onClick={() => pick(date)}
                                        >
                                            {index + 1}
                                        </button>
                                    );
                                })}
                            </div>
                        </section>
                    );
                })}
            </div>

            <div className="leave-lists">
                <section>
                    <h3>Festivos de {year}</h3>
                    <ul>
                        {[...holidays, ...unconfirmed]
                            .sort((a, b) => a.date.localeCompare(b.date))
                            .map((day) => (
                                <li key={day.date}>
                                    <i
                                        data-scope={
                                            doubtful.has(day.date)
                                                ? undefined
                                                : day.scope
                                        }
                                        data-doubtful={
                                            doubtful.has(day.date) || undefined
                                        }
                                    />
                                    <span>{short(day.date)}</span>
                                    <span>
                                        {day.name}
                                        {doubtful.has(day.date) &&
                                            ' (sin confirmar)'}
                                    </span>
                                </li>
                            ))}
                    </ul>
                </section>
                <section>
                    <h3>Puentes con un solo día</h3>
                    {longWeekends.length > 0 ? (
                        <ul>
                            {longWeekends.map((bridge) => (
                                <li key={bridge.take}>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            choose(bridge.start, bridge.end)
                                        }
                                    >
                                        Libra el {short(bridge.take)} ·{' '}
                                        {bridge.days} días seguidos
                                        <small>{bridge.name}</small>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>Este año no hay ninguno.</p>
                    )}
                </section>
            </div>
            <p className="leave-source">
                Nacionales y autonómicos: BOE. Locales:{' '}
                <a href="https://festivos.io" target="_blank" rel="noreferrer">
                    festivos.io
                </a>{' '}
                (CC BY 4.0). El recuento es orientativo; el definitivo se hace
                al enviar la solicitud.
            </p>
        </div>
    );
}
