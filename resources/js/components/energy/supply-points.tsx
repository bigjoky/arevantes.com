import { Form, router } from '@inertiajs/react';
import { Download, Pencil, Plus, Trash2, TriangleAlert } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { CurveImportDialog } from './curve-import';
import { day, number } from './format';

type Consumption = {
    id: number;
    starts_on: string;
    ends_on: string;
    kwh: number;
    source: string;
    imported: boolean;
};
type CurveImport = {
    id: number;
    original_name: string;
    starts_on: string;
    ends_on: string;
    days: number;
    kwh: number;
    export_kwh: number | null;
    self_consumption_kwh: number | null;
    estimated_hours: number;
    missing_days: number;
    created_at: string | null;
    creator: string | null;
};
type SupplyDocument = {
    id: number;
    kind: string;
    original_name: string;
    size: number;
    created_at: string | null;
    uploader: string | null;
};
export type SupplyPoint = {
    id: number;
    name: string;
    cups: string | null;
    address: string | null;
    postal_code: string | null;
    city: string | null;
    distributor: string | null;
    retailer: string | null;
    access_tariff: string | null;
    contracted_power_kw: Record<string, number> | null;
    data_source: string | null;
    data_verified_on: string | null;
    electrical_phase: string | null;
    phase_source: string | null;
    phase_verified_on: string | null;
    has_self_consumption: boolean | null;
    holder_from: string | null;
    holder_until: string | null;
    notes: string | null;
    installation: { id: number; name: string } | null;
    discrepancies: string[];
    opportunities_count: number;
    consumption: {
        kwh: number;
        from: string;
        to: string;
        covered_days: number;
        window_days: number;
        complete: boolean;
        prorated: boolean;
        annual_estimate_kwh: number | null;
    } | null;
    consumptions: Consumption[];
    imports: CurveImport[];
    documents: SupplyDocument[];
    linked: boolean;
};
export type SupplyPointsData = {
    points: SupplyPoint[];
    installations: { id: number; name: string }[];
    tariffs: string[];
};

const sources: Record<string, string> = {
    invoice: 'Factura de la luz',
    distributor: 'Distribuidora',
    customer: 'Indicado por el cliente',
};
const phases: Record<string, string> = {
    single_phase: 'Monofásica',
    three_phase: 'Trifásica',
};
const phaseSources: Record<string, string> = {
    cie: 'Certificado eléctrico (CIE)',
    distributor: 'Documento de la distribuidora',
    technical_visit: 'Visita técnica',
};
const documentKinds: Record<string, string> = {
    invoice: 'Factura de la luz',
    cie: 'Certificado eléctrico (CIE)',
    distributor: 'Documento de la distribuidora',
    other: 'Otro documento',
};
const discrepancyLabels: Record<string, string> = {
    cups: 'CUPS',
    electrical_phase: 'Fases',
    contracted_power_kw: 'Potencia contratada',
};

const today = () => {
    const now = new Date();

    return new Date(now.getTime() - now.getTimezoneOffset() * 60000)
        .toISOString()
        .slice(0, 10);
};
const powerPeriods = (tariff: string) =>
    tariff === '' || tariff === '2.0TD'
        ? ['P1', 'P2']
        : ['P1', 'P2', 'P3', 'P4', 'P5', 'P6'];
const selectClass =
    'h-9 w-full rounded-md border bg-background px-3 text-sm disabled:opacity-50';

export function SupplyPoints({
    personId,
    data,
    opportunityId,
}: {
    personId: number;
    data: SupplyPointsData;
    opportunityId?: number;
}) {
    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="max-w-2xl text-sm text-muted-foreground">
                    {opportunityId
                        ? 'Marca los suministros que entran en esta oportunidad.'
                        : 'Consumo, potencia y tarifa de cada punto de suministro del cliente.'}
                </p>
                <SupplyPointDialog
                    personId={personId}
                    data={data}
                    opportunityId={opportunityId}
                />
            </div>
            {data.points.length === 0 ? (
                <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                    Este cliente aún no tiene suministros. Añade el primero con
                    una factura de la luz delante.
                </p>
            ) : (
                data.points.map((point) => (
                    <SupplyPointCard
                        key={point.id}
                        personId={personId}
                        point={point}
                        data={data}
                        opportunityId={opportunityId}
                    />
                ))
            )}
        </div>
    );
}

