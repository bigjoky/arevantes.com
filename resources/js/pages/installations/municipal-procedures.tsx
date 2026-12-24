import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    CircleAlert,
    CircleSlash,
    ExternalLink,
    FileDown,
    FileSignature,
    FileText,
    FolderArchive,
    Hand,
    MailOpen,
    Plus,
    TriangleAlert,
} from 'lucide-react';
import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import { FormErrorSummary, FormSection } from '@/components/forms/form-layout';
import {
    DeadlineText,
    formatDay,
} from '@/components/municipal-procedures/deadline';
import type { ProcedureDeadline } from '@/components/municipal-procedures/deadline';
import { ProcedureDocuments } from '@/components/municipal-procedures/documents';
import type { ProcedureAttachment } from '@/components/municipal-procedures/documents';
import { ProcedureSavingsPanel } from '@/components/municipal-procedures/savings';
import type { ProcedureSavings } from '@/components/municipal-procedures/savings';
import { SignaturePanel } from '@/components/municipal-procedures/signature';
import type { SignatureRequest } from '@/components/municipal-procedures/signature';
import {
    statusLabels,
    statusVariant,
} from '@/components/municipal-procedures/status';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type FieldDefinition = {
    type:
        | 'select'
        | 'boolean'
        | 'text'
        | 'money'
        | 'integer'
        | 'date'
        | 'string';
    options?: string[];
    min?: number;
    max?: number;
};
type CheckItem = {
    key: string;
    label: string;
    status: 'ok' | 'missing' | 'blocked' | 'warning' | 'manual';
    detail: string | null;
    source: 'installation' | 'customer' | 'procedure' | 'document';
};
type ProcedureEvent = {
    id: number;
    type: string;
    from_status: string | null;
    to_status: string | null;
    note: string | null;
    occurred_at: string;
    actor: { id: number; name: string } | null;
};
type Procedure = {
    id: number;
    municipality: string;
    type: string;
    status: string;
    data: Record<string, string | number | boolean | null>;
    registry_number: string | null;
    submitted_on: string | null;
    requirement_due_on: string | null;
    requirement: {
        notified_on: string | null;
        business_days: number | null;
        calendar: {
            due_on: string;
            holidays: { date: string; name: string }[];
            years_without_holidays: number[];
        } | null;
        answer: {
            content: string | null;
            documents: { kind: string; name: string }[];
        } | null;
    } | null;
    savings: ProcedureSavings | null;
    signature_documents: Record<string, string>;
    signature_requests: SignatureRequest[];
    resolved_on: string | null;
    resolution_note: string | null;
    created_at: string;
    creator: { id: number; name: string } | null;
    checklist: CheckItem[];
    events: ProcedureEvent[];
    deadline: ProcedureDeadline | null;
    has_official_form: boolean;
    has_representation_form: boolean;
    document_kinds: Record<string, string>;
    attachments: ProcedureAttachment[];
};
type CatalogProcedure = {
    type: string;
    label: string;
    authority: string;
    official_form: string;
    form_url: string;
    legal_basis: string;
    submission: string;
    timing: string;
    documents: string[];
};
type Municipality = {
    key: string;
    name: string;
    procedures: CatalogProcedure[];
};
type Props = {
    installation: {
        id: number;
        project_reference: string | null;
        site_name: string | null;
        site_city: string | null;
        service_type: string;
        status: string;
        completed_date: string | null;
        cadastral_reference: string | null;
        customer_email: string | null;
    };
    municipalities: Municipality[];
    detectedMunicipality: string | null;
    fieldDefinitions: Record<string, Record<string, FieldDefinition>>;
    procedures: Procedure[];
    canManage: boolean;
};

