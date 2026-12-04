import { Head, Link, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
export const base = '/administration/economic-review';
export type Movement = {
    economic_nature?: string | null;
    commercial_user_id?: number | null;
    commission_details?: Record<string, string | number | null> | null;
    id: number;
    operation_key: string;
    version: number;
    type: string;
    effective_date: string;
    amount: string;
    concept: string;
    method: string;
    third_party: string;
    installation_id: number | null;
    document_reference: string | null;
    notes: string | null;
    document_status: string;
    status: string;
    needs_correction: boolean;
    review_reason: string | null;
    linked_type: string | null;
    linked_id: number | null;
    created_at: string;
    installation?: {
        project_reference: string;
        customer?: {
            first_name: string;
            last_name: string;
            company_name: string;
        };
    };
};
export type Options = {
    natures: Record<string, string>;
    canCommissions: boolean;
    commercials: { id: number; name: string }[];
    agreementVersions: {
        id: number;
        agreement_id: number;
        commercial_user_id: number;
        version: number;
        from: string;
        until: string | null;
    }[];
    states: Record<string, string>;
    documents: Record<string, string>;
    installations: {
        id: number;
        project_reference: string;
        site_name: string;
    }[];
};
export const money = (n: string | number) =>
    new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR',
    }).format(Number(n));
const input =
    'min-w-0 w-full max-w-full rounded-md border border-input bg-background text-foreground px-3 py-2 text-sm';
