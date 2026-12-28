import { Form, router, useHttp } from '@inertiajs/react';
import { Calculator, MapPin, Plus, Trash2, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Fact, Field, Group, Note, Options } from './fields';
import { day, euros, number } from './format';

type Battery = {
    usable_kwh: number;
    power_kw: number;
    efficiency_percent: number;
    investment: number;
};
type Surface = { kwp: number; tilt: number; azimuth: number };
type Inputs = {
    latitude: number;
    longitude: number;
    zone: string;
    surfaces: Surface[];
    kwp: number;
    existing_kwp: number | null;
    inverter_kw: number | null;
    loss_percent: number;
    price_mode: string;
    prices: Record<string, number>;
    surplus_price: number;
    taxes_included: boolean;
    investment: number;
    maintenance: number;
    degradation_percent: number;
    horizon_years: number;
    battery: Battery | null;
};
export type Scenario = {
    grid_kwh: number;
    surplus_kwh: number;
    used_kwh: number;
    self_consumption_percent: number;
    coverage_percent: number;
    savings: number;
    savings_min: number;
    savings_max: number;
    investment: number;
    payback_years: number | null;
    net_benefit: number;
};
export type EnergyStudy = {
    id: number;
    inputs: Inputs;
    results: {
        demand_kwh: number;
        extension: boolean;
        current_surplus_kwh: number;
        current_cost: number;
        production: { kwh: number; min_kwh: number; max_kwh: number };
        weather_years: number[];
        scenarios: { solar: Scenario; battery?: Scenario };
        months: {
            month: number;
            demand_kwh: number;
            production_kwh: number;
            used_kwh: number;
            surplus_kwh: number;
        }[];
        from: string;
        to: string;
        filled_days: number;
        estimated_hours: number;
        self_consumption_unknown: boolean;
        solar_source: string;
    };
    created_at: string | null;
    creator: string | null;
    stale: boolean;
    approved: boolean;
    dossier: { code: string; status: string; visible: boolean } | null;
    quote: { id: number; number: string } | null;
};
export type StudyData = {
    blocker: string | null;
    extension: boolean;
    from: string | null;
    to: string | null;
    days: number;
    missing_days: number;
    periods: string[];
    latitude: number | null;
    longitude: number | null;
};
type Opportunity = { id: number; code: string; title: string };
type QuoteOption = { id: number; number: string };

const blockers: Record<string, string> = {
    no_curve:
        'Importa antes el consumo por horas. Solo con totales no se puede calcular el ahorro.',
    missing_days:
        'Faltan demasiados días de los últimos doce meses. Impórtalos para hacer el estudio.',
    no_exports:
        'Este suministro ya tiene autoconsumo y la curva importada no trae los excedentes. Importa un fichero que los incluya para estudiar la ampliación.',
};
const zones: Record<string, string> = {
    peninsula: 'Península',
    balearics: 'Illes Balears',
    canaries: 'Canarias',
    ceuta: 'Ceuta',
    melilla: 'Melilla',
};
const months = [
    'Enero',
    'Febrero',
    'Marzo',
    'Abril',
    'Mayo',
    'Junio',
    'Julio',
    'Agosto',
    'Septiembre',
    'Octubre',
    'Noviembre',
    'Diciembre',
];

function state(study: EnergyStudy): [string, 'default' | 'secondary'] {
    if (study.approved) {
        return ['Aprobado por ingeniería', 'default'];
    }

    switch (study.dossier?.status) {
        case undefined:
            return ['Orientativo, sin revisar', 'secondary'];
        case 'in_review':
            return ['En revisión técnica', 'secondary'];
        case 'draft':
            return ['Devuelto por ingeniería', 'secondary'];
        default:
            return ['Ingeniería cambió el cálculo', 'secondary'];
    }
}