const activeStatuses = [
    'draft',
    'ready',
    'submitted',
    'requirement',
    'granted',
];
const editableStatuses = ['draft', 'requirement'];
const checkLabels: Record<CheckItem['status'], string> = {
    ok: 'Disponible',
    missing: 'Falta',
    blocked: 'Impide el trámite',
    warning: 'Aviso',
    manual: 'Aportar',
};
const sourceLabels: Record<CheckItem['source'], string> = {
    installation: 'Ficha de la instalación',
    customer: 'Ficha del cliente',
    procedure: 'Datos del trámite',
    document: 'Documento externo',
};
const eventLabels: Record<string, string> = {
    created: 'Trámite creado',
    updated: 'Datos guardados',
    prepare: 'Marcado como listo',
    reopen: 'Vuelto a borrador',
    submit: 'Presentado',
    requirement: 'Requerimiento recibido',
    answer: 'Requerimiento contestado',
    grant: 'Concedido',
    deny: 'Denegado',
    archive: 'Archivado',
    attached: 'Documento añadido',
    detached: 'Documento eliminado',
    filled: 'Datos completados desde la instalación',
    signature_requested: 'Firma pedida al titular',
    signature_revoked: 'Enlace de firma anulado',
    signed_uploaded: 'Documento firmado recibido del titular',
    signature_completed: 'Firmas del titular completas',
};
const fieldLabels: Record<string, string> = {
    filed_by_representative: 'Presenta la empresa como representante',
    property_kind: 'Ubicación de las obras',
    soil_class: 'Clase de suelo',
    protected_building: 'Edificio protegido',
    heritage_environment: 'Entorno de BIC o conjunto histórico',
    archaeology_zone: 'Zona de protección arqueológica',
    safo: 'Situación de asimilado a fuera de ordenación (SAFO)',
    works_description: 'Descripción de la actuación',
    pem_amount: 'Presupuesto de ejecución material sin IVA (€)',
    start_within_months: 'Plazo de inicio en meses (máx. 6)',
    execution_months: 'Plazo de ejecución en meses (máx. 24)',
    technician_name: 'Técnico redactor y director',
    technician_registration: 'N.º de colegiado',
    budget_amount: 'Presupuesto de la instalación bonificada sin IVA (€)',
    grid_connected: 'Conectada a la red de distribución',
    installation_mandatory: 'Instalación obligatoria por normativa',
    approval_body: 'Organismo que aprueba la instalación',
    cadastral_use_dwelling: 'Uso catastral principal: vivienda',
    installation_date:
        'Fecha de la instalación (CIE o puesta en funcionamiento)',
    installation_cost: 'Coste total de la instalación (€)',
    ibi_annual_quota: 'Cuota íntegra anual del IBI, último recibo (€)',
    commissioning_reference: 'Registro de puesta en funcionamiento (Junta)',
    shared_horizontal_property:
        'Instalación compartida en propiedad horizontal',
    cau: 'Código de autoconsumo (CAU)',
    cups: 'CUPS',
};
const optionLabels: Record<string, string> = {
    vivienda: 'Vivienda',
    local: 'Local',
    oficina: 'Oficina',
    nave: 'Nave',
    zonas_comunes: 'Instalaciones o zonas comunes',
    otros: 'Otros',
    urbano_no_atu: 'Urbano no sometido a transformación',
    urbano_atu: 'Urbano sometido a transformación',
    rustico: 'Rústico',
};
const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs';

function CheckIcon({ status }: { status: CheckItem['status'] }) {
    const className = 'mt-0.5 size-4 shrink-0';

    if (status === 'ok') {
        return <CheckCircle2 className={className + ' text-emerald-600'} />;
    }

    if (status === 'blocked') {
        return <CircleSlash className={className + ' text-destructive'} />;
    }

    if (status === 'missing') {
        return <CircleAlert className={className + ' text-destructive'} />;
    }

    if (status === 'warning') {
        return <TriangleAlert className={className + ' text-amber-600'} />;
    }

    return <Hand className={className + ' text-sky-700'} />;
}

