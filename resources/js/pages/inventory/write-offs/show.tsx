import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, Trash2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Panel, date, money, qty } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    attachmentKindLabels,
    claimPartyLabels,
    claimStatusLabels,
    writeOffPartyLabels,
    writeOffReasonLabels,
    writeOffStatusLabels,
} from '@/lib/supply/write-offs';
import type { WriteOffOptions, WriteOffStatus } from '@/lib/supply/write-offs';

type Named = { id: number; name: string } | null;
type Attachment = {
    id: number;
    kind: string;
    original_name: string;
    size: number | null;
    created_at: string;
    uploader: Named;
};
type WriteOff = {
    id: number;
    number: string;
    status: WriteOffStatus;
    quantity: string;
    unit_cost: string | null;
    total_cost: string | null;
    serials: string[] | null;
    reason: string;
    responsible_party: string;
    description: string;
    occurred_on: string;
    claim_party: string | null;
    claim_reference: string | null;
    claim_status: string | null;
    claimed_amount: string | null;
    recovered_amount: string | null;
    disposal_reference: string | null;
    resolution_notes: string | null;
    resolved_at: string | null;
    created_at: string;
    product: { id: number; sku: string | null; name: string };
    origin_warehouse: { id: number; name: string };
    quarantine_warehouse: { id: number; name: string };
    resolution_warehouse: { id: number; name: string } | null;
    installation: {
        id: number;
        project_reference: string | null;
        site_name: string | null;
    } | null;
    reporter: Named;
    approver: Named;
    resolver: Named;
    quarantine_movement: { id: number; number: string } | null;
    resolution_movement: { id: number; number: string } | null;
    attachments: Attachment[];
};

