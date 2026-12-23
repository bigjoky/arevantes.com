import { Copy, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import {
    applyShifts,
    endToInput,
    inputToEnd,
    maxSlots,
    usualShift,
    weekdays,
    wrongDays,
} from '@/lib/operations/team';
import type { Slot, Week } from '@/lib/operations/team';

const workingDays = ['1', '2', '3', '4', '5'];

function Shifts({
    name,
    slots,
    onChange,
}: {
    name: string;
    slots: Slot[];
    onChange: (slots: Slot[]) => void;
}) {
    const { locale } = useLocale();
    const label = (slot: number, field: string) =>
        [
            translate(name, locale),
            `${translate('Turno', locale)} ${slot + 1}`,
            translate(field, locale),
        ].join(' · ');
    const change = (index: number, values: Partial<Slot>) =>
        onChange(
            slots.map((slot, position) =>
                position === index ? { ...slot, ...values } : slot,
            ),
        );

    return (
        <div className="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2">
            {slots.map((slot, index) => (
                <div className="flex items-center gap-1.5" key={index}>
                    <Input
                        className="w-28"
                        type="time"
                        aria-label={label(index, 'Hora de inicio')}
                        value={slot.start}
                        onChange={(event) =>
                            change(index, { start: event.target.value })
                        }
                    />
                    <span aria-hidden>–</span>
                    <Input
                        className="w-28"
                        type="time"
                        aria-label={label(index, 'Hora de fin')}
                        value={endToInput(slot.end)}
                        onChange={(event) =>
                            change(index, {
                                end: inputToEnd(event.target.value),
                            })
                        }
                    />
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={label(index, 'Quitar turno')}
                        onClick={() =>
                            onChange(
                                slots.filter(
                                    (_, position) => position !== index,
                                ),
                            )
                        }
                    >
                        <X />
                    </Button>
                </div>
            ))}
            {slots.length < maxSlots && (
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() =>
                        onChange([
                            ...slots,
                            slots.length ? { start: '', end: '' } : usualShift,
                        ])
                    }
                >
                    <Plus /> <span>Añadir turno</span>
                </Button>
            )}
        </div>
    );
}

/** One schedule for several days at once, and each day apart when it differs. */
export function WeekEditor({
    week,
    onChange,
}: {
    week: Week;
    onChange: (week: Week) => void;
}) {
    const { locale } = useLocale();
    const [days, setDays] = useState(workingDays);
    const [shifts, setShifts] = useState<Slot[]>(() => {
        const first = Object.values(week).find((slots) => slots.length > 0);

        return (first ?? [usualShift]).map((slot) => ({ ...slot }));
    });
    const wrong = wrongDays(week);
    const usualWrong = shifts.length === 0 || wrongDays({ shifts }).length > 0;
    const configured = Object.values(week).some((slots) => slots.length > 0);

    return (
        <fieldset className="grid min-w-0 gap-4">
            <legend className="mb-2 text-sm font-semibold">
                Horario semanal
            </legend>
            <div className="grid gap-3 rounded-lg border bg-muted/20 p-3">
                <p className="text-sm font-medium">Mismo horario varios días</p>
                <div className="flex flex-wrap gap-x-4 gap-y-2">
                    {weekdays.map((day, index) => {
                        const key = String(index + 1);

                        return (
                            <label
                                key={day}
                                className="flex items-center gap-1.5 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    className="size-4 accent-primary"
                                    checked={days.includes(key)}
                                    onChange={(event) =>
                                        setDays(
                                            event.target.checked
                                                ? [...days, key]
                                                : days.filter(
                                                      (item) => item !== key,
                                                  ),
                                        )
                                    }
                                />
                                <span>{day}</span>
                            </label>
                        );
                    })}
                </div>
                <Shifts
                    name="Horario habitual"
                    slots={shifts}
                    onChange={setShifts}
                />
                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={usualWrong || days.length === 0}
                        onClick={() =>
                            onChange(applyShifts(week, days, shifts))
                        }
                    >
                        Aplicar a los días marcados
                    </Button>
                    <span className="text-sm text-muted-foreground">
                        Los demás días no cambian.
                    </span>
                </div>
            </div>
            {!configured && (
                <p className="text-sm text-muted-foreground">
                    Sin horario configurado no se puede confirmar si esta
                    persona está disponible.
                </p>
            )}
            <div className="divide-y rounded-lg border">
                {weekdays.map((day, index) => {
                    const key = String(index + 1);

                    return (
                        <div
                            key={day}
                            className="flex flex-wrap items-center gap-x-4 gap-y-2 p-3"
                        >
                            <span className="w-20 text-sm font-medium">
                                {day}
                            </span>
                            {configured && week[key].length === 0 && (
                                <span className="text-sm text-muted-foreground">
                                    No trabaja
                                </span>
                            )}
                            <Shifts
                                name={day}
                                slots={week[key]}
                                onChange={(slots) =>
                                    onChange({ ...week, [key]: slots })
                                }
                            />
                            {week[key].length > 0 && !wrong.includes(key) && (
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="ml-auto"
                                    title={translate(
                                        'Copiar a todos los días',
                                        locale,
                                    )}
                                    aria-label={[day, 'Copiar a todos los días']
                                        .map((part) => translate(part, locale))
                                        .join(' · ')}
                                    onClick={() =>
                                        onChange(
                                            applyShifts(
                                                week,
                                                Object.keys(week),
                                                week[key],
                                            ),
                                        )
                                    }
                                >
                                    <Copy />
                                </Button>
                            )}
                            {wrong.includes(key) && (
                                <p
                                    role="alert"
                                    className="w-full text-sm text-destructive"
                                >
                                    Revisa los turnos: completos, en orden y sin
                                    solaparse.
                                </p>
                            )}
                        </div>
                    );
                })}
            </div>
        </fieldset>
    );
}
