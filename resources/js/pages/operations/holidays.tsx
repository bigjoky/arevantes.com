import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Card, Frame } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';

type Holiday = { date: string; name: string };
type Year = {
    year: number;
    holidays: (Holiday & { id: number })[];
    missing: Holiday[];
};

const day = (date: string) =>
    new Date(`${date}T12:00:00Z`).toLocaleDateString('es-ES', {
        timeZone: 'UTC',
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });

/** The company's holidays, a block per year. */
export default function Holidays({
    years,
    currentYear,
    canManage,
}: {
    years: Year[];
    currentYear: number;
    canManage: boolean;
}) {
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    return (
        <Frame
            title="Festivos"
            description="Días en los que no se trabaja. Cuentan al planificar trabajos, en los días de vacaciones y en los plazos de los trámites municipales."
        >
            {canManage && (
                <Card title="Añadir un festivo">
                    <p className="ops-hint">
                        Añade aquí los autonómicos y los locales, y el día al
                        que se traslade un nacional que caiga en domingo.
                    </p>
                    <HolidayForm />
                </Card>
            )}
            <Card title="Festivos por año">
                {years.map(({ year, holidays, missing }) => (
                    <details
                        key={year}
                        className="ops-team"
                        open={year >= currentYear || undefined}
                    >
                        <summary>
                            <strong>{year}</strong>
                            <span>
                                {holidays.length === 0
                                    ? 'Sin festivos'
                                    : holidays.length === 1
                                      ? '1 festivo'
                                      : `${holidays.length} festivos`}
                            </span>
                        </summary>
                        <ul className="ops-holidays">
                            {holidays.map((holiday) => (
                                <li key={holiday.id}>
                                    <span>{day(holiday.date)}</span>
                                    <strong>{holiday.name}</strong>
                                    {canManage && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={busy}
                                            aria-label={`Quitar ${holiday.name}, ${day(holiday.date)} de ${year}`}
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        `¿Quitar ${holiday.name}, ${day(holiday.date)} de ${year}? Ese día volverá a contar como laborable.`,
                                                    )
                                                ) {
                                                    router.delete(
                                                        `/operations/holidays/${holiday.id}`,
                                                        options,
                                                    );
                                                }
                                            }}
                                        >
                                            Quitar
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {canManage && missing.length > 0 && (
                            <div className="ops-holidays-missing">
                                <p>
                                    Nacionales sin añadir:{' '}
                                    {missing
                                        .map(
                                            (holiday) =>
                                                `${holiday.name} (${day(holiday.date)})`,
                                        )
                                        .join(', ')}
                                    .
                                </p>
                                <Button
                                    type="button"
                                    disabled={busy}
                                    onClick={() =>
                                        router.post(
                                            '/operations/holidays/national',
                                            { year },
                                            options,
                                        )
                                    }
                                >
                                    Añadir los nacionales de {year}
                                </Button>
                            </div>
                        )}
                    </details>
                ))}
            </Card>
        </Frame>
    );
}

function HolidayForm() {
    const form = useForm({ date: '', name: '' });

    return (
        <form
            className="ops-crew-outsider"
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/operations/holidays', {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <label>
                <span>Día</span>
                <input
                    type="date"
                    required
                    value={form.data.date}
                    onChange={(event) =>
                        form.setData('date', event.target.value)
                    }
                />
            </label>
            <label>
                <span>Nombre</span>
                <input
                    required
                    maxLength={255}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
            </label>
            <Button disabled={form.processing}>Añadir</Button>
            {Object.values(form.errors).map((error) => (
                <p role="alert" key={error}>
                    {error}
                </p>
            ))}
        </form>
    );
}
