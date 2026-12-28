import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Card, Frame } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';

type Holiday = { date: string; name: string };
type Proposal = Holiday & {
    key: string;
    town: { code: string; name: string } | null;
    origin: 'boe' | 'national' | 'local';
    source: string | null;
    url: string | null;
};
type Year = {
    year: number;
    holidays: (Holiday & { id: number; town: string | null })[];
    boe: { url: string | null; readable: boolean } | null;
    missing: string[];
    proposed: Proposal[];
};
type Town = {
    code: string;
    name: string;
    region: string;
    centers: string[];
    people: number;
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
    towns,
    unlocated,
}: {
    years: Year[];
    currentYear: number;
    canManage: boolean;
    towns: Town[];
    unlocated: string[];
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
            description="Días en los que no se trabaja. Cuentan al planificar trabajos, en los días de vacaciones y en los plazos de los trámites municipales. Los locales solo cuentan en su municipio."
        >
            {canManage && (
                <Card title="Festivos publicados">
                    <PublishedForm towns={towns} unlocated={unlocated} />
                </Card>
            )}
            {canManage && (
                <Card title="Añadir un festivo a mano">
                    <HolidayForm towns={towns} />
                </Card>
            )}
            <Card title="Festivos por año">
                {years.map(({ year, holidays, boe, missing, proposed }) => (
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
                                    {holiday.town && (
                                        <small>Solo {holiday.town}</small>
                                    )}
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
                        {canManage && boe && !boe.readable && (
                            <p className="ops-hint">
                                El BOE ha publicado la lista de {year}, pero el
                                programa no puede leerla.{' '}
                                {boe.url && (
                                    <a
                                        href={boe.url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        Ábrela en el BOE
                                    </a>
                                )}{' '}
                                y añade a mano los que falten.
                            </p>
                        )}
                        {canManage &&
                            towns.length > 0 &&
                            year >= currentYear &&
                            !boe && (
                                <p className="ops-hint">
                                    El BOE todavía no tiene la lista de {year}.
                                    Suele publicarla en octubre del año
                                    anterior.
                                </p>
                            )}
                        {canManage &&
                            missing.length > 0 &&
                            proposed.length + holidays.length > 0 && (
                                <p className="ops-hint">
                                    No hay festivos locales publicados de{' '}
                                    {missing.join(' ni de ')} para {year}.
                                    Añádelos a mano.
                                </p>
                            )}
                        {canManage && proposed.length > 0 && (
                            <ProposedForm
                                key={proposed.map((d) => d.key).join()}
                                year={year}
                                proposed={proposed}
                            />
                        )}
                    </details>
                ))}
            </Card>
        </Frame>
    );
}

const origins = {
    boe: 'BOE',
    national: 'Común a toda España',
    local: 'Local, por confirmar',
};

/** The published days that are missing, to be ticked and accepted. */
function ProposedForm({
    year,
    proposed,
}: {
    year: number;
    proposed: Proposal[];
}) {
    const form = useForm({ year, days: proposed.map(({ key }) => key) });

    return (
        <form
            className="ops-holidays-missing"
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/operations/holidays/proposed', {
                    preserveScroll: true,
                });
            }}
        >
            <p>Propuestos, sin añadir:</p>
            <ul className="ops-holidays">
                {proposed.map(
                    ({ key, date, name, town, origin, source, url }) => (
                        <li key={key}>
                            <label>
                                <input
                                    type="checkbox"
                                    checked={form.data.days.includes(key)}
                                    onChange={(event) =>
                                        form.setData(
                                            'days',
                                            event.target.checked
                                                ? [...form.data.days, key]
                                                : form.data.days.filter(
                                                      (other) => other !== key,
                                                  ),
                                        )
                                    }
                                />
                                <span>{day(date)}</span>
                                <strong>{name}</strong>
                            </label>
                            <small>
                                {town && `Solo ${town.name} · `}
                                {url ? (
                                    <a
                                        href={url}
                                        target="_blank"
                                        rel="noreferrer"
                                        title={source ?? undefined}
                                    >
                                        {origins[origin]}
                                    </a>
                                ) : (
                                    origins[origin]
                                )}
                            </small>
                        </li>
                    ),
                )}
            </ul>
            {Object.values(form.errors).map((error) => (
                <p role="alert" key={error}>
                    {error}
                </p>
            ))}
            <Button disabled={form.processing || form.data.days.length === 0}>
                Añadir los marcados ({form.data.days.length})
            </Button>
        </form>
    );
}

/** The towns come from the warehouses and from where people are hired; the sources are read on request. */
function PublishedForm({
    towns,
    unlocated,
}: {
    towns: Town[];
    unlocated: string[];
}) {
    const form = useForm({});

    return (
        <form
            className="ops-crew-outsider"
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/operations/holidays/refresh', {
                    preserveScroll: true,
                });
            }}
        >
            <p>
                Los nacionales y autonómicos salen del BOE. Los locales, de{' '}
                <a href="https://festivos.io" target="_blank" rel="noreferrer">
                    festivos.io
                </a>{' '}
                (CC BY 4.0), que no es una fuente oficial: confírmalos. Nada se
                añade hasta que lo aceptes abajo.
            </p>
            <p>
                Los municipios son los de tus almacenes activos y los de
                contratación de tu personal. Cada persona tiene los festivos del
                municipio de contratación de su ficha laboral; si no lo tiene,
                los de su centro de trabajo o los del almacén principal.
            </p>
            {towns.map(({ code, name, region, centers, people }) => (
                <strong key={code}>
                    {name} · {region}
                    {centers.length > 0 &&
                        centers.join() !== name &&
                        ` (${centers.join(', ')})`}
                    {people > 0 &&
                        ` · ${people} ${people === 1 ? 'persona contratada' : 'personas contratadas'}`}
                </strong>
            ))}
            {unlocated.length > 0 && (
                <p role="alert">
                    No se reconoce el municipio de {unlocated.join(', ')}.
                    Revisa la ciudad y el código postal del almacén.
                </p>
            )}
            <Button disabled={form.processing}>
                {form.processing ? 'Buscando…' : 'Buscar festivos publicados'}
            </Button>
        </form>
    );
}

function HolidayForm({ towns }: { towns: Town[] }) {
    const form = useForm({ date: '', name: '', town: '' });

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
            <label>
                <span>Dónde cuenta</span>
                <select
                    value={form.data.town}
                    onChange={(event) =>
                        form.setData('town', event.target.value)
                    }
                >
                    <option value="">En todas partes</option>
                    {towns.map(({ code, name }) => (
                        <option key={code} value={code}>
                            Solo {name}
                        </option>
                    ))}
                </select>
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
