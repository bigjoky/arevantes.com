import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Card, Frame } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';

type Holiday = { date: string; name: string };
type Proposal = Holiday & {
    origin: 'boe' | 'national' | 'local';
    source: string | null;
    url: string | null;
};
type Year = {
    year: number;
    holidays: (Holiday & { id: number })[];
    boe: { url: string | null; readable: boolean } | null;
    local: boolean;
    proposed: Proposal[];
};
type Place = {
    code: string;
    name: string;
    province_id: number | null;
    region: string;
};
type Option = { id: number; name: string; code: string };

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
    municipality,
    suggested,
}: {
    years: Year[];
    currentYear: number;
    canManage: boolean;
    municipality: Place | null;
    suggested: Place | null;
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
                <Card title="Festivos publicados">
                    <PublishedForm
                        key={municipality?.code}
                        municipality={municipality}
                        suggested={suggested}
                    />
                </Card>
            )}
            {canManage && (
                <Card title="Añadir un festivo a mano">
                    <HolidayForm />
                </Card>
            )}
            <Card title="Festivos por año">
                {years.map(({ year, holidays, boe, local, proposed }) => (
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
                            municipality &&
                            year >= currentYear &&
                            !boe && (
                                <p className="ops-hint">
                                    El BOE todavía no tiene la lista de {year}.
                                    Suele publicarla en octubre del año
                                    anterior.
                                </p>
                            )}
                        {canManage &&
                            municipality &&
                            !local &&
                            proposed.length + holidays.length > 0 && (
                                <p className="ops-hint">
                                    No hay festivos locales publicados de{' '}
                                    {municipality.name} para {year}. Añádelos a
                                    mano.
                                </p>
                            )}
                        {canManage && proposed.length > 0 && (
                            <ProposedForm
                                key={proposed.map((d) => d.date).join()}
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
    const form = useForm({ year, dates: proposed.map(({ date }) => date) });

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
                {proposed.map(({ date, name, origin, source, url }) => (
                    <li key={date}>
                        <label>
                            <input
                                type="checkbox"
                                checked={form.data.dates.includes(date)}
                                onChange={(event) =>
                                    form.setData(
                                        'dates',
                                        event.target.checked
                                            ? [...form.data.dates, date]
                                            : form.data.dates.filter(
                                                  (other) => other !== date,
                                              ),
                                    )
                                }
                            />
                            <span>{day(date)}</span>
                            <strong>{name}</strong>
                        </label>
                        <small>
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
                ))}
            </ul>
            {Object.values(form.errors).map((error) => (
                <p role="alert" key={error}>
                    {error}
                </p>
            ))}
            <Button disabled={form.processing || form.data.dates.length === 0}>
                Añadir los marcados ({form.data.dates.length})
            </Button>
        </form>
    );
}

async function options(path: string): Promise<Option[]> {
    const response = await fetch(`/api/locations/${path}`, {
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return response.json();
}

/** The town decides the regional and local holidays; the sources are read on request. */
function PublishedForm({
    municipality,
    suggested,
}: {
    municipality: Place | null;
    suggested: Place | null;
}) {
    const initial = municipality ?? suggested;
    const [editing, setEditing] = useState(!municipality);
    const [province, setProvince] = useState(
        String(initial?.province_id ?? ''),
    );
    const [provinces, setProvinces] = useState<Option[]>([]);
    const [towns, setTowns] = useState<Option[]>([]);
    const [failed, setFailed] = useState(false);
    const form = useForm({ municipality: initial?.code ?? '' });

    useEffect(() => {
        if (editing) {
            options('provinces')
                .then(setProvinces)
                .catch(() => setFailed(true));
        }
    }, [editing]);
    useEffect(() => {
        let current = true;

        if (editing && province) {
            options(`municipalities?province_id=${province}`)
                .then((found) => current && setTowns(found))
                .catch(() => current && setFailed(true));
        }

        return () => {
            current = false;
        };
    }, [editing, province]);

    return (
        <form
            className="ops-crew-outsider"
            onSubmit={(event) => {
                event.preventDefault();

                if (editing) {
                    form.put('/operations/holidays/municipality', {
                        preserveScroll: true,
                        onSuccess: () => setEditing(false),
                    });
                } else {
                    form.post('/operations/holidays/refresh', {
                        preserveScroll: true,
                    });
                }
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
            {editing ? (
                <>
                    <label>
                        <span>Provincia</span>
                        <select
                            required
                            value={province}
                            onChange={(event) => {
                                setProvince(event.target.value);
                                setTowns([]);
                                form.setData('municipality', '');
                            }}
                        >
                            <option value="">Elige</option>
                            {provinces.map(({ id, name }) => (
                                <option key={id} value={id}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        <span>Municipio</span>
                        <select
                            required
                            value={form.data.municipality}
                            onChange={(event) =>
                                form.setData('municipality', event.target.value)
                            }
                        >
                            <option value="">Elige</option>
                            {towns.map(({ id, code, name }) => (
                                <option key={id} value={code}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    </label>
                </>
            ) : (
                <strong>
                    {municipality?.name} · {municipality?.region}
                </strong>
            )}
            <Button disabled={form.processing}>
                {form.processing
                    ? 'Buscando…'
                    : editing
                      ? 'Guardar y buscar'
                      : 'Buscar festivos publicados'}
            </Button>
            {!editing && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setEditing(true)}
                >
                    Cambiar municipio
                </Button>
            )}
            {municipality && editing && (
                <p>
                    Al cambiar de municipio, los festivos ya añadidos se quedan.
                    Quita abajo los que no correspondan.
                </p>
            )}
            {failed && (
                <p role="alert">
                    No se han podido cargar los municipios. Recarga la página.
                </p>
            )}
            {Object.values(form.errors).map((error) => (
                <p role="alert" key={error}>
                    {error}
                </p>
            ))}
        </form>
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