export function EnergyStudies({
    base,
    info,
    studies,
    opportunities,
    quotes,
    opportunityId,
}: {
    base: string;
    info: StudyData;
    studies: EnergyStudy[];
    opportunities: Opportunity[];
    quotes: QuoteOption[];
    opportunityId?: number;
}) {
    return (
        <details className="rounded-md border p-3 text-sm">
            <summary className="cursor-pointer font-medium">
                <span>Estudio de ahorro</span> <span>({studies.length})</span>
            </summary>
            <div className="mt-3 space-y-3">
                {info.blocker ? (
                    <p className="text-muted-foreground">
                        {blockers[info.blocker]}
                    </p>
                ) : (
                    <StudyDialog
                        base={base}
                        info={info}
                        latest={studies[0]?.inputs}
                    />
                )}
                {studies.map((study) => (
                    <StudyCard
                        key={study.id}
                        url={`${base}/studies/${study.id}`}
                        study={study}
                        opportunities={opportunities}
                        quotes={quotes}
                        opportunityId={opportunityId}
                    />
                ))}
            </div>
        </details>
    );
}

function StudyCard({
    url,
    study,
    opportunities,
    quotes,
    opportunityId,
}: {
    url: string;
    study: EnergyStudy;
    opportunities: Opportunity[];
    quotes: QuoteOption[];
    opportunityId?: number;
}) {
    const { inputs, results } = study;
    const [label, variant] = state(study);

    return (
        <section className="space-y-4 rounded-md border p-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h5 className="font-semibold">
                        {results.extension && <span>Ampliación de </span>}
                        {number(inputs.kwp, 2)} kWp
                        {inputs.battery &&
                            ` + ${number(inputs.battery.usable_kwh, 2)} kWh`}
                    </h5>
                    <Note>
                        <span data-localize="off">
                            {day(study.created_at)}
                            {study.creator ? ` · ${study.creator}` : ''}
                        </span>
                    </Note>
                </div>
                <div className="flex items-center gap-2">
                    <Badge variant={variant}>{label}</Badge>
                    {!study.dossier && !study.quote && (
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Eliminar estudio"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        '¿Eliminar este estudio? No se puede deshacer.',
                                    )
                                ) {
                                    router.delete(url, {
                                        preserveScroll: true,
                                    });
                                }
                            }}
                        >
                            <Trash2 />
                        </Button>
                    )}
                </div>
            </div>
            <StudyWarnings study={study} />
            <ScenarioFigures
                scenarios={results.scenarios}
                horizon={inputs.horizon_years}
                extension={results.extension}
            />
            <Note>
                {inputs.taxes_included
                    ? 'Importes con impuestos incluidos.'
                    : 'Importes sin impuestos.'}{' '}
                Son estimaciones con precios constantes, no un ahorro
                garantizado.
            </Note>
            <StudyDetails study={study} />
            <StudyActions
                url={url}
                study={study}
                opportunities={opportunities}
                quotes={quotes}
                opportunityId={opportunityId}
            />
        </section>
    );
}

function StudyWarnings({ study }: { study: EnergyStudy }) {
    const { results } = study;
    const warnings = [
        study.stale &&
            'Los datos del suministro han cambiado desde este estudio. Haz uno nuevo.',
        results.self_consumption_unknown &&
            'No consta si ya hay autoconsumo. Compruébalo: si lo hay, este cálculo no vale.',
        results.extension &&
            'Es una ampliación: los excedentes de hoy son los medidos y la producción nueva es la de años de sol anteriores, así que no coinciden hora a hora.',
    ].filter(Boolean) as string[];

    return warnings.length === 0 ? null : (
        <div
            role="alert"
            className="flex gap-2 rounded-md border border-amber-500/50 bg-amber-500/10 p-3"
        >
            <TriangleAlert className="mt-0.5 size-4 shrink-0" />
            <ul className="space-y-1">
                {warnings.map((text) => (
                    <li key={text}>{text}</li>
                ))}
            </ul>
        </div>
    );
}