export function MovementForm({
    states,
    documents,
    installations,
    movement,
    operationKey,
    natures,
    canCommissions,
    commercials,
    agreementVersions,
}: Options & { movement?: Movement; operationKey?: string }) {
    const f = useForm({
        economic_nature: movement?.economic_nature ?? 'unclassified',
        commercial_user_id: String(movement?.commercial_user_id ?? ''),
        commission_details: {
            opportunity_id: String(
                movement?.commission_details?.opportunity_id ?? '',
            ),
            agreement_version_id: String(
                movement?.commission_details?.agreement_version_id ?? '',
            ),
            assignment_version_id: String(
                movement?.commission_details?.assignment_version_id ?? '',
            ),
            invoice_id: String(movement?.commission_details?.invoice_id ?? ''),
            reference_date: String(
                movement?.commission_details?.reference_date ?? '',
            ),
            receipt_reference: String(
                movement?.commission_details?.receipt_reference ?? '',
            ),
            funding_source: String(
                movement?.commission_details?.funding_source ?? '',
            ),
            fiscal_reference: String(
                movement?.commission_details?.fiscal_reference ?? '',
            ),
        },
        operation_key: operationKey ?? movement?.operation_key ?? '',
        version: movement?.version ?? 1,
        type: movement?.type ?? 'in',
        effective_date:
            movement?.effective_date?.slice(0, 10) ??
            new Date().toLocaleDateString('en-CA'),
        amount: movement?.amount ?? '',
        concept: movement?.concept ?? '',
        method: movement?.method ?? 'cash',
        third_party: movement?.third_party ?? '',
        installation_id: String(movement?.installation_id ?? ''),
        document_reference: movement?.document_reference ?? '',
        notes: movement?.notes ?? '',
        document_status: movement?.document_status ?? 'pending',
        status: movement?.status ?? 'documentation',
        needs_correction: movement?.needs_correction ?? false,
        review_reason: movement?.review_reason ?? '',
        linked_type: movement?.linked_type ?? '',
        linked_id: String(movement?.linked_id ?? ''),
        confirm_stage: '',
        attachment: null as File | null,
    });
    const select = (
        key:
            | 'type'
            | 'method'
            | 'installation_id'
            | 'document_status'
            | 'status'
            | 'linked_type',
        title: string,
        options: Record<string, string>,
    ) => (
        <label className="grid min-w-0 gap-2">
            {title}
            <select
                className={input}
                value={f.data[key]}
                onChange={(e) => f.setData(key, e.target.value)}
            >
                {Object.entries(options).map(([v, l]) => (
                    <option key={v} value={v}>
                        {l}
                    </option>
                ))}
            </select>
        </label>
    );

    return (
        <form
            className="grid min-w-0 grid-cols-1 gap-5 md:grid-cols-2"
            onSubmit={(e) => {
                e.preventDefault();
                f.transform((data) => ({
                    ...data,
                    commercial_user_id:
                        data.economic_nature === 'commercial_commission'
                            ? data.commercial_user_id
                            : null,
                    commission_details:
                        data.economic_nature === 'commercial_commission'
                            ? data.commission_details
                            : null,
                }));
                f.post(movement ? `${base}/${movement.id}` : base, {
                    forceFormData: true,
                });
            }}
        >
            <label className="grid min-w-0 gap-2">
                Naturaleza económica
                <select
                    className={input}
                    value={f.data.economic_nature}
                    onChange={(e) => {
                        f.setData('economic_nature', e.target.value);

                        if (e.target.value === 'commercial_commission') {
                            f.setData('type', 'out');
                        }
                    }}
                >
                    {Object.entries(natures)
                        .filter(
                            ([key]) =>
                                key !== 'commercial_commission' ||
                                canCommissions,
                        )
                        .map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                </select>
            </label>
            {f.data.economic_nature === 'commercial_commission' &&
                canCommissions && (
                    <fieldset className="grid min-w-0 gap-4 rounded-xl border p-4 md:col-span-2 md:grid-cols-2">
                        <legend className="px-2 font-semibold">
                            Comisión comercial · referencia documental
                        </legend>
                        <p className="text-sm text-muted-foreground md:col-span-2">
                            Registro de un desembolso; una simulación no es una
                            liquidación aprobada ni prueba de pago. Los importes
                            se revisan mediante documentación oficial.
                        </p>
                        <label className="grid min-w-0 gap-2">
                            Comercial beneficiario
                            <select
                                required
                                className={input}
                                value={f.data.commercial_user_id}
                                onChange={(e) => {
                                    f.setData(
                                        'commercial_user_id',
                                        e.target.value,
                                    );
                                    f.setData(
                                        'third_party',
                                        commercials.find(
                                            (c) =>
                                                String(c.id) === e.target.value,
                                        )?.name ?? '',
                                    );
                                    f.setData('commission_details', {
                                        ...f.data.commission_details,
                                        agreement_version_id: '',
                                    });
                                }}
                            >
                                <option value="">
                                    Seleccionar beneficiario
                                </option>
                                {commercials.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="grid min-w-0 gap-2">
                            Acuerdo y versión aprobados
                            <select
                                className={input}
                                value={
                                    f.data.commission_details
                                        .agreement_version_id
                                }
                                onChange={(e) =>
                                    f.setData('commission_details', {
                                        ...f.data.commission_details,
                                        agreement_version_id: e.target.value,
                                    })
                                }
                            >
                                <option value="">
                                    Sin acuerdo acreditado · pendiente
                                </option>
                                {agreementVersions
                                    .filter(
                                        (v) =>
                                            String(v.commercial_user_id) ===
                                            f.data.commercial_user_id,
                                    )
                                    .map((v) => (
                                        <option key={v.id} value={v.id}>
                                            Acuerdo #{v.agreement_id} · versión{' '}
                                            {v.version} · desde {v.from}
                                            {v.until ? ` hasta ${v.until}` : ''}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        {(
                            [
                                [
                                    'opportunity_id',
                                    'Oportunidad origen (ID opcional)',
                                ],
                                [
                                    'assignment_version_id',
                                    'Reparto confirmado de simulación (ID opcional)',
                                ],
                                [
                                    'invoice_id',
                                    'Factura origen de simulación (ID opcional)',
                                ],
                                [
                                    'reference_date',
                                    'Fecha de referencia contractual',
                                ],
                                [
                                    'receipt_reference',
                                    'Referencia de evidencia de recepción',
                                ],
                                [
                                    'funding_source',
                                    'Origen documentado de los fondos',
                                ],
                                [
                                    'fiscal_reference',
                                    'Referencia del tratamiento fiscal revisado',
                                ],
                            ] as const
                        ).map(([key, label]) => (
                            <label key={key} className="grid min-w-0 gap-2">
                                {label}
                                <input
                                    className={input}
                                    type={
                                        key.endsWith('_id')
                                            ? 'number'
                                            : key === 'reference_date'
                                              ? 'date'
                                              : 'text'
                                    }
                                    value={f.data.commission_details[key]}
                                    onChange={(e) =>
                                        f.setData('commission_details', {
                                            ...f.data.commission_details,
                                            [key]: e.target.value,
                                        })
                                    }
                                />
                            </label>
                        ))}
                        <p className="text-sm text-muted-foreground md:col-span-2">
                            Fecha efectiva = entrega real. La fecha contractual
                            puede ser anterior. Efectivo: adjunta evidencia de
                            recepción; sin documentación suficiente o revisión
                            fiscal acreditada, el movimiento permanece
                            pendiente.
                        </p>
                    </fieldset>
                )}
            {select('type', 'Tipo', { in: 'Entrada', out: 'Salida' })}
            {(
                [
                    'effective_date',
                    'amount',
                    'concept',
                    'third_party',
                    'document_reference',
                ] as const
            ).map((key) => (
                <label key={key} className="grid min-w-0 gap-2">
                    {
                        {
                            effective_date: 'Fecha efectiva',
                            amount: 'Importe (€)',
                            concept: 'Concepto',
                            third_party: 'Cliente, proveedor o tercero',
                            document_reference: 'Referencia documental',
                        }[key]
                    }
                    <input
                        className={input}
                        type={
                            key === 'effective_date'
                                ? 'date'
                                : key === 'amount'
                                  ? 'number'
                                  : 'text'
                        }
                        step={key === 'amount' ? '0.01' : undefined}
                        min={key === 'amount' ? '0.01' : undefined}
                        readOnly={
                            key === 'third_party' &&
                            f.data.economic_nature === 'commercial_commission'
                        }
                        required={!['document_reference'].includes(key)}
                        value={f.data[key]}
                        onChange={(e) => f.setData(key, e.target.value)}
                    />
                </label>
            ))}
            {select('method', 'Medio de pago', {
                cash: 'Efectivo',
                transfer: 'Transferencia',
                card: 'Tarjeta',
                other: 'Otro',
            })}
            {select('installation_id', 'Instalación', {
                '': 'Sin instalación',
                ...Object.fromEntries(
                    installations.map((i) => [
                        i.id,
                        `#${i.id} · ${i.project_reference ?? ''} ${i.site_name ?? ''}`,
                    ]),
                ),
            })}
            {select('document_status', 'Estado documental', documents)}
            {select('status', 'Estado de revisión', states)}
            {movement && (
                <label className="grid min-w-0 gap-2">
                    Acreditar etapa (decisión explícita)
                    <select
                        className={input}
                        value={f.data.confirm_stage}
                        onChange={(e) =>
                            f.setData('confirm_stage', e.target.value)
                        }
                    >
                        <option value="">Solo guardar revisión</option>
                        <option value="documentation">
                            Documentación comprobada
                        </option>
                        <option value="reconciliation">
                            Conciliación verificada
                        </option>
                        <option value="accounting">
                            Revisión contable/fiscal
                        </option>
                        <option value="regularization">
                            Regularización acreditada
                        </option>
                    </select>
                </label>
            )}
            {select('linked_type', 'Vincular registro existente', {
                '': 'Sin vínculo',
                sale: 'Documento de venta',
                purchase: 'Documento de compra',
                expense: 'Gasto',
                receipt: 'Cobro',
                payment: 'Pago a proveedor',
                entry: 'Asiento',
            })}
            <label className="grid min-w-0 gap-2">
                Identificador del registro vinculado
                <input
                    type="number"
                    min="1"
                    className={input}
                    value={f.data.linked_id}
                    onChange={(e) => f.setData('linked_id', e.target.value)}
                />
            </label>
            <label className="grid min-w-0 gap-2">
                Justificante privado (PDF o imagen, hasta 10 MB)
                <input
                    className="w-full max-w-full min-w-0"
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                    onChange={(e) =>
                        f.setData('attachment', e.target.files?.[0] ?? null)
                    }
                />
            </label>
            <label className="flex items-center gap-2">
                <input
                    type="checkbox"
                    checked={f.data.needs_correction}
                    onChange={(e) =>
                        f.setData('needs_correction', e.target.checked)
                    }
                />
                Necesita corrección contable o fiscal
            </label>
            {(['notes', 'review_reason'] as const).map((key) => (
                <label key={key} className="grid min-w-0 gap-2">
                    {key === 'notes'
                        ? 'Observaciones'
                        : 'Motivo de revisión / decisión y tratamiento'}
                    <textarea
                        className={input}
                        required={key === 'review_reason' && !!movement}
                        value={f.data[key]}
                        onChange={(e) => f.setData(key, e.target.value)}
                    />
                </label>
            ))}
            <div className="md:col-span-2" role="alert">
                {Object.entries(f.errors).map(([k, v]) => (
                    <p key={k} className="text-destructive">
                        {v}
                    </p>
                ))}
            </div>
            <Button disabled={f.processing} type="submit">
                {movement ? 'Guardar revisión' : 'Registrar movimiento'}
            </Button>
        </form>
    );
}
export default function Create(props: Options & { operationKey: string }) {
    return (
        <>
            <Head title="Nuevo movimiento" />
            <div className="mx-auto w-full max-w-5xl space-y-6 bg-background p-4 text-foreground md:p-8">
                <Link href={base}>← Volver al registro</Link>
                <h1 className="text-2xl font-semibold">Registrar movimiento</h1>
                <p className="text-muted-foreground">
                    Registro preparatorio en EUR. No genera facturas, asientos
                    ni IVA deducible.
                </p>
                <MovementForm {...props} />
            </div>
        </>
    );
}