function SupplyPointCard({
    personId,
    point,
    data,
    opportunityId,
}: {
    personId: number;
    point: SupplyPoint;
    data: SupplyPointsData;
    opportunityId?: number;
}) {
    const [linking, setLinking] = useState(false);
    const base = `/people/${personId}/supply-points/${point.id}`;
    const powers = Object.entries(point.contracted_power_kw ?? {});
    const consumption = point.consumption;
    const removable =
        point.consumptions.length === 0 &&
        point.documents.length === 0 &&
        point.opportunities_count === 0;
    const remove = (url: string, question: string) => {
        if (window.confirm(question)) {
            router.delete(url, { preserveScroll: true });
        }
    };

    return (
        <article className="min-w-0 space-y-4 rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <h4 className="font-semibold" data-localize="off">
                            {point.name}
                        </h4>
                        {point.holder_until && (
                            <Badge variant="secondary">Titular anterior</Badge>
                        )}
                    </div>
                    <p
                        className="text-sm break-all text-muted-foreground"
                        data-localize="off"
                    >
                        {point.cups}
                    </p>
                    {!point.cups && (
                        <p className="text-sm text-muted-foreground">
                            CUPS sin registrar
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {opportunityId && (
                        <label className="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-1.5 text-sm">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={point.linked}
                                disabled={linking}
                                onChange={(event) =>
                                    router.patch(
                                        `/opportunities/${opportunityId}/supply-points/${point.id}`,
                                        { linked: event.target.checked },
                                        {
                                            preserveScroll: true,
                                            onStart: () => setLinking(true),
                                            onFinish: () => setLinking(false),
                                        },
                                    )
                                }
                            />
                            <span>En esta oportunidad</span>
                        </label>
                    )}
                    <SupplyPointDialog
                        personId={personId}
                        data={data}
                        point={point}
                    />
                    {removable && (
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Eliminar suministro"
                            onClick={() =>
                                remove(
                                    base,
                                    '¿Eliminar este suministro? No se puede deshacer.',
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                    )}
                </div>
            </div>

            {point.discrepancies.length > 0 && (
                <div
                    role="alert"
                    className="flex gap-2 rounded-md border border-amber-500/50 bg-amber-500/10 p-3 text-sm"
                >
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                    <div>
                        <p>
                            No coincide con lo registrado en la instalación
                            vinculada. Revisa cuál es el dato correcto:
                        </p>
                        <ul className="mt-1 flex flex-wrap gap-2 font-medium">
                            {point.discrepancies.map((key) => (
                                <li key={key}>{discrepancyLabels[key]}</li>
                            ))}
                        </ul>
                    </div>
                </div>
            )}

            <dl className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <Fact label="Consumo de los últimos 12 meses">
                    {consumption ? (
                        <>
                            <strong className="text-base">
                                {number(consumption.kwh)} kWh
                            </strong>
                            <Note>
                                {day(consumption.from)} – {day(consumption.to)}
                            </Note>
                            {!consumption.complete && (
                                <>
                                    <Note>
                                        <span>Consumo parcial: </span>
                                        <span>
                                            {consumption.covered_days} /{' '}
                                            {consumption.window_days}
                                        </span>{' '}
                                        <span>días con datos</span>
                                    </Note>
                                    {consumption.annual_estimate_kwh !==
                                        null && (
                                        <Note>
                                            <span>Estimación anual: </span>
                                            <span>
                                                {number(
                                                    consumption.annual_estimate_kwh,
                                                )}{' '}
                                                kWh
                                            </span>
                                        </Note>
                                    )}
                                </>
                            )}
                            {consumption.prorated && (
                                <Note>
                                    Incluye un periodo repartido por días.
                                </Note>
                            )}
                        </>
                    ) : (
                        <Missing />
                    )}
                </Fact>
                <Fact label="Tarifa de acceso">
                    {point.access_tariff ?? <Missing />}
                    {point.retailer && (
                        <Note>
                            <span data-localize="off">{point.retailer}</span>
                        </Note>
                    )}
                </Fact>
                <Fact label="Potencia contratada">
                    {powers.length ? (
                        <ul>
                            {powers.map(([period, value]) => (
                                <li key={period}>
                                    {period}: {number(value, 3)} kW
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <Missing />
                    )}
                </Fact>
                <Fact label="Fases">
                    {point.electrical_phase ? (
                        <>
                            <span>{phases[point.electrical_phase]}</span>
                            <Note>
                                <span>
                                    {phaseSources[point.phase_source ?? '']}
                                </span>{' '}
                                <span>· {day(point.phase_verified_on)}</span>
                            </Note>
                        </>
                    ) : (
                        <span className="text-muted-foreground">
                            Sin comprobar
                        </span>
                    )}
                </Fact>
                <Fact label="Dirección">
                    {[point.address, point.postal_code, point.city].some(
                        Boolean,
                    ) ? (
                        <span data-localize="off">
                            {[point.address, point.postal_code, point.city]
                                .filter(Boolean)
                                .join(', ')}
                        </span>
                    ) : (
                        <Missing />
                    )}
                </Fact>
                <Fact label="Distribuidora">
                    {point.distributor ? (
                        <span data-localize="off">{point.distributor}</span>
                    ) : (
                        <Missing />
                    )}
                </Fact>
                <Fact label="Autoconsumo existente">
                    {point.has_self_consumption === null ? (
                        <span className="text-muted-foreground">
                            Sin comprobar
                        </span>
                    ) : point.has_self_consumption ? (
                        <>
                            <span>Sí</span>
                            <Note>
                                El consumo de la red no es toda la demanda.
                            </Note>
                        </>
                    ) : (
                        <span>No</span>
                    )}
                </Fact>
                <Fact label="Origen de los datos">
                    {point.data_source ? (
                        <>
                            <span>{sources[point.data_source]}</span>
                            <Note>{day(point.data_verified_on)}</Note>
                        </>
                    ) : (
                        <Missing />
                    )}
                </Fact>
                {point.installation && (
                    <Fact label="Instalación">
                        <a
                            className="hover:underline"
                            href={`/installations/${point.installation.id}`}
                            data-localize="off"
                        >
                            {point.installation.name}
                        </a>
                    </Fact>
                )}
                {(point.holder_from || point.holder_until) && (
                    <Fact label="Titularidad">
                        {day(point.holder_from)} – {day(point.holder_until)}
                    </Fact>
                )}
            </dl>
            {point.notes && (
                <p
                    className="text-sm whitespace-pre-wrap text-muted-foreground"
                    data-localize="off"
                >
                    {point.notes}
                </p>
            )}

            <details className="rounded-md border p-3 text-sm">
                <summary className="cursor-pointer font-medium">
                    <span>Consumos</span>{' '}
                    <span>({point.consumptions.length})</span>
                </summary>
                <div className="mt-3 space-y-3">
                    <CurveImportDialog base={base} />
                    {point.imports.length > 0 && (
                        <ul className="divide-y rounded-md border px-3">
                            {point.imports.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-3 py-2"
                                >
                                    <div className="min-w-0">
                                        <span className="block text-xs text-muted-foreground">
                                            Fichero importado
                                        </span>
                                        <span
                                            className="font-medium break-all"
                                            data-localize="off"
                                        >
                                            {item.original_name}
                                        </span>
                                        <Note>
                                            <span>
                                                {day(item.starts_on)} –{' '}
                                                {day(item.ends_on)} ·{' '}
                                                {number(item.kwh, 1)} kWh
                                            </span>
                                        </Note>
                                        {item.export_kwh !== null && (
                                            <Note>
                                                <span>Excedentes: </span>
                                                <span>
                                                    {number(item.export_kwh, 1)}{' '}
                                                    kWh
                                                </span>
                                            </Note>
                                        )}
                                        {item.self_consumption_kwh !== null && (
                                            <Note>
                                                <span>Autoconsumo: </span>
                                                <span>
                                                    {number(
                                                        item.self_consumption_kwh,
                                                        1,
                                                    )}{' '}
                                                    kWh
                                                </span>
                                            </Note>
                                        )}
                                        {item.missing_days > 0 && (
                                            <Note>
                                                <span>
                                                    Días sin todas sus
                                                    horas:{' '}
                                                </span>
                                                <span>{item.missing_days}</span>
                                            </Note>
                                        )}
                                        {item.estimated_hours > 0 && (
                                            <Note>
                                                <span>Horas estimadas: </span>
                                                <span>
                                                    {number(
                                                        item.estimated_hours,
                                                    )}
                                                </span>
                                            </Note>
                                        )}
                                        <Note>
                                            <span data-localize="off">
                                                {day(item.created_at)}
                                                {item.creator
                                                    ? ` · ${item.creator}`
                                                    : ''}
                                            </span>
                                        </Note>
                                    </div>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Eliminar importación"
                                        onClick={() =>
                                            remove(
                                                `${base}/imports/${item.id}`,
                                                '¿Eliminar esta importación con todos sus consumos? No se puede deshacer.',
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {point.consumptions.length > 0 && (
                        <ul className="divide-y">
                            {point.consumptions.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex items-center justify-between gap-3 py-2"
                                >
                                    <div>
                                        <span className="font-medium">
                                            {number(row.kwh, 3)} kWh
                                        </span>
                                        <Note>
                                            <span>
                                                {day(row.starts_on)} –{' '}
                                                {day(row.ends_on)} ·
                                            </span>{' '}
                                            <span>{sources[row.source]}</span>
                                        </Note>
                                    </div>
                                    {!row.imported && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Eliminar consumo"
                                            onClick={() =>
                                                remove(
                                                    `${base}/consumptions/${row.id}`,
                                                    '¿Eliminar este consumo?',
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    <ConsumptionForm action={`${base}/consumptions`} />
                </div>
            </details>

            <details className="rounded-md border p-3 text-sm">
                <summary className="cursor-pointer font-medium">
                    <span>Documentos</span>{' '}
                    <span>({point.documents.length})</span>
                </summary>
                <div className="mt-3 space-y-3">
                    {point.documents.length > 0 && (
                        <ul className="divide-y">
                            {point.documents.map((document) => (
                                <li
                                    key={document.id}
                                    className="flex items-center justify-between gap-3 py-2"
                                >
                                    <div className="min-w-0">
                                        <a
                                            href={`${base}/documents/${document.id}`}
                                            className="inline-flex max-w-full items-center gap-2 font-medium hover:underline"
                                        >
                                            <Download className="size-4 shrink-0" />
                                            <span
                                                className="break-all"
                                                data-localize="off"
                                            >
                                                {document.original_name}
                                            </span>
                                        </a>
                                        <Note>
                                            <span>
                                                {documentKinds[document.kind]}
                                            </span>{' '}
                                            <span data-localize="off">
                                                · {day(document.created_at)}
                                                {document.uploader
                                                    ? ` · ${document.uploader}`
                                                    : ''}
                                            </span>
                                        </Note>
                                    </div>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Eliminar documento"
                                        onClick={() =>
                                            remove(
                                                `${base}/documents/${document.id}`,
                                                '¿Eliminar este documento? No se puede deshacer.',
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <DocumentForm action={`${base}/documents`} />
                </div>
            </details>
        </article>
    );
}

function ConsumptionForm({ action }: { action: string }) {
    return (
        <Form
            action={action}
            method="post"
            resetOnSuccess
            options={{ preserveScroll: true }}
            className="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-5"
        >
            {({ errors, processing }) => (
                <>
                    <Field label="Desde" error={errors.starts_on}>
                        {(id) => (
                            <Input
                                id={id}
                                name="starts_on"
                                type="date"
                                max={today()}
                                required
                            />
                        )}
                    </Field>
                    <Field label="Hasta" error={errors.ends_on}>
                        {(id) => (
                            <Input
                                id={id}
                                name="ends_on"
                                type="date"
                                max={today()}
                                required
                            />
                        )}
                    </Field>
                    <Field label="Consumo (kWh)" error={errors.kwh}>
                        {(id) => (
                            <Input
                                id={id}
                                name="kwh"
                                type="number"
                                min="0"
                                step="0.001"
                                required
                            />
                        )}
                    </Field>
                    <Field label="Origen" error={errors.source}>
                        {(id) => (
                            <Options
                                id={id}
                                name="source"
                                options={sources}
                                value="invoice"
                            />
                        )}
                    </Field>
                    <Button
                        disabled={processing}
                        variant="outline"
                        className="lg:mt-[1.375rem]"
                    >
                        <Plus /> Añadir consumo
                    </Button>
                </>
            )}
        </Form>
    );
}

function DocumentForm({ action }: { action: string }) {
    return (
        <Form
            action={action}
            method="post"
            resetOnSuccess
            options={{ preserveScroll: true }}
            className="grid items-start gap-3 sm:grid-cols-[1fr_1.5fr_auto]"
        >
            {({ errors, processing }) => (
                <>
                    <Field label="Tipo de documento" error={errors.kind}>
                        {(id) => (
                            <Options
                                id={id}
                                name="kind"
                                options={documentKinds}
                                value="invoice"
                            />
                        )}
                    </Field>
                    <Field label="Archivo (PDF o imagen)" error={errors.file}>
                        {(id) => (
                            <Input
                                id={id}
                                name="file"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                                required
                            />
                        )}
                    </Field>
                    <Button
                        disabled={processing}
                        variant="outline"
                        className="sm:mt-[1.375rem]"
                    >
                        <Plus /> Adjuntar
                    </Button>
                </>
            )}
        </Form>
    );
}

function SupplyPointDialog({
    personId,
    data,
    point,
    opportunityId,
}: {
    personId: number;
    data: SupplyPointsData;
    point?: SupplyPoint;
    opportunityId?: number;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant={point ? 'outline' : 'default'}>
                    {point ? (
                        <>
                            <Pencil /> <span>Editar</span>
                        </>
                    ) : (
                        <>
                            <Plus /> <span>Añadir suministro</span>
                        </>
                    )}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {point ? 'Editar suministro' : 'Añadir suministro'}
                    </DialogTitle>
                    <DialogDescription>
                        Solo el nombre es obligatorio. Deja en blanco lo que no
                        sepas; podrás completarlo después.
                    </DialogDescription>
                </DialogHeader>
                <SupplyPointForm
                    personId={personId}
                    data={data}
                    point={point}
                    opportunityId={opportunityId}
                    close={() => setOpen(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function SupplyPointForm({
    personId,
    data,
    point,
    opportunityId,
    close,
}: {
    personId: number;
    data: SupplyPointsData;
    point?: SupplyPoint;
    opportunityId?: number;
    close: () => void;
}) {
    const [tariff, setTariff] = useState(point?.access_tariff ?? '');
    const [phase, setPhase] = useState(point?.electrical_phase ?? '');
    const [source, setSource] = useState(
        point ? (point.data_source ?? '') : 'invoice',
    );
    const installations =
        point?.installation &&
        !data.installations.some((item) => item.id === point.installation?.id)
            ? [point.installation, ...data.installations]
            : data.installations;

    return (
        <Form
            action={`/people/${personId}/supply-points${point ? `/${point.id}` : ''}`}
            method={point ? 'put' : 'post'}
            options={{ preserveScroll: true }}
            onSuccess={close}
            className="grid gap-5"
        >
            {({ errors, processing }) => {
                const shared = { point, errors };

                return (
                    <>
                        {opportunityId && (
                            <input
                                type="hidden"
                                name="opportunity_id"
                                value={opportunityId}
                            />
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField
                                {...shared}
                                label="Nombre"
                                name="name"
                                required
                                maxLength={120}
                                placeholder="Vivienda, local, nave…"
                            />
                            <TextField
                                {...shared}
                                label="CUPS"
                                name="cups"
                                maxLength={40}
                                autoComplete="off"
                                placeholder="ES…"
                            />
                            <TextField
                                {...shared}
                                label="Dirección"
                                name="address"
                                maxLength={255}
                            />
                            <div className="grid grid-cols-[7rem_1fr] gap-3">
                                <TextField
                                    {...shared}
                                    label="Código postal"
                                    name="postal_code"
                                    maxLength={10}
                                />
                                <TextField
                                    {...shared}
                                    label="Municipio"
                                    name="city"
                                    maxLength={120}
                                />
                            </div>
                        </div>

                        <Group title="Contrato">
                            <Field
                                label="Tarifa de acceso"
                                error={errors.access_tariff}
                            >
                                {(id) => (
                                    <select
                                        id={id}
                                        name="access_tariff"
                                        value={tariff}
                                        onChange={(event) =>
                                            setTariff(event.target.value)
                                        }
                                        className={selectClass}
                                    >
                                        <option value="">Sin registrar</option>
                                        {data.tariffs.map((item) => (
                                            <option key={item}>{item}</option>
                                        ))}
                                    </select>
                                )}
                            </Field>
                            <TextField
                                {...shared}
                                label="Comercializadora"
                                name="retailer"
                                maxLength={120}
                            />
                            <TextField
                                {...shared}
                                label="Distribuidora"
                                name="distributor"
                                maxLength={120}
                            />
                            <div className="sm:col-span-2">
                                <p className="mb-2 text-sm font-medium">
                                    Potencia contratada (kW)
                                </p>
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                    {powerPeriods(tariff).map((period) => (
                                        <Field
                                            key={period}
                                            label={period}
                                            error={
                                                errors[
                                                    `contracted_power_kw.${period}`
                                                ]
                                            }
                                        >
                                            {(id) => (
                                                <Input
                                                    id={id}
                                                    name={`contracted_power_kw[${period}]`}
                                                    type="number"
                                                    min="0.001"
                                                    step="0.001"
                                                    defaultValue={
                                                        point
                                                            ?.contracted_power_kw?.[
                                                            period
                                                        ] ?? ''
                                                    }
                                                />
                                            )}
                                        </Field>
                                    ))}
                                </div>
                                <InputError
                                    message={errors.contracted_power_kw}
                                />
                            </div>
                            <Field
                                label="Origen de los datos"
                                error={errors.data_source}
                            >
                                {(id) => (
                                    <Options
                                        id={id}
                                        name="data_source"
                                        options={sources}
                                        value={source}
                                        onChange={setSource}
                                        empty="Sin registrar"
                                    />
                                )}
                            </Field>
                            {source && (
                                <TextField
                                    {...shared}
                                    label="Fecha de esos datos"
                                    name="data_verified_on"
                                    type="date"
                                    max={today()}
                                    required
                                    defaultValue={
                                        point?.data_verified_on ?? today()
                                    }
                                />
                            )}
                        </Group>

                        <Group title="Instalación eléctrica">
                            <Field
                                label="Fases"
                                error={errors.electrical_phase}
                            >
                                {(id) => (
                                    <Options
                                        id={id}
                                        name="electrical_phase"
                                        options={phases}
                                        value={phase}
                                        onChange={setPhase}
                                        empty="Sin comprobar"
                                    />
                                )}
                            </Field>
                            <Field
                                label="Autoconsumo existente"
                                error={errors.has_self_consumption}
                            >
                                {(id) => (
                                    <Options
                                        id={id}
                                        name="has_self_consumption"
                                        options={{ '1': 'Sí', '0': 'No' }}
                                        value={
                                            point?.has_self_consumption == null
                                                ? ''
                                                : point.has_self_consumption
                                                  ? '1'
                                                  : '0'
                                        }
                                        empty="Sin comprobar"
                                    />
                                )}
                            </Field>
                            {phase && (
                                <>
                                    <Field
                                        label="Cómo se han comprobado las fases"
                                        error={errors.phase_source}
                                    >
                                        {(id) => (
                                            <Options
                                                id={id}
                                                name="phase_source"
                                                options={phaseSources}
                                                value={
                                                    point?.phase_source ?? ''
                                                }
                                                empty="Selecciona…"
                                                required
                                            />
                                        )}
                                    </Field>
                                    <TextField
                                        {...shared}
                                        label="Fecha de comprobación"
                                        name="phase_verified_on"
                                        type="date"
                                        max={today()}
                                        required
                                    />
                                </>
                            )}
                            {installations.length > 0 && (
                                <Field
                                    label="Instalación vinculada"
                                    error={errors.installation_id}
                                >
                                    {(id) => (
                                        <select
                                            id={id}
                                            name="installation_id"
                                            defaultValue={
                                                point?.installation?.id ?? ''
                                            }
                                            className={selectClass}
                                        >
                                            <option value="">Ninguna</option>
                                            {installations.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                    data-localize="off"
                                                >
                                                    {item.name}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </Field>
                            )}
                        </Group>

                        <Group title="Titularidad">
                            <TextField
                                {...shared}
                                label="Titular desde"
                                name="holder_from"
                                type="date"
                            />
                            <TextField
                                {...shared}
                                label="Titular hasta"
                                name="holder_until"
                                type="date"
                                max={today()}
                            />
                            <p className="text-xs text-muted-foreground sm:col-span-2">
                                Rellena «Titular hasta» solo si el suministro ha
                                pasado a otra persona.
                            </p>
                        </Group>

                        <Field label="Notas" error={errors.notes}>
                            {(id) => (
                                <Textarea
                                    id={id}
                                    name="notes"
                                    rows={3}
                                    maxLength={5000}
                                    defaultValue={point?.notes ?? ''}
                                />
                            )}
                        </Field>
                        {Object.keys(errors).length > 0 && (
                            <p
                                role="alert"
                                className="text-sm text-red-600 dark:text-red-400"
                            >
                                No se ha guardado. Revisa los campos marcados
                                más arriba.
                            </p>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={close}
                            >
                                Cancelar
                            </Button>
                            <Button disabled={processing}>
                                {processing
                                    ? 'Guardando…'
                                    : 'Guardar suministro'}
                            </Button>
                        </DialogFooter>
                    </>
                );
            }}
        </Form>
    );
}

function Group({ title, children }: { title: string; children: ReactNode }) {
    return (
        <fieldset className="grid gap-4 border-t pt-4 sm:grid-cols-2">
            <legend className="pr-2 text-sm font-semibold">{title}</legend>
            {children}
        </fieldset>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: (id: string) => ReactNode;
}) {
    const id = useId();

    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children(id)}
            <InputError message={error} />
        </div>
    );
}

function TextField({
    label,
    name,
    point,
    errors,
    ...props
}: {
    label: string;
    name: keyof SupplyPoint & string;
    point?: SupplyPoint;
    errors: Record<string, string | undefined>;
} & Omit<React.ComponentProps<typeof Input>, 'name'>) {
    return (
        <Field label={label} error={errors[name]}>
            {(id) => (
                <Input
                    id={id}
                    name={name}
                    defaultValue={(point?.[name] as string | null) ?? ''}
                    {...props}
                />
            )}
        </Field>
    );
}

function Options({
    options,
    value,
    onChange,
    empty,
    ...props
}: {
    id: string;
    name: string;
    options: Record<string, string>;
    value: string;
    onChange?: (value: string) => void;
    empty?: string;
    required?: boolean;
}) {
    return (
        <select
            {...props}
            {...(onChange
                ? {
                      value,
                      onChange: (event) => onChange(event.target.value),
                  }
                : { defaultValue: value })}
            className={selectClass}
        >
            {empty && <option value="">{empty}</option>}
            {Object.entries(options).map(([key, label]) => (
                <option key={key} value={key}>
                    {label}
                </option>
            ))}
        </select>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-1 break-words">{children}</dd>
        </div>
    );
}

function Note({ children }: { children: ReactNode }) {
    return (
        <span className="block text-xs text-muted-foreground">{children}</span>
    );
}

function Missing() {
    return <span className="text-muted-foreground">Sin registrar</span>;
}