export function ScenarioFigures({
    scenarios,
    horizon,
    extension,
}: {
    scenarios: { solar: Scenario; battery?: Scenario };
    horizon?: number;
    extension: boolean;
}) {
    const rows = [
        ['Sin batería', scenarios.solar],
        ['Con batería', scenarios.battery],
    ].filter(([, row]) => row) as [string, Scenario][];

    return (
        <div className="grid gap-3 lg:grid-cols-2">
            {rows.map(([name, row]) => (
                <div key={name} className="rounded-md bg-muted/40 p-3">
                    <h6 className="font-medium">{name}</h6>
                    <dl className="mt-2 grid grid-cols-2 gap-3">
                        <Fact label="Ahorro anual estimado">
                            <strong className="text-base">
                                {euros(row.savings)}
                            </strong>
                            <Note>
                                <span>Según el sol del año: </span>
                                <span>
                                    {euros(row.savings_min)} –{' '}
                                    {euros(row.savings_max)}
                                </span>
                            </Note>
                        </Fact>
                        <Fact label="Recuperación">
                            {row.payback_years === null ? (
                                <span>No se recupera en el horizonte</span>
                            ) : (
                                <strong className="text-base">
                                    <span>{number(row.payback_years, 1)}</span>{' '}
                                    <span>años</span>
                                </strong>
                            )}
                            <Note>
                                <span>Inversión: </span>
                                <span>{euros(row.investment)}</span>
                            </Note>
                        </Fact>
                        <Fact label="Autoconsumo">
                            {number(row.self_consumption_percent, 1)} %
                            <Note>
                                {extension
                                    ? 'de la producción nueva y los excedentes de hoy'
                                    : 'de lo que producen las placas'}
                            </Note>
                        </Fact>
                        <Fact label="Cobertura">
                            {number(row.coverage_percent, 1)} %
                            <Note>
                                {extension
                                    ? 'de lo que hoy compra a la red'
                                    : 'de lo que consume el cliente'}
                            </Note>
                        </Fact>
                        <Fact label="Excedentes">
                            {number(row.surplus_kwh)} kWh
                        </Fact>
                        {horizon !== undefined && (
                            <Fact label="Saldo al final">
                                {euros(row.net_benefit)}
                                <Note>
                                    <span>Horizonte: </span>
                                    <span>{horizon}</span> <span>años</span>
                                </Note>
                            </Fact>
                        )}
                    </dl>
                </div>
            ))}
        </div>
    );
}