export default function WriteOffShow({
    writeOff,
    usableWarehouses,
    options,
    approval,
}: {
    writeOff: WriteOff;
    usableWarehouses: { id: number; code: string; name: string }[];
    options: WriteOffOptions;
    approval: { required: boolean; threshold: string; canApprove: boolean };
}) {
    const open = writeOff.status === 'quarantined';
    const base = `/inventory/write-offs/${writeOff.id}`;
    const hasEvidence = writeOff.attachments.some((a) => a.kind === 'evidence');
    const [decision, setDecision] = useState<'write_off' | 'release'>(
        'write_off',
    );
    const upload = useForm<{ kind: string; attachments: File[] }>({
        kind: 'evidence',
        attachments: [],
    });
    const resolve = useForm({
        disposal_reference: '',
        destination_warehouse_id: '',
        resolution_notes: '',
    });
    const claim = useForm({
        claim_party: writeOff.claim_party ?? '',
        claim_reference: writeOff.claim_reference ?? '',
        claim_status: writeOff.claim_status ?? 'open',
        claimed_amount: writeOff.claimed_amount ?? '',
        recovered_amount: writeOff.recovered_amount ?? '',
    });
    const resolveErrors = resolve.errors as Record<string, string>;
    const uploadErrors = upload.errors as Record<string, string>;
    const details: [string, string][] = [
        [
            'Producto',
            writeOff.product.name +
                (writeOff.product.sku ? ` (${writeOff.product.sku})` : ''),
        ],
        ['Cantidad', qty(writeOff.quantity)],
        [
            'Coste unitario',
            writeOff.unit_cost === null
                ? 'Sin coste'
                : money(writeOff.unit_cost),
        ],
        [
            'Valor',
            writeOff.total_cost === null
                ? 'Sin coste'
                : money(writeOff.total_cost),
        ],
        ['Fecha del suceso', date(writeOff.occurred_on)],
        ['Motivo', writeOffReasonLabels[writeOff.reason] ?? writeOff.reason],
        [
            'Responsable',
            writeOffPartyLabels[writeOff.responsible_party] ??
                writeOff.responsible_party,
        ],
        ['Almacén de origen', writeOff.origin_warehouse.name],
        ['Cuarentena', writeOff.quarantine_warehouse.name],
        [
            'Instalación',
            writeOff.installation
                ? (writeOff.installation.project_reference ??
                  writeOff.installation.site_name ??
                  String(writeOff.installation.id))
                : '—',
        ],
        ['Números de serie', writeOff.serials?.join(', ') || '—'],
        ['Registrada por', writeOff.reporter?.name ?? '—'],
        [
            'Movimiento a cuarentena',
            writeOff.quarantine_movement?.number ?? 'Ya estaba en cuarentena',
        ],
    ];

    return (
        <>
            <Head title={writeOff.number} />
            <PageShell className="supply-workspace">
                <PageHeader
                    title={`Merma ${writeOff.number}`}
                    description={writeOff.description}
                    metadata={
                        <span className={`write-off-status ${writeOff.status}`}>
                            {writeOffStatusLabels[writeOff.status]}
                        </span>
                    }
                    secondaryActions={
                        <Button variant="outline" asChild>
                            <Link href="/inventory/write-offs">
                                Volver a mermas
                            </Link>
                        </Button>
                    }
                />
                <div className="supply-detail-grid">
                    <Panel title="Detalle">
                        <dl>
                            {details.map(([label, value]) => (
                                <div key={label}>
                                    <dt>{label}</dt>
                                    <dd>{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </Panel>
                    <Panel title="Documentación">
                        <div className="grid gap-3 px-[18px] pb-[18px]">
                            {writeOff.attachments.length === 0 && (
                                <p className="supply-note">
                                    Sin documentación. Adjunta fotos del daño o
                                    el parte del incidente.
                                </p>
                            )}
                            <ul className="grid gap-2 text-sm">
                                {writeOff.attachments.map((file) => (
                                    <li
                                        key={file.id}
                                        className="flex items-center justify-between gap-2 border-b pb-2"
                                    >
                                        <span className="min-w-0">
                                            <a
                                                href={`${base}/attachments/${file.id}`}
                                                className="inline-flex items-center gap-1 break-all"
                                            >
                                                <Download className="size-3.5" />
                                                {file.original_name}
                                            </a>
                                            <small className="block text-muted-foreground">
                                                {attachmentKindLabels[
                                                    file.kind
                                                ] ?? file.kind}{' '}
                                                · {date(file.created_at)}
                                                {file.uploader
                                                    ? ` · ${file.uploader.name}`
                                                    : ''}
                                            </small>
                                        </span>
                                        {open && (
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label="Eliminar documento"
                                                onClick={() =>
                                                    router.delete(
                                                        `${base}/attachments/${file.id}`,
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                            <form
                                className="supply-filters !p-0"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    upload.post(`${base}/attachments`, {
                                        forceFormData: true,
                                        preserveScroll: true,
                                        onSuccess: () => upload.reset(),
                                    });
                                }}
                            >
                                <label>
                                    Tipo
                                    <select
                                        value={upload.data.kind}
                                        onChange={(e) =>
                                            upload.setData(
                                                'kind',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {Object.entries(
                                            attachmentKindLabels,
                                        ).map(([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label>
                                    Archivos
                                    <Input
                                        type="file"
                                        multiple
                                        required
                                        accept="image/jpeg,image/png,image/webp,application/pdf"
                                        onChange={(e) =>
                                            upload.setData(
                                                'attachments',
                                                Array.from(
                                                    e.target.files ?? [],
                                                ),
                                            )
                                        }
                                    />
                                </label>
                                <Button
                                    variant="outline"
                                    type="submit"
                                    disabled={upload.processing}
                                >
                                    Adjuntar
                                </Button>
                                <InputError
                                    className="w-full"
                                    message={
                                        uploadErrors.attachments ??
                                        Object.entries(uploadErrors).find(
                                            ([key]) =>
                                                key.startsWith('attachments.'),
                                        )?.[1]
                                    }
                                />
                            </form>
                        </div>
                    </Panel>
                </div>
                {open ? (
                    <Panel title="Decisión">
                        <form
                            className="supply-filters"
                            onSubmit={(event) => {
                                event.preventDefault();
                                resolve.post(
                                    `${base}/${decision === 'write_off' ? 'write-off' : 'release'}`,
                                    { preserveScroll: true },
                                );
                            }}
                        >
                            <label>
                                Qué hacer con el material
                                <select
                                    value={decision}
                                    onChange={(e) =>
                                        setDecision(
                                            e.target.value as
                                                | 'write_off'
                                                | 'release',
                                        )
                                    }
                                >
                                    <option value="write_off">
                                        Dar de baja definitiva
                                    </option>
                                    <option value="release">
                                        Reparado o registrado por error:
                                        devolver al stock
                                    </option>
                                </select>
                            </label>
                            {decision === 'write_off' ? (
                                <label>
                                    Gestor de residuos / certificado RAEE
                                    <Input
                                        value={resolve.data.disposal_reference}
                                        placeholder="Gestor y nº de certificado"
                                        onChange={(e) =>
                                            resolve.setData(
                                                'disposal_reference',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            ) : (
                                <label>
                                    Almacén de destino
                                    <select
                                        required
                                        value={
                                            resolve.data
                                                .destination_warehouse_id
                                        }
                                        onChange={(e) =>
                                            resolve.setData(
                                                'destination_warehouse_id',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">Seleccionar</option>
                                        {usableWarehouses.map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={
                                            resolve.errors
                                                .destination_warehouse_id
                                        }
                                    />
                                </label>
                            )}
                            <label className="min-w-64 flex-1">
                                Observaciones
                                <Input
                                    required={decision === 'release'}
                                    value={resolve.data.resolution_notes}
                                    onChange={(e) =>
                                        resolve.setData(
                                            'resolution_notes',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={resolve.errors.resolution_notes}
                                />
                            </label>
                            <Button
                                type="submit"
                                variant={
                                    decision === 'write_off'
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={
                                    resolve.processing ||
                                    (decision === 'write_off' &&
                                        (!hasEvidence || !approval.canApprove))
                                }
                            >
                                {decision === 'write_off'
                                    ? approval.required
                                        ? 'Aprobar y dar de baja'
                                        : 'Dar de baja'
                                    : 'Devolver al stock'}
                            </Button>
                            <div className="w-full">
                                <InputError
                                    message={resolveErrors.attachments}
                                />
                                <InputError message={resolveErrors.status} />
                                <InputError message={resolveErrors.lines} />
                                {decision === 'write_off' && (
                                    <p className="supply-note">
                                        {!hasEvidence
                                            ? 'Adjunta al menos una evidencia antes de dar de baja. '
                                            : ''}
                                        {approval.required
                                            ? approval.canApprove
                                                ? `Supera ${money(approval.threshold)}: al confirmar quedará registrada tu aprobación. `
                                                : `Supera ${money(approval.threshold)}: necesita la aprobación de un usuario autorizado. `
                                            : ''}
                                        La baja descuenta el stock de la
                                        cuarentena y no genera asiento contable.
                                    </p>
                                )}
                            </div>
                        </form>
                    </Panel>
                ) : (
                    <Panel title="Resolución">
                        <div className="supply-detail-grid !grid-cols-1">
                            <dl>
                                <div>
                                    <dt>Resultado</dt>
                                    <dd>
                                        {writeOffStatusLabels[writeOff.status]}
                                        {writeOff.resolution_warehouse
                                            ? ` → ${writeOff.resolution_warehouse.name}`
                                            : ''}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Resuelta</dt>
                                    <dd>
                                        {date(writeOff.resolved_at)}
                                        {writeOff.resolver
                                            ? ` · ${writeOff.resolver.name}`
                                            : ''}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Aprobada por</dt>
                                    <dd>
                                        {writeOff.approver?.name ??
                                            'No requería aprobación'}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Movimiento</dt>
                                    <dd>
                                        {writeOff.resolution_movement?.number ??
                                            '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Gestión del residuo</dt>
                                    <dd>
                                        {writeOff.disposal_reference ?? '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Observaciones</dt>
                                    <dd>{writeOff.resolution_notes ?? '—'}</dd>
                                </div>
                            </dl>
                        </div>
                    </Panel>
                )}
                {writeOff.status !== 'released' && (
                    <Panel title="Reclamación">
                        <form
                            className="supply-filters"
                            onSubmit={(event) => {
                                event.preventDefault();
                                claim.patch(`${base}/claim`, {
                                    preserveScroll: true,
                                });
                            }}
                        >
                            <label>
                                Reclamar a
                                <select
                                    value={claim.data.claim_party}
                                    onChange={(e) =>
                                        claim.setData(
                                            'claim_party',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">Sin reclamación</option>
                                    {options.claimParties.map((value) => (
                                        <option key={value} value={value}>
                                            {claimPartyLabels[value] ?? value}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            {claim.data.claim_party && (
                                <>
                                    <label>
                                        Referencia
                                        <Input
                                            required
                                            value={claim.data.claim_reference}
                                            placeholder="Nº de siniestro, RMA..."
                                            onChange={(e) =>
                                                claim.setData(
                                                    'claim_reference',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                claim.errors.claim_reference
                                            }
                                        />
                                    </label>
                                    <label>
                                        Estado
                                        <select
                                            value={claim.data.claim_status}
                                            onChange={(e) =>
                                                claim.setData(
                                                    'claim_status',
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            {options.claimStatuses.map(
                                                (value) => (
                                                    <option
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {claimStatusLabels[
                                                            value
                                                        ] ?? value}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </label>
                                    <label>
                                        Importe reclamado
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            value={claim.data.claimed_amount}
                                            onChange={(e) =>
                                                claim.setData(
                                                    'claimed_amount',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    {claim.data.claim_status === 'accepted' && (
                                        <label>
                                            Importe recuperado
                                            <Input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={
                                                    claim.data.recovered_amount
                                                }
                                                onChange={(e) =>
                                                    claim.setData(
                                                        'recovered_amount',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    claim.errors
                                                        .recovered_amount
                                                }
                                            />
                                        </label>
                                    )}
                                </>
                            )}
                            <Button
                                variant="outline"
                                type="submit"
                                disabled={claim.processing}
                            >
                                Guardar reclamación
                            </Button>
                            <p className="supply-note w-full">
                                El importe recuperado todavía no genera asiento:
                                comunícalo a la asesoría (indemnización como
                                ingreso excepcional o abono del proveedor).
                            </p>
                        </form>
                    </Panel>
                )}
            </PageShell>
        </>
    );
}
