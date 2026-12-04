import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo } from 'react';

type EventType = 'advance' | 'rectification';
type LinkRow = { role: string; id: number | '' };
type SourceReference = {
    kind: string;
    reference: string;
    description?: string;
    dated_on?: string | null;
};
type Option = { id: number; [key: string]: unknown };
type EventCase = {
    id: number;
    event_type: EventType;
    status: string;
    gaps: string[];
    created_by: string | null;
    created_at: string | null;
    latest: {
        version: number;
        evidence_date: string | null;
        source_reference: string | null;
        reason: string;
        evidence_confirmed: boolean;
        source_references: SourceReference[];
        details: Record<string, unknown>;
        fingerprint: string;
        links: { role: string; target: Record<string, number> }[];
    } | null;
    history: {
        id: number;
        version: number;
        author: string | null;
        author_id: number;
        created_at: string;
        reason: string;
        fingerprint: string;
        snapshot: Record<string, unknown>;
        state: { status: string; gaps: string[]; current: boolean } | null;
    }[];
};
type Props = {
    cases: EventCase[];
    selectedCase: EventCase | null;
    options: {
        documents: (Option & {
            number: string;
            type: string;
            status: string;
            issue_date: string;
            source_document_id: number | null;
        })[];
        payments: (Option & {
            sales_document_id: number;
            document: string | null;
            paid_at: string;
            amount: string;
            method: string;
            voided: boolean;
        })[];
        quotes: (Option & {
            number: string;
            status: string;
            issue_date: string;
        })[];
        lines: (Option & {
            sales_document_id: number;
            position: number;
            description: string;
            tax_percent: string;
            document: string | null;
        })[];
        deliveries: (Option & {
            sales_document_id: number | null;
            quote_id: number | null;
            status: string;
            sent_at: string | null;
        })[];
    };
};

const roles: Record<EventType, { value: string; label: string }[]> = {
    advance: [
        {
            value: 'operation_document',
            label: 'Factura, borrador, pedido o entrega',
        },
        { value: 'payment', label: 'Cobro registrado (activo o anulado)' },
        { value: 'quote', label: 'Presupuesto / contrato ERP' },
        {
            value: 'allocation_line',
            label: 'Línea relacionada con la asignación',
        },
        { value: 'delivery_evidence', label: 'Registro de entrega o envío' },
    ],
    rectification: [
        { value: 'rectification_document', label: 'Factura rectificativa' },
        { value: 'original_invoice', label: 'Factura origen' },
        {
            value: 'delivery_evidence',
            label: 'Registro de envío al destinatario',
        },
    ],
};

function linkedId(
    link: NonNullable<EventCase['latest']>['links'][number],
): number {
    return Number(Object.values(link.target)[0]);
}