export default function MunicipalProcedures({
    installation,
    municipalities,
    detectedMunicipality,
    fieldDefinitions,
    procedures,
    canManage,
}: Props) {
    const [municipalityKey, setMunicipalityKey] = useState(
        detectedMunicipality ?? municipalities[0]?.key ?? '',
    );
    const municipality = municipalities.find((m) => m.key === municipalityKey);
    const reference =
        installation.project_reference ||
        installation.site_name ||
        'Instalación ' + installation.id;
    const base = '/installations/' + installation.id + '/municipal-procedures';
    const catalogFor = (procedure: Procedure) =>
        municipalities
            .find((m) => m.key === procedure.municipality)
            ?.procedures.find((p) => p.type === procedure.type);

    return (
        <>
            <Head title={'Trámites municipales · ' + reference} />
            <PageShell mode="standard">
                <Link
                    className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    href={'/installations/' + installation.id}
                >
                    <ArrowLeft size={15} />
                    Volver a la instalación
                </Link>
                <PageHeader
                    title="Trámites municipales"
                    description={
                        reference +
                        (installation.site_city
                            ? ' · ' + installation.site_city
                            : '')
                    }
                />

                <div className="space-y-6">
                    <FormSection
                        title="Ayuntamiento"
                        description="Los trámites se preparan con los datos de la instalación. La presentación se hace en la sede electrónica del ayuntamiento y aquí se registra el número de entrada."
                    >
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="min-w-64 space-y-1">
                                <Label htmlFor="municipality">
                                    Ayuntamiento
                                </Label>
                                <select
                                    id="municipality"
                                    className={selectClass}
                                    value={municipalityKey}
                                    onChange={(event) =>
                                        setMunicipalityKey(event.target.value)
                                    }
                                >
                                    {municipalities.map((m) => (
                                        <option key={m.key} value={m.key}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            {!detectedMunicipality && (
                                <p className="text-sm text-amber-700">
                                    El municipio de la instalación no está en el
                                    catálogo de ayuntamientos.
                                </p>
                            )}
                        </div>
                        {municipality && (
                            <div className="grid gap-3 md:grid-cols-3">
                                {municipality.procedures.map((p) => {
                                    const open = procedures.some(
                                        (existing) =>
                                            existing.municipality ===
                                                municipality.key &&
                                            existing.type === p.type &&
                                            activeStatuses.includes(
                                                existing.status,
                                            ),
                                    );

                                    return (
                                        <div
                                            key={p.type}
                                            className="flex flex-col gap-2 rounded-md border p-3"
                                        >
                                            <div className="font-medium">
                                                {p.label}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {p.authority}
                                            </div>
                                            <div className="text-xs">
                                                {p.timing}
                                            </div>
                                            <a
                                                className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                                                href={p.form_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <ExternalLink size={12} />
                                                Ficha oficial
                                            </a>
                                            {canManage && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="mt-auto"
                                                    disabled={open}
                                                    onClick={() =>
                                                        router.post(
                                                            base,
                                                            {
                                                                municipality:
                                                                    municipality.key,
                                                                type: p.type,
                                                            },
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Plus />
                                                    {open
                                                        ? 'Ya hay uno abierto'
                                                        : 'Iniciar trámite'}
                                                </Button>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </FormSection>

                    {procedures.length === 0 && (
                        <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                            Esta instalación todavía no tiene trámites
                            municipales.
                        </p>
                    )}

                    {procedures.map((procedure) => (
                        <ProcedureCard
                            key={procedure.id}
                            procedure={procedure}
                            catalog={catalogFor(procedure)}
                            municipalityName={
                                municipalities.find(
                                    (m) => m.key === procedure.municipality,
                                )?.name ?? procedure.municipality
                            }
                            fields={fieldDefinitions[procedure.type] ?? {}}
                            base={base}
                            customerEmail={installation.customer_email}
                            canManage={canManage}
                        />
                    ))}
                </div>
            </PageShell>
        </>
    );
}

function ProcedureCard({
    procedure,
    catalog,
    municipalityName,
    fields,
    base,
    customerEmail,
    canManage,
}: {
    procedure: Procedure;
    catalog?: CatalogProcedure;
    municipalityName: string;
    fields: Record<string, FieldDefinition>;
    base: string;
    customerEmail: string | null;
    canManage: boolean;
}) {
    const url = base + '/' + procedure.id;
    const editable = canManage && editableStatuses.includes(procedure.status);
    const blocking = procedure.checklist.filter((item) =>
        ['missing', 'blocked'].includes(item.status),
    );
    const form = useForm<{ data: Procedure['data'] }>({
        data: { ...procedure.data },
    });
    const [dialog, setDialog] = useState<string | null>(null);
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.patch(url, { preserveScroll: true });
    };
    const transition = (action: string) =>
        router.patch(url + '/transition', { action }, { preserveScroll: true });
    const shared = Boolean(form.data.data.shared_horizontal_property);

    return (
        <section
            id={'tramite-' + procedure.id}
            className="scroll-mt-20 rounded-lg border bg-card"
        >
            <header className="flex flex-wrap items-start justify-between gap-3 border-b p-4">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="font-semibold">
                            {catalog?.label ?? procedure.type}
                        </h2>
                        <Badge variant={statusVariant[procedure.status]}>
                            {statusLabels[procedure.status] ?? procedure.status}
                        </Badge>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {municipalityName}
                        {procedure.registry_number &&
                            ' · Registro ' +
                                procedure.registry_number +
                                ' (' +
                                formatDay(procedure.submitted_on ?? '') +
                                ')'}
                        {procedure.resolved_on &&
                            ' · Resuelto el ' +
                                formatDay(procedure.resolved_on)}
                    </p>
                    {procedure.deadline && (
                        <DeadlineText deadline={procedure.deadline} />
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    {canManage && (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={url + '/pdf'}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <FileDown />
                                Expediente PDF
                            </a>
                        </Button>
                    )}
                    {canManage && procedure.has_official_form && (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={url + '/form'}
                                target="_blank"
                                rel="noreferrer"
                                title="El teléfono, el correo, los datos bancarios, la fecha y la firma quedan en blanco para que los complete quien firma."
                            >
                                <FileText />
                                Impreso oficial relleno
                            </a>
                        </Button>
                    )}
                    {canManage && procedure.has_representation_form && (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={url + '/representation'}
                                target="_blank"
                                rel="noreferrer"
                                title="Modelo oficial para que el titular autorice a la empresa. Lo firman los dos y se acompaña copia del DNI del titular."
                            >
                                <FileSignature />
                                Modelo de representación
                            </a>
                        </Button>
                    )}
                    {canManage && (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={url + '/package'}
                                title="Carpeta ZIP con los impresos, los documentos adjuntos y una lista de lo que falta."
                            >
                                <FolderArchive />
                                Paquete para presentar
                            </a>
                        </Button>
                    )}
                    {canManage && procedure.status === 'draft' && (
                        <Button
                            size="sm"
                            disabled={blocking.length > 0}
                            title={
                                blocking.length > 0
                                    ? 'Completa los datos pendientes'
                                    : undefined
                            }
                            onClick={() => transition('prepare')}
                        >
                            Marcar como listo
                        </Button>
                    )}
                    {canManage && procedure.status === 'ready' && (
                        <>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => transition('reopen')}
                            >
                                Volver a borrador
                            </Button>
                            <Button
                                size="sm"
                                onClick={() => setDialog('submit')}
                            >
                                Registrar presentación
                            </Button>
                        </>
                    )}
                    {canManage && procedure.status === 'submitted' && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => setDialog('requirement')}
                        >
                            Registrar requerimiento
                        </Button>
                    )}
                    {canManage && procedure.requirement?.answer && (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={url + '/requirement-answer'}
                                target="_blank"
                                rel="noreferrer"
                                title="Escrito con el contenido del requerimiento y los documentos adjuntados después de registrarlo. Lugar, fecha y firma quedan en blanco."
                            >
                                <MailOpen />
                                Escrito de contestación
                            </a>
                        </Button>
                    )}
                    {canManage && procedure.status === 'requirement' && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => setDialog('answer')}
                        >
                            Registrar contestación
                        </Button>
                    )}
                    {canManage &&
                        ['submitted', 'requirement'].includes(
                            procedure.status,
                        ) && (
                            <>
                                <Button
                                    size="sm"
                                    onClick={() => setDialog('grant')}
                                >
                                    Concedido
                                </Button>
                                <Button
                                    size="sm"
                                    variant="destructive"
                                    onClick={() => setDialog('deny')}
                                >
                                    Denegado
                                </Button>
                            </>
                        )}
                    {canManage && procedure.status !== 'archived' && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => setDialog('archive')}
                        >
                            Archivar
                        </Button>
                    )}
                </div>
            </header>

            {procedure.requirement && (
                <RequirementSummary requirement={procedure.requirement} />
            )}

            <div className="grid gap-6 p-4 lg:grid-cols-[1fr_1fr]">
                <div className="space-y-3">
                    {procedure.savings && (
                        <ProcedureSavingsPanel savings={procedure.savings} />
                    )}
                    <h3 className="text-sm font-semibold">Comprobación</h3>
                    <ul className="space-y-2">
                        {procedure.checklist.map((item) => (
                            <li key={item.key} className="flex gap-2 text-sm">
                                <CheckIcon status={item.status} />
                                <div className="min-w-0">
                                    <div>
                                        {item.label}{' '}
                                        <span className="text-xs text-muted-foreground">
                                            · {checkLabels[item.status]} ·{' '}
                                            {sourceLabels[item.source]}
                                        </span>
                                    </div>
                                    {item.detail && (
                                        <div className="text-xs text-muted-foreground">
                                            {item.detail}
                                        </div>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                    {catalog && (
                        <details className="rounded-md border p-3 text-sm">
                            <summary className="cursor-pointer font-medium">
                                <FileText className="mr-1 inline size-4" />
                                Normativa y documentación exigida
                            </summary>
                            <dl className="mt-2 space-y-2 text-xs">
                                <div>
                                    <dt className="text-muted-foreground">
                                        Impreso oficial
                                    </dt>
                                    <dd>{catalog.official_form}</dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Base normativa
                                    </dt>
                                    <dd>{catalog.legal_basis}</dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Presentación
                                    </dt>
                                    <dd>{catalog.submission}</dd>
                                </div>
                            </dl>
                            <ul className="mt-2 list-disc space-y-1 pl-5 text-xs">
                                {catalog.documents.map((document) => (
                                    <li key={document}>{document}</li>
                                ))}
                            </ul>
                        </details>
                    )}
                </div>

                <form className="space-y-3" onSubmit={save}>
                    <h3 className="text-sm font-semibold">Datos del trámite</h3>
                    <FormErrorSummary errors={form.errors} />
                    <div className="grid gap-3 sm:grid-cols-2">
                        {Object.entries(fields)
                            .filter(
                                ([key]) =>
                                    shared || !['cau', 'cups'].includes(key),
                            )
                            .map(([key, field]) => (
                                <FieldInput
                                    key={key}
                                    name={key}
                                    field={field}
                                    value={form.data.data[key] ?? null}
                                    disabled={!editable}
                                    onChange={(value) =>
                                        form.setData('data', {
                                            ...form.data.data,
                                            [key]: value,
                                        })
                                    }
                                />
                            ))}
                    </div>
                    {editable && (
                        <Button type="submit" disabled={form.processing}>
                            Guardar datos
                        </Button>
                    )}
                    {!editable && canManage && (
                        <p className="text-xs text-muted-foreground">
                            Los datos solo se modifican en borrador o con un
                            requerimiento abierto.
                        </p>
                    )}
                </form>
            </div>

            <ProcedureDocuments
                procedureId={procedure.id}
                url={url + '/attachments'}
                kinds={procedure.document_kinds}
                attachments={procedure.attachments}
                canManage={canManage}
                archived={procedure.status === 'archived'}
            />

            <SignaturePanel
                procedureId={procedure.id}
                url={url + '/signature-requests'}
                documents={procedure.signature_documents}
                requests={procedure.signature_requests}
                defaultEmail={customerEmail}
                canManage={canManage}
            />

            {procedure.events.length > 0 && (
                <details className="border-t p-4 text-sm">
                    <summary className="cursor-pointer font-medium">
                        Historial
                    </summary>
                    <ol className="mt-2 space-y-1 text-xs">
                        {procedure.events.map((event) => (
                            <li key={event.id}>
                                {new Date(event.occurred_at).toLocaleString()}
                                {' · '}
                                {eventLabels[event.type] ?? event.type}
                                {event.actor && ' · ' + event.actor.name}
                                {event.note && ' · ' + event.note}
                            </li>
                        ))}
                    </ol>
                </details>
            )}

            <TransitionDialog
                action={dialog}
                url={url + '/transition'}
                onClose={() => setDialog(null)}
            />
        </section>
    );
}

function RequirementSummary({
    requirement,
}: {
    requirement: NonNullable<Procedure['requirement']>;
}) {
    const calendar = requirement.calendar;

    return (
        <div className="space-y-1 border-b bg-amber-50/60 p-4 text-sm dark:bg-amber-950/20">
            <h3 className="font-semibold">Requerimiento abierto</h3>
            {requirement.notified_on && (
                <p className="text-xs">
                    Notificado el {formatDay(requirement.notified_on)}
                    {requirement.business_days
                        ? ' · ' +
                          requirement.business_days +
                          ' días hábiles, contados desde el día siguiente sin sábados, domingos ni festivos (los locales, solo los del ayuntamiento)'
                        : ' · plazo fijado en el propio requerimiento'}
                </p>
            )}
            {calendar && calendar.holidays.length > 0 && (
                <p className="text-xs text-muted-foreground">
                    Festivos descontados:{' '}
                    {calendar.holidays
                        .map((h) => formatDay(h.date) + ' (' + h.name + ')')
                        .join(', ')}
                </p>
            )}
            {calendar && calendar.years_without_holidays.length > 0 && (
                <p className="text-xs text-amber-700">
                    El calendario laboral no tiene festivos de{' '}
                    {calendar.years_without_holidays.join(', ')}: si hay
                    festivos nacionales, autonómicos o locales dentro del plazo,
                    el vencimiento real es posterior. Añádelos en Operaciones,
                    Equipo y ajustes, Festivos.
                </p>
            )}
            {requirement.answer && (
                <p className="text-xs text-muted-foreground">
                    {requirement.answer.documents.length === 0
                        ? 'Adjunta en Documentos lo que pide el requerimiento: el escrito de contestación los relaciona.'
                        : 'El escrito de contestación relaciona: ' +
                          requirement.answer.documents
                              .map((d) => d.name)
                              .join(', ') +
                          '.'}
                </p>
            )}
        </div>
    );
}

function FieldInput({
    name,
    field,
    value,
    disabled,
    onChange,
}: {
    name: string;
    field: FieldDefinition;
    value: string | number | boolean | null;
    disabled: boolean;
    onChange: (value: string | number | boolean | null) => void;
}) {
    const id = useId();
    const label = fieldLabels[name] ?? name;

    if (field.type === 'boolean') {
        return (
            <div className="space-y-1">
                <Label htmlFor={id}>{label}</Label>
                <select
                    id={id}
                    className={selectClass}
                    disabled={disabled}
                    value={value === null ? '' : value ? '1' : '0'}
                    onChange={(event) =>
                        onChange(
                            event.target.value === ''
                                ? null
                                : event.target.value === '1',
                        )
                    }
                >
                    <option value="">Sin indicar</option>
                    <option value="1">Sí</option>
                    <option value="0">No</option>
                </select>
            </div>
        );
    }

    if (field.type === 'select') {
        return (
            <div className="space-y-1">
                <Label htmlFor={id}>{label}</Label>
                <select
                    id={id}
                    className={selectClass}
                    disabled={disabled}
                    value={(value as string | null) ?? ''}
                    onChange={(event) => onChange(event.target.value || null)}
                >
                    <option value="">Sin indicar</option>
                    {field.options?.map((option) => (
                        <option key={option} value={option}>
                            {optionLabels[option] ?? option}
                        </option>
                    ))}
                </select>
            </div>
        );
    }

    if (field.type === 'text') {
        return (
            <div className="space-y-1 sm:col-span-2">
                <Label htmlFor={id}>{label}</Label>
                <Textarea
                    id={id}
                    rows={3}
                    disabled={disabled}
                    value={(value as string | null) ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                />
            </div>
        );
    }

    return (
        <div className="space-y-1">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                type={
                    field.type === 'date'
                        ? 'date'
                        : ['money', 'integer'].includes(field.type)
                          ? 'number'
                          : 'text'
                }
                step={field.type === 'money' ? '0.01' : undefined}
                min={field.min}
                max={field.max}
                disabled={disabled}
                value={value === null ? '' : String(value)}
                onChange={(event) => onChange(event.target.value)}
            />
        </div>
    );
}

const dialogTitles: Record<string, string> = {
    submit: 'Registrar presentación',
    requirement: 'Registrar requerimiento',
    answer: 'Registrar contestación al requerimiento',
    grant: 'Registrar concesión',
    deny: 'Registrar denegación',
    archive: 'Archivar trámite',
};

function TransitionDialog({
    action,
    url,
    onClose,
}: {
    action: string | null;
    url: string;
    onClose: () => void;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({
        action: '',
        registry_number: '',
        submitted_on: today,
        requirement_notified_on: today,
        requirement_business_days: '10',
        requirement_due_on: '',
        resolved_on: today,
        note: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, action }));
        form.patch(url, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    };
    const noteRequired = ['requirement', 'answer', 'deny', 'archive'].includes(
        action ?? '',
    );

    return (
        <Dialog
            open={action !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {dialogTitles[action ?? ''] ?? ''}
                    </DialogTitle>
                </DialogHeader>
                <form className="space-y-3" onSubmit={submit}>
                    <FormErrorSummary errors={form.errors} />
                    {action === 'submit' && (
                        <>
                            <div className="space-y-1">
                                <Label htmlFor="registry_number">
                                    N.º de registro de entrada
                                </Label>
                                <Input
                                    id="registry_number"
                                    required
                                    value={form.data.registry_number}
                                    onChange={(event) =>
                                        form.setData(
                                            'registry_number',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="submitted_on">
                                    Fecha de presentación
                                </Label>
                                <Input
                                    id="submitted_on"
                                    type="date"
                                    required
                                    max={today}
                                    value={form.data.submitted_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'submitted_on',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                        </>
                    )}
                    {action === 'requirement' && (
                        <>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label htmlFor="requirement_notified_on">
                                        Fecha de notificación
                                    </Label>
                                    <Input
                                        id="requirement_notified_on"
                                        type="date"
                                        required
                                        max={today}
                                        value={
                                            form.data.requirement_notified_on
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'requirement_notified_on',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="requirement_business_days">
                                        Plazo en días hábiles
                                    </Label>
                                    <Input
                                        id="requirement_business_days"
                                        type="number"
                                        min={1}
                                        max={60}
                                        value={
                                            form.data.requirement_business_days
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'requirement_business_days',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Por defecto, 10 días hábiles desde el día
                                siguiente a la notificación, sin sábados,
                                domingos ni los festivos del calendario laboral.
                            </p>
                            <div className="space-y-1">
                                <Label htmlFor="requirement_due_on">
                                    Fecha límite del escrito (solo si fija otra)
                                </Label>
                                <Input
                                    id="requirement_due_on"
                                    type="date"
                                    value={form.data.requirement_due_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'requirement_due_on',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                        </>
                    )}
                    {['grant', 'deny'].includes(action ?? '') && (
                        <div className="space-y-1">
                            <Label htmlFor="resolved_on">
                                Fecha de la resolución
                            </Label>
                            <Input
                                id="resolved_on"
                                type="date"
                                required
                                max={today}
                                value={form.data.resolved_on}
                                onChange={(event) =>
                                    form.setData(
                                        'resolved_on',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                    )}
                    <div className="space-y-1">
                        <Label htmlFor="note">
                            {noteRequired
                                ? 'Motivo o contenido'
                                : 'Nota (opcional)'}
                        </Label>
                        <Textarea
                            id="note"
                            rows={3}
                            required={noteRequired}
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                        />
                    </div>
                    <div className="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Guardar
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