function StudyDetails({ study }: { study: EnergyStudy }) {
    const { inputs, results } = study;
    const rows: [string, string][] = [
        [
            results.extension ? 'Compra actual a la red' : 'Consumo usado',
            `${number(results.demand_kwh)} kWh`,
        ],
        ...((results.extension
            ? [
                  [
                      'Excedentes actuales',
                      `${number(results.current_surplus_kwh)} kWh`,
                  ],
                  [
                      'Placas existentes',
                      `${number(inputs.existing_kwp ?? 0, 2)} kWp`,
                  ],
              ]
            : []) as [string, string][]),
        ['Periodo', `${day(results.from)} – ${day(results.to)}`],
        ['Días completados con la media del mes', number(results.filled_days)],
        ['Horas estimadas', number(results.estimated_hours)],
        [
            'Producción anual',
            `${number(results.production.kwh)} kWh (${number(results.production.min_kwh)} – ${number(results.production.max_kwh)})`,
        ],
        ['Datos de sol', results.solar_source],
        [
            'Ubicación aproximada',
            `${number(inputs.latitude, 2)}; ${number(inputs.longitude, 2)}`,
        ],
        ['Territorio de los horarios', zones[inputs.zone]],
        [
            'Potencia, inclinación y orientación',
            inputs.surfaces
                .map(
                    (surface) =>
                        `${number(surface.kwp, 2)} kWp ${surface.tilt}° / ${surface.azimuth}°`,
                )
                .join(' · '),
        ],
        ['Pérdidas', `${number(inputs.loss_percent, 1)} %`],
        [
            'Límite del inversor',
            inputs.inverter_kw === null
                ? '—'
                : `${number(inputs.inverter_kw, 2)} kW`,
        ],
        [
            'Precio de la energía',
            Object.entries(inputs.prices)
                .map(
                    ([period, price]) =>
                        `${period === 'single' ? '' : `${period}: `}${number(price, 6)} €/kWh`,
                )
                .join(' · '),
        ],
        [
            'Precio de los excedentes',
            `${number(inputs.surplus_price, 6)} €/kWh`,
        ],
        ['Coste actual de la energía', euros(results.current_cost)],
        ['Mantenimiento anual', euros(inputs.maintenance)],
        [
            'Pérdida anual de rendimiento',
            `${number(inputs.degradation_percent, 2)} %`,
        ],
        ...((inputs.battery
            ? [
                  [
                      'Batería',
                      `${number(inputs.battery.usable_kwh, 2)} kWh · ${number(inputs.battery.power_kw, 2)} kW · ${number(inputs.battery.efficiency_percent, 1)} % · ${euros(inputs.battery.investment)}`,
                  ],
              ]
            : []) as [string, string][]),
    ];

    return (
        <details>
            <summary className="cursor-pointer font-medium">
                Hipótesis y meses
            </summary>
            <dl className="mt-2 divide-y">
                {rows.map(([label, value]) => (
                    <div
                        key={label}
                        className="flex flex-wrap justify-between gap-x-3 py-1.5"
                    >
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd data-localize="off">{value}</dd>
                    </div>
                ))}
            </dl>
            <div className="mt-3 overflow-x-auto">
                <table className="w-full min-w-[30rem] text-right">
                    <caption className="pb-1 text-left text-xs text-muted-foreground">
                        kWh de cada mes, sin batería
                    </caption>
                    <thead>
                        <tr className="border-b text-xs text-muted-foreground">
                            <th className="py-1 text-left font-medium">Mes</th>
                            <th className="font-medium">
                                {results.extension
                                    ? 'Compra actual a la red'
                                    : 'Consumo'}
                            </th>
                            <th className="font-medium">Producción</th>
                            <th className="font-medium">Aprovechado</th>
                            <th className="font-medium">Excedentes</th>
                        </tr>
                    </thead>
                    <tbody className="tabular-nums">
                        {results.months.map((row) => (
                            <tr key={row.month} className="border-b">
                                <th className="py-1 text-left font-normal">
                                    {months[row.month - 1]}
                                </th>
                                <td>{number(row.demand_kwh)}</td>
                                <td>{number(row.production_kwh)}</td>
                                <td>{number(row.used_kwh)}</td>
                                <td>{number(row.surplus_kwh)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}

function StudyActions({
    url,
    study,
    opportunities,
    quotes,
    opportunityId,
}: {
    url: string;
    study: EnergyStudy;
    opportunities: Opportunity[];
    quotes: QuoteOption[];
    opportunityId?: number;
}) {
    return (
        <div className="space-y-3 border-t pt-3">
            {!study.dossier && !study.stale && (
                <Form
                    action={`${url}/review`}
                    method="post"
                    options={{ preserveScroll: true }}
                    className="flex flex-wrap items-end gap-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="min-w-0 flex-1 sm:max-w-sm">
                                <Field
                                    label="Oportunidad"
                                    error={
                                        errors.opportunity_id ?? errors.study
                                    }
                                >
                                    {(id) => (
                                        <Options
                                            id={id}
                                            name="opportunity_id"
                                            options={Object.fromEntries(
                                                opportunities.map((item) => [
                                                    item.id,
                                                    `${item.code} · ${item.title}`,
                                                ]),
                                            )}
                                            value={String(opportunityId ?? '')}
                                            empty="La instalación vinculada"
                                        />
                                    )}
                                </Field>
                            </div>
                            <Button disabled={processing} variant="outline">
                                Pedir revisión técnica
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {study.dossier && (
                <p>
                    <span>Expediente técnico: </span>
                    {study.dossier.visible ? (
                        <a
                            href="/engineering"
                            className="font-medium hover:underline"
                            data-localize="off"
                        >
                            {study.dossier.code}
                        </a>
                    ) : (
                        <span data-localize="off">{study.dossier.code}</span>
                    )}
                </p>
            )}
            {study.quote ? (
                <p className="flex flex-wrap items-center gap-2">
                    <span>Presupuesto:</span>
                    <a
                        href={`/quotes/${study.quote.id}`}
                        className="font-medium hover:underline"
                        data-localize="off"
                    >
                        {study.quote.number}
                    </a>
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() =>
                            router.patch(
                                `${url}/quote`,
                                { quote_id: null },
                                { preserveScroll: true },
                            )
                        }
                    >
                        Desvincular
                    </Button>
                </p>
            ) : (
                study.approved &&
                quotes.length > 0 && (
                    <Form
                        action={`${url}/quote`}
                        method="patch"
                        options={{ preserveScroll: true }}
                        className="flex flex-wrap items-end gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="min-w-0 flex-1 sm:max-w-sm">
                                    <Field
                                        label="Presupuesto"
                                        error={errors.quote_id ?? errors.study}
                                    >
                                        {(id) => (
                                            <Options
                                                id={id}
                                                name="quote_id"
                                                options={Object.fromEntries(
                                                    quotes.map((item) => [
                                                        item.id,
                                                        item.number,
                                                    ]),
                                                )}
                                                value=""
                                                empty="Elige un presupuesto"
                                                required
                                            />
                                        )}
                                    </Field>
                                </div>
                                <Button disabled={processing} variant="outline">
                                    Vincular al presupuesto
                                </Button>
                            </>
                        )}
                    </Form>
                )
            )}
        </div>
    );
}

function StudyDialog({
    base,
    info,
    latest,
}: {
    base: string;
    info: StudyData;
    latest?: Inputs;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <Calculator /> <span>Nuevo estudio</span>
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Estudio de ahorro</DialogTitle>
                    <DialogDescription>
                        Compara el consumo por horas del cliente con la
                        producción de unas placas en su zona. Los precios y
                        costes son los que tú escribas.
                    </DialogDescription>
                </DialogHeader>
                <StudyForm
                    base={base}
                    info={info}
                    latest={latest}
                    close={() => setOpen(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function StudyForm({
    base,
    info,
    latest,
    close,
}: {
    base: string;
    info: StudyData;
    latest?: Inputs;
    close: () => void;
}) {
    const [place, setPlace] = useState({
        latitude: String(latest?.latitude ?? info.latitude ?? ''),
        longitude: String(latest?.longitude ?? info.longitude ?? ''),
    });
    const [placeNote, setPlaceNote] = useState<string>();
    const [mode, setMode] = useState(
        latest?.price_mode === 'periods' && info.periods.length > 0
            ? 'periods'
            : 'single',
    );
    const singlePrice = mode === 'single';
    const [battery, setBattery] = useState(Boolean(latest?.battery));
    const [surfaces, setSurfaces] = useState<{ key: number; from?: Surface }[]>(
        () =>
            latest
                ? latest.surfaces.map((from, key) => ({ key, from }))
                : [{ key: 0 }],
    );
    const http = useHttp<
        Record<string, never>,
        { latitude: number; longitude: number; name: string }
    >({});
    const locate = async () => {
        setPlaceNote(undefined);

        try {
            const found = await http.post(`${base}/studies/locate`, {
                onError: (errors) =>
                    setPlaceNote(Object.values(errors).flat().join(' ')),
            });

            if (found) {
                setPlace({
                    latitude: String(found.latitude),
                    longitude: String(found.longitude),
                });
                setPlaceNote(found.name);
            }
        } catch {
            setPlaceNote(
                (current) =>
                    current ??
                    'No se ha podido buscar la población. Escribe las coordenadas.',
            );
        }
    };

    return (
        <Form
            action={`${base}/studies`}
            method="post"
            options={{ preserveScroll: true }}
            onSuccess={close}
            className="grid gap-6"
        >
            {({ errors, processing }) => (
                <>
                    <Group title="Lugar">
                        <NumberField
                            label="Latitud"
                            name="latitude"
                            errors={errors}
                            value={place.latitude}
                            onChange={(event) =>
                                setPlace({
                                    ...place,
                                    latitude: event.target.value,
                                })
                            }
                        />
                        <NumberField
                            label="Longitud"
                            name="longitude"
                            errors={errors}
                            value={place.longitude}
                            onChange={(event) =>
                                setPlace({
                                    ...place,
                                    longitude: event.target.value,
                                })
                            }
                        />
                        <div className="sm:col-span-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={http.processing}
                                onClick={locate}
                            >
                                <MapPin />{' '}
                                <span>Usar la población del suministro</span>
                            </Button>
                            <p
                                aria-live="polite"
                                className="mt-1 text-xs text-muted-foreground"
                            >
                                {placeNote}
                            </p>
                            <Note>
                                Se envían a PVGIS con dos decimales, sin la
                                dirección ni datos del cliente.
                            </Note>
                        </div>
                    </Group>
                    {surfaces.map(({ key, from }, index) => (
                        <Group
                            key={key}
                            title={info.extension ? 'Placas nuevas' : 'Placas'}
                        >
                            <NumberField
                                label="Potencia (kWp)"
                                name={`surfaces[${index}][kwp]`}
                                errors={errors}
                                defaultValue={from?.kwp}
                                min={0}
                            />
                            <NumberField
                                label="Inclinación (grados)"
                                name={`surfaces[${index}][tilt]`}
                                errors={errors}
                                defaultValue={from?.tilt}
                                step={1}
                                max={90}
                                min={0}
                            />
                            <NumberField
                                label="Orientación (0 sur, −90 este, 90 oeste)"
                                name={`surfaces[${index}][azimuth]`}
                                errors={errors}
                                defaultValue={from?.azimuth}
                                step={1}
                                min={-180}
                                max={180}
                            />
                            {surfaces.length > 1 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="self-end justify-self-start"
                                    onClick={() =>
                                        setSurfaces(
                                            surfaces.filter(
                                                (item) => item.key !== key,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 /> <span>Quitar superficie</span>
                                </Button>
                            )}
                        </Group>
                    ))}
                    {surfaces.length < 4 && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="justify-self-start"
                            onClick={() =>
                                setSurfaces([
                                    ...surfaces,
                                    {
                                        key:
                                            Math.max(
                                                ...surfaces.map(
                                                    (item) => item.key,
                                                ),
                                            ) + 1,
                                    },
                                ])
                            }
                        >
                            <Plus />{' '}
                            <span>Añadir superficie con otra orientación</span>
                        </Button>
                    )}
                    <Group title="Conjunto">
                        {info.extension && (
                            <NumberField
                                label="Placas existentes (kWp)"
                                name="existing_kwp"
                                errors={errors}
                                defaultValue={latest?.existing_kwp}
                                min={0}
                            />
                        )}
                        <NumberField
                            label={
                                info.extension
                                    ? 'Límite del inversor nuevo (kW, opcional)'
                                    : 'Límite del inversor (kW, opcional)'
                            }
                            name="inverter_kw"
                            errors={errors}
                            defaultValue={latest?.inverter_kw}
                            required={false}
                            min={0}
                        />
                        <NumberField
                            label="Pérdidas (%). PVGIS propone 14"
                            name="loss_percent"
                            errors={errors}
                            defaultValue={latest?.loss_percent ?? 14}
                            max={50}
                            min={0}
                        />
                        <NumberField
                            label="Pérdida anual de rendimiento (%)"
                            name="degradation_percent"
                            errors={errors}
                            defaultValue={latest?.degradation_percent}
                            max={5}
                            min={0}
                        />
                    </Group>
                    <Group title="Precios">
                        <Field
                            label="Precio de la energía"
                            error={errors.price_mode}
                        >
                            {(id) => (
                                <Options
                                    id={id}
                                    name="price_mode"
                                    options={{
                                        single: 'Un solo precio',
                                        ...(info.periods.length > 0
                                            ? {
                                                  periods:
                                                      'Por periodos de la tarifa',
                                              }
                                            : {}),
                                    }}
                                    value={mode}
                                    onChange={setMode}
                                />
                            )}
                        </Field>
                        <Field label="Impuestos" error={errors.taxes_included}>
                            {(id) => (
                                <Options
                                    id={id}
                                    name="taxes_included"
                                    options={{
                                        '0': 'Todos los importes sin impuestos',
                                        '1': 'Todos los importes con impuestos',
                                    }}
                                    value={
                                        latest
                                            ? latest.taxes_included
                                                ? '1'
                                                : '0'
                                            : ''
                                    }
                                    empty={latest ? undefined : 'Elige'}
                                    required
                                />
                            )}
                        </Field>
                        {singlePrice ? (
                            <NumberField
                                label="Energía (€/kWh)"
                                name="prices[single]"
                                errors={errors}
                                defaultValue={latest?.prices.single}
                                min={0}
                                max={5}
                            />
                        ) : (
                            info.periods.map((period) => (
                                <NumberField
                                    key={period}
                                    label={`${period} (€/kWh)`}
                                    name={`prices[${period}]`}
                                    errors={errors}
                                    defaultValue={latest?.prices[period]}
                                    min={0}
                                    max={5}
                                />
                            ))
                        )}
                        <NumberField
                            label="Excedentes (€/kWh)"
                            name="surplus_price"
                            errors={errors}
                            defaultValue={latest?.surplus_price}
                            max={5}
                            min={0}
                        />
                    </Group>
                    <Group title="Costes">
                        <NumberField
                            label="Inversión sin batería (€)"
                            name="investment"
                            errors={errors}
                            defaultValue={latest?.investment}
                            min={0}
                        />
                        <NumberField
                            label="Mantenimiento (€ al año)"
                            name="maintenance"
                            errors={errors}
                            defaultValue={latest?.maintenance}
                            min={0}
                        />
                        <NumberField
                            label="Horizonte (años)"
                            name="horizon_years"
                            errors={errors}
                            defaultValue={latest?.horizon_years}
                            step={1}
                            min={1}
                            max={30}
                        />
                    </Group>
                    <label className="flex cursor-pointer items-center gap-2 text-sm font-medium">
                        <input
                            type="checkbox"
                            name="with_battery"
                            value="1"
                            className="size-4"
                            checked={battery}
                            onChange={(event) =>
                                setBattery(event.target.checked)
                            }
                        />
                        <span>Comparar también con batería</span>
                    </label>
                    {battery && (
                        <Group title="Batería">
                            <NumberField
                                label="Capacidad útil (kWh)"
                                name="battery[usable_kwh]"
                                errors={errors}
                                defaultValue={latest?.battery?.usable_kwh}
                                min={0}
                            />
                            <NumberField
                                label="Potencia (kW)"
                                name="battery[power_kw]"
                                errors={errors}
                                defaultValue={latest?.battery?.power_kw}
                                min={0}
                            />
                            <NumberField
                                label="Eficiencia de carga y descarga (%)"
                                name="battery[efficiency_percent]"
                                errors={errors}
                                defaultValue={
                                    latest?.battery?.efficiency_percent
                                }
                                min={50}
                                max={100}
                            />
                            <NumberField
                                label="Inversión de la batería (€)"
                                name="battery[investment]"
                                errors={errors}
                                defaultValue={latest?.battery?.investment}
                                min={0}
                            />
                        </Group>
                    )}
                    {errors.study && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.study}
                        </p>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Cancelar
                        </Button>
                        <Button disabled={processing}>
                            {processing ? 'Calculando…' : 'Calcular y guardar'}
                        </Button>
                    </DialogFooter>
                </>
            )}
        </Form>
    );
}

function NumberField({
    label,
    name,
    errors,
    defaultValue,
    ...props
}: {
    label: string;
    name: string;
    errors: Record<string, string | undefined>;
    defaultValue?: number | null;
} & Omit<React.ComponentProps<typeof Input>, 'name' | 'defaultValue'>) {
    return (
        <Field
            label={label}
            error={errors[name.replaceAll('[', '.').replaceAll(']', '')]}
        >
            {(id) => (
                <Input
                    id={id}
                    name={name}
                    type="number"
                    step="any"
                    required
                    {...(props.value === undefined
                        ? { defaultValue: defaultValue ?? '' }
                        : {})}
                    {...props}
                />
            )}
        </Field>
    );
}