export default function IssuedEventEvidence({
    cases,
    selectedCase,
    options,
}: Props) {
    const initialType = selectedCase?.event_type ?? 'advance';
    const initialLinks =
        selectedCase?.latest?.links.map((link) => ({
            role: link.role,
            id: linkedId(link),
        })) ?? [];
    const form = useForm({
        event_type: initialType,
        evidence_date: selectedCase?.latest?.evidence_date ?? '',
        source_reference: selectedCase?.latest?.source_reference ?? '',
        reason: '',
        evidence_confirmed: false,
        links: initialLinks as LinkRow[],
        source_references_json: JSON.stringify(
            selectedCase?.latest?.source_references ?? [],
            null,
            2,
        ),
        details_json: JSON.stringify(
            selectedCase?.latest?.details ?? {},
            null,
            2,
        ),
    });
    const optionRows = useMemo(
        () => ({
            operation_document: options.documents.filter((row) =>
                ['invoice', 'order', 'delivery_note'].includes(row.type),
            ),
            rectification_document: options.documents.filter(
                (row) => row.type === 'credit_note',
            ),
            original_invoice: options.documents.filter(
                (row) => row.type === 'invoice',
            ),
            payment: options.payments,
            quote: options.quotes,
            allocation_line: options.lines,
            delivery_evidence: options.deliveries,
        }),
        [options],
    );

    function submit(event: React.FormEvent) {
        event.preventDefault();
        let source_references: unknown;
        let details: unknown;

        try {
            source_references = JSON.parse(form.data.source_references_json);
            details = JSON.parse(form.data.details_json);
        } catch {
            form.setError(
                'details_json',
                'Las referencias y los datos deben ser JSON válido.',
            );

            return;
        }

        form.transform((data) => ({
            event_type: data.event_type,
            evidence_date: data.evidence_date || null,
            source_reference: data.source_reference || null,
            reason: data.reason,
            evidence_confirmed: data.evidence_confirmed,
            links: data.links
                .filter((link) => link.role && link.id !== '')
                .map((link) => ({ role: link.role, id: Number(link.id) })),
            source_references,
            details,
        }));
        form.post(
            selectedCase
                ? `/tax/issued/evidence/${selectedCase.id}/versions`
                : '/tax/issued/evidence',
            {
                onFinish: () => form.transform((data) => data),
            },
        );
    }

    function addLink() {
        const role = roles[form.data.event_type][0]?.value ?? '';
        form.setData('links', [...form.data.links, { role, id: '' }]);
    }

    function changeType(type: EventType) {
        form.setData((data) => ({ ...data, event_type: type, links: [] }));
    }

    return (
        <main className="mx-auto flex max-w-5xl flex-col gap-5 p-4">
            <Head title="Evidencia fiscal de anticipos y rectificativas" />
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <Link className="text-sm underline" href="/tax/models/303">
                        Volver al diagnóstico del 303
                    </Link>
                    <h1 className="mt-2 text-2xl font-semibold">
                        Expediente de evidencia de operaciones emitidas
                    </h1>
                </div>
                <p className="max-w-xl rounded border p-3 text-sm">
                    Este expediente conserva referencias y vínculos del ERP. No
                    determina territorio, devengo, clasificación ni periodo del
                    303, y no cambia facturas, cobros, asientos o declaraciones.
                </p>
            </header>

            <section className="grid gap-3 rounded-lg border p-4">
                <h2 className="font-semibold">Expedientes recientes</h2>
                {cases.length === 0 ? (
                    <p>No hay expedientes de evidencia registrados.</p>
                ) : (
                    cases.map((item) => (
                        <Link
                            className="rounded border p-3 underline"
                            key={item.id}
                            href={`/tax/issued/evidence/${item.id}`}
                        >
                            #{item.id} ·{' '}
                            {item.event_type === 'advance'
                                ? 'Anticipo'
                                : 'Rectificativa'}{' '}
                            · {item.status} · {item.created_by ?? '—'}
                        </Link>
                    ))
                )}
                {selectedCase && (
                    <Link
                        className="text-sm underline"
                        href="/tax/issued/evidence"
                    >
                        Crear otro expediente
                    </Link>
                )}
            </section>

            {selectedCase && (
                <section className="grid gap-3 rounded-lg border p-4">
                    <h2 className="font-semibold">
                        Historial del expediente #{selectedCase.id}
                    </h2>
                    <p>
                        Estado de evidencia:{' '}
                        <strong>{selectedCase.status}</strong>
                    </p>
                    {selectedCase.gaps.length > 0 && (
                        <p>Datos pendientes: {selectedCase.gaps.join(', ')}</p>
                    )}
                    {selectedCase.history.map((version) => (
                        <details
                            className="rounded border p-3"
                            key={version.id}
                        >
                            <summary>
                                Versión {version.version} · {version.created_at}{' '}
                                · {version.author ?? '—'} (#{version.author_id})
                                · {version.state?.status}
                            </summary>
                            <p className="mt-2">{version.reason}</p>
                            <p className="text-xs break-all">
                                SHA-256: {version.fingerprint}
                            </p>
                            <pre className="mt-2 max-h-96 overflow-auto rounded bg-muted p-3 text-xs">
                                {JSON.stringify(version.snapshot, null, 2)}
                            </pre>
                        </details>
                    ))}
                </section>
            )}

            <form
                className="grid gap-4 rounded-lg border p-4"
                onSubmit={submit}
            >
                <h2 className="font-semibold">
                    {selectedCase
                        ? 'Añadir versión inmutable'
                        : 'Nuevo expediente'}
                </h2>
                <p className="text-sm text-muted-foreground">
                    Los importes y diferencias son evidencia declarada por quien
                    revisa. El sistema no los suma, valida como tratamiento
                    fiscal ni los usa en casillas.
                </p>
                {!selectedCase && (
                    <label className="grid gap-1">
                        Tipo de expediente
                        <select
                            className="rounded border p-2"
                            value={form.data.event_type}
                            onChange={(event) =>
                                changeType(event.target.value as EventType)
                            }
                        >
                            <option value="advance">
                                Cobro/posible anticipo
                            </option>
                            <option value="rectification">Rectificativa</option>
                        </select>
                    </label>
                )}
                <div className="grid gap-3 md:grid-cols-2">
                    <label className="grid gap-1">
                        Fecha que consta en la evidencia (no es fecha de
                        devengo)
                        <input
                            className="rounded border p-2"
                            type="date"
                            value={form.data.evidence_date}
                            onChange={(event) =>
                                form.setData(
                                    'evidence_date',
                                    event.target.value,
                                )
                            }
                        />
                    </label>
                    <label className="grid gap-1">
                        Referencia principal
                        <input
                            className="rounded border p-2"
                            maxLength={255}
                            value={form.data.source_reference}
                            onChange={(event) =>
                                form.setData(
                                    'source_reference',
                                    event.target.value,
                                )
                            }
                        />
                    </label>
                </div>

                <fieldset className="grid gap-2">
                    <legend className="font-medium">
                        Vínculos con registros del ERP
                    </legend>
                    {form.data.links.map((link, index) => {
                        const available =
                            (optionRows as Record<string, Option[]>)[
                                link.role
                            ] ?? [];

                        return (
                            <div
                                className="grid gap-2 md:grid-cols-[1fr_2fr_auto]"
                                key={`${link.role}-${index}`}
                            >
                                <select
                                    className="rounded border p-2"
                                    value={link.role}
                                    onChange={(event) =>
                                        form.setData(
                                            'links',
                                            form.data.links.map(
                                                (row, rowIndex) =>
                                                    rowIndex === index
                                                        ? {
                                                              role: event.target
                                                                  .value,
                                                              id: '',
                                                          }
                                                        : row,
                                            ),
                                        )
                                    }
                                >
                                    {roles[form.data.event_type].map((role) => (
                                        <option
                                            key={role.value}
                                            value={role.value}
                                        >
                                            {role.label}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    className="rounded border p-2"
                                    value={link.id}
                                    onChange={(event) =>
                                        form.setData(
                                            'links',
                                            form.data.links.map(
                                                (row, rowIndex) =>
                                                    rowIndex === index
                                                        ? {
                                                              ...row,
                                                              id: event.target
                                                                  .value
                                                                  ? Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                  : '',
                                                          }
                                                        : row,
                                            ),
                                        )
                                    }
                                >
                                    <option value="">
                                        Selecciona un registro
                                    </option>
                                    {available.map((option) => (
                                        <option
                                            key={option.id}
                                            value={option.id}
                                        >
                                            {optionLabel(link.role, option)}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    className="rounded border px-3 py-2"
                                    type="button"
                                    onClick={() =>
                                        form.setData(
                                            'links',
                                            form.data.links.filter(
                                                (_, rowIndex) =>
                                                    rowIndex !== index,
                                            ),
                                        )
                                    }
                                >
                                    Quitar
                                </button>
                            </div>
                        );
                    })}
                    <button
                        className="w-fit rounded border px-3 py-2"
                        type="button"
                        onClick={addLink}
                    >
                        Añadir vínculo
                    </button>
                </fieldset>

                <label className="grid gap-1">
                    Motivo de esta versión y datos que faltan
                    <textarea
                        className="min-h-24 rounded border p-2"
                        required
                        minLength={5}
                        maxLength={4000}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                </label>
                <label className="grid gap-1">
                    Referencias documentales (JSON; identificador, clase,
                    descripción y fecha si consta)
                    <textarea
                        className="min-h-28 rounded border p-2 font-mono text-xs"
                        value={form.data.source_references_json}
                        onChange={(event) =>
                            form.setData(
                                'source_references_json',
                                event.target.value,
                            )
                        }
                    />
                </label>
                <label className="grid gap-1">
                    Detalle de evidencia (JSON)
                    <textarea
                        className="min-h-36 rounded border p-2 font-mono text-xs"
                        value={form.data.details_json}
                        onChange={(event) =>
                            form.setData('details_json', event.target.value)
                        }
                    />
                </label>
                <label className="flex gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={form.data.evidence_confirmed}
                        onChange={(event) =>
                            form.setData(
                                'evidence_confirmed',
                                event.target.checked,
                            )
                        }
                    />
                    Confirmo que he comprobado los vínculos y referencias
                    documentales. Esta confirmación no valida tratamiento ni
                    periodo fiscal.
                </label>
                {Object.values(form.errors).map((error, index) => (
                    <p
                        className="text-red-700 dark:text-red-300"
                        key={index}
                        role="alert"
                    >
                        {error}
                    </p>
                ))}
                <button
                    className="w-fit rounded border px-4 py-2"
                    disabled={form.processing}
                    type="submit"
                >
                    {selectedCase
                        ? 'Guardar nueva versión'
                        : 'Crear expediente'}
                </button>
            </form>
        </main>
    );
}

function optionLabel(role: string, option: Option): string {
    if (role === 'payment') {
        const row = option as Props['options']['payments'][number];

        return `Cobro #${row.id} · ${row.document ?? 'sin documento'} · ${row.paid_at} · ${row.amount} · ${row.voided ? 'anulado' : 'activo'}`;
    }

    if (role === 'allocation_line') {
        const row = option as Props['options']['lines'][number];

        return `#${row.id} · ${row.document ?? 'documento'} · L${row.position} · ${row.description} · IVA ${row.tax_percent}%`;
    }

    if (role === 'quote') {
        const row = option as Props['options']['quotes'][number];

        return `${row.number} · ${row.status} · ${row.issue_date}`;
    }

    if (role === 'delivery_evidence') {
        const row = option as Props['options']['deliveries'][number];

        return `Registro #${row.id} · ${row.status} · ${row.sent_at ?? 'sin fecha'}`;
    }

    const row = option as Props['options']['documents'][number];

    return `${row.number} · ${row.type} · ${row.status} · ${row.issue_date}`;
}
