import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { base, money } from '../form';
import type { Movement } from '../form';
import { Shell, Errors, field, panel, casesBase } from './shared';
import type { CaseOptions } from './shared';
type Case = {
    id: number;
    reference: string;
    status: string;
    kind: string;
    responsible_id: number;
    description: string;
    available_documents: string | null;
    pending_documents: string | null;
    resolution: string | null;
    version: number;
    opened_at: string;
};
type Props = CaseOptions & {
    case: Case;
    movements: Movement[];
    accredited: boolean;
    proposals: {
        id: number;
        action: string;
        reason: string;
        recommendation: string;
        amount: string;
        created_at: string;
        created_by: number;
        responsible_id: number;
        affected_documents: { reference: string; type: string; id: number }[];
    }[];
    evidence: {
        id: number;
        economic_review_id: number;
        linked_type: string | null;
        linked_id: number | null;
        movement_attachment_id: number | null;
        duplicate_of: number | null;
        name: string | null;
        note: string;
        valid: boolean;
        correction_valid: boolean;
        download: string | null;
        created_at: string;
        created_by: number;
        document_snapshot: {
            reference: string;
            amount: string | null;
            date: string | null;
            difference: number | null;
        } | null;
    }[];
    events: {
        from: string | null;
        to: string | null;
        id: number;
        action: string;
        reason: string;
        name: string;
        created_at: string;
    }[];
    commissions: Record<
        string,
        {
            beneficiary: string;
            contract_valid: boolean;
            agreement: { id: number; version: number } | null;
            reference_amount: string | null;
            difference: number | null;
            reference_kind: string;
            missing: string[];
        }
    >;
    attachments: { id: number; economic_review_id: number; name: string }[];
};
const targets: Record<string, string[]> = {
    open: ['analysis', 'closed_no_adjustment'],
    analysis: ['closed_no_adjustment'],
    proposed: ['analysis', 'approved', 'closed_no_adjustment'],
    approved: ['analysis', 'pending_execution'],
    pending_execution: ['analysis', 'regularized'],
    regularized: ['analysis'],
    closed_no_adjustment: ['analysis'],
};
export default function Show(p: Props) {
    return <Content key={`${p.case.id}-${p.case.version}`} {...p} />;
}
function Content(p: Props) {
    const c = p.case;
    const closed = ['regularized', 'closed_no_adjustment'].includes(c.status);
    const common = {
        action_key: crypto.randomUUID(),
        version: c.version,
        reason: '',
    };
    const t = useForm({
        ...common,
        action: 'transition',
        target: targets[c.status]?.[0] ?? 'analysis',
    });
    const proposal = useForm({
        ...common,
        action_key: crypto.randomUUID(),
        action: 'proposal',
        proposal_action: 'request_document',
        amount: p.movements
            .reduce((n, m) => n + Number(m.amount), 0)
            .toFixed(2),
        responsible_id: c.responsible_id,
        recommendation: '',
        affected_documents: [] as {
            economic_review_id: number;
            type: string;
            id: number;
        }[],
    });
    const evidence = useForm({
        ...common,
        action_key: crypto.randomUUID(),
        action: 'evidence',
        economic_review_id: p.movements[0]?.id ?? 0,
        linked_type: '',
        linked_id: '',
        movement_attachment_id: '',
        duplicate_of: '',
        attachment: null as File | null,
    });
    const post = (e: FormEvent, f: typeof t) => {
        e.preventDefault();
        f.post(`${casesBase}/${c.id}`);
    };

    return (
        <Shell title={c.reference}>
            <section className={panel}>
                <div className="flex flex-wrap justify-between gap-3">
                    <h2 className="text-xl font-semibold">
                        {p.states[c.status]}
                    </h2>
                    <span>
                        {p.kinds[c.kind]} · versión {c.version}
                    </span>
                </div>
                <p className="break-words whitespace-pre-wrap">
                    {c.description}
                </p>
                <p>
                    Abierto: {new Date(c.opened_at).toLocaleString('es-ES')} ·
                    Responsable:{' '}
                    {p.owners.find((o) => o.id === c.responsible_id)?.name ??
                        `#${c.responsible_id}`}
                </p>
                <p>Disponible: {c.available_documents || 'Sin detalle'}</p>
                <p>Pendiente: {c.pending_documents || 'Sin detalle'}</p>
                {c.resolution && (
                    <p className="rounded border p-3">
                        Resolución: {c.resolution}
                    </p>
                )}
                {c.status === 'regularized' && (
                    <p className={p.accredited ? '' : 'text-destructive'}>
                        {p.accredited
                            ? 'Corrección acreditada con referencias vigentes.'
                            : 'La evidencia ha cambiado: requiere revisión y reapertura.'}
                    </p>
                )}
                <p className="text-sm text-muted-foreground">
                    El expediente no ejecuta correcciones ni crea facturas,
                    asientos o declaraciones. La aprobación administrativa no
                    equivale al cumplimiento de obligaciones tributarias.
                </p>
            </section>
            <section className={panel}>
                <h2 className="text-lg font-semibold">Movimientos de origen</h2>
                {p.movements.map((m) => (
                    <article
                        key={m.id}
                        className="min-w-0 space-y-2 rounded border p-3"
                    >
                        <Link
                            className="font-semibold break-words underline"
                            href={`${base}/${m.id}`}
                        >
                            #{m.id} · {m.concept}
                        </Link>
                        <p>
                            {m.type === 'in' ? 'Entrada' : 'Salida'} ·{' '}
                            {m.effective_date} · {money(m.amount)} ·{' '}
                            {m.third_party}
                        </p>
                        <p className="text-sm">
                            Instalación: {m.installation_id ?? 'sin asignar'} ·
                            Medio de pago: {m.method}
                        </p>
                        {p.commissions[m.id] && (
                            <div className="space-y-1 rounded bg-muted p-3 text-muted-foreground">
                                <p>
                                    Comisión · {p.commissions[m.id].beneficiary}
                                </p>
                                <p>
                                    Acuerdo:{' '}
                                    {p.commissions[m.id].agreement
                                        ? `#${p.commissions[m.id].agreement?.id}, versión ${p.commissions[m.id].agreement?.version}`
                                        : 'no acreditado'}{' '}
                                    ·{' '}
                                    {p.commissions[m.id].contract_valid
                                        ? 'vigente'
                                        : 'pendiente de revisión'}
                                </p>
                                <p>
                                    Referencia simulada:{' '}
                                    {p.commissions[m.id].reference_amount ===
                                    null
                                        ? 'sin simulación'
                                        : money(
                                              p.commissions[m.id]
                                                  .reference_amount ?? 0,
                                          )}{' '}
                                    · Diferencia:{' '}
                                    {p.commissions[m.id].difference === null
                                        ? 'no calculable'
                                        : money(
                                              p.commissions[m.id].difference ??
                                                  0,
                                          )}
                                </p>
                                <p>
                                    La simulación no es una liquidación aprobada
                                    ni una obligación de pago.
                                </p>
                                {p.commissions[m.id].missing.map((s) => (
                                    <p key={s}>{s}</p>
                                ))}
                            </div>
                        )}
                    </article>
                ))}
            </section>
            <div className="grid min-w-0 gap-5 xl:grid-cols-2">
                <section className={panel}>
                    <h2 className="text-lg font-semibold">
                        Propuestas y tratamiento recomendado
                    </h2>
                    {p.proposals.length === 0 && (
                        <p>Sin propuestas preparadas.</p>
                    )}
                    {p.proposals.map((v) => (
                        <article
                            className="space-y-2 rounded border p-3"
                            key={v.id}
                        >
                            <strong>
                                #{v.id} · {p.actions[v.action]}
                            </strong>
                            <p>{v.reason}</p>
                            <p className="whitespace-pre-wrap">
                                {v.recommendation}
                            </p>
                            <p>
                                {money(v.amount)} EUR · Responsable #
                                {v.responsible_id} · Autor #{v.created_by}
                            </p>
                            {v.affected_documents.map((d) => (
                                <p key={`${d.type}-${d.id}`}>
                                    {d.reference} · {d.type} #{d.id}
                                </p>
                            ))}
                            <p className="text-xs text-muted-foreground">
                                {new Date(v.created_at).toLocaleString('es-ES')}
                            </p>
                        </article>
                    ))}
                    {!closed && ['analysis', 'proposed'].includes(c.status) && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                proposal.post(`${casesBase}/${c.id}`);
                            }}
                            className="space-y-3"
                        >
                            <h3 className="font-semibold">
                                Preparar nueva propuesta
                            </h3>
                            <Errors errors={proposal.errors} />
                            <label className="block">
                                Acción recomendada
                                <select
                                    className={field}
                                    value={proposal.data.proposal_action}
                                    onChange={(e) =>
                                        proposal.setData(
                                            'proposal_action',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(p.actions).map(([k, l]) => (
                                        <option key={k} value={k}>
                                            {l}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="block">
                                Importe propuesto EUR
                                <input
                                    className={field}
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={proposal.data.amount}
                                    onChange={(e) =>
                                        proposal.setData(
                                            'amount',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="block">
                                Responsable de la acción
                                <select
                                    className={field}
                                    value={proposal.data.responsible_id}
                                    onChange={(e) =>
                                        proposal.setData(
                                            'responsible_id',
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {p.owners.map((o) => (
                                        <option key={o.id} value={o.id}>
                                            {o.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="block">
                                Motivo
                                <textarea
                                    required
                                    minLength={10}
                                    className={field}
                                    value={proposal.data.reason}
                                    onChange={(e) =>
                                        proposal.setData(
                                            'reason',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="block">
                                Tratamiento propuesto
                                <textarea
                                    required
                                    minLength={10}
                                    className={field}
                                    value={proposal.data.recommendation}
                                    onChange={(e) =>
                                        proposal.setData(
                                            'recommendation',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <fieldset className="space-y-2 rounded border p-3">
                                <legend>
                                    Documentos afectados (referencias
                                    existentes)
                                </legend>
                                {p.evidence
                                    .filter((e) => e.linked_type && e.linked_id)
                                    .map((e) => (
                                        <label
                                            className="flex items-start gap-2"
                                            key={e.id}
                                        >
                                            <input
                                                type="checkbox"
                                                checked={proposal.data.affected_documents.some(
                                                    (d) =>
                                                        d.economic_review_id ===
                                                            e.economic_review_id &&
                                                        d.type ===
                                                            e.linked_type &&
                                                        d.id === e.linked_id,
                                                )}
                                                onChange={(event) =>
                                                    proposal.setData(
                                                        'affected_documents',
                                                        event.target.checked
                                                            ? [
                                                                  ...proposal
                                                                      .data
                                                                      .affected_documents,
                                                                  {
                                                                      economic_review_id:
                                                                          e.economic_review_id,
                                                                      type: e.linked_type!,
                                                                      id: e.linked_id!,
                                                                  },
                                                              ]
                                                            : proposal.data.affected_documents.filter(
                                                                  (d) =>
                                                                      !(
                                                                          d.economic_review_id ===
                                                                              e.economic_review_id &&
                                                                          d.type ===
                                                                              e.linked_type &&
                                                                          d.id ===
                                                                              e.linked_id
                                                                      ),
                                                              ),
                                                    )
                                                }
                                            />
                                            <span>
                                                {e.document_snapshot?.reference}{' '}
                                                · movimiento #
                                                {e.economic_review_id}
                                            </span>
                                        </label>
                                    ))}
                                <p className="text-sm text-muted-foreground">
                                    Vincula primero las referencias oficiales en
                                    evidencias. Para solicitar documentación
                                    todavía inexistente, detállala en el
                                    tratamiento propuesto.
                                </p>
                            </fieldset>
                            <button
                                disabled={proposal.processing}
                                className="rounded bg-primary p-2 text-primary-foreground"
                            >
                                Preparar propuesta
                            </button>
                        </form>
                    )}
                </section>
                <section className={panel}>
                    <h2 className="text-lg font-semibold">
                        Documentos y evidencias privadas
                    </h2>
                    {p.evidence.length === 0 && (
                        <p>Sin evidencias vinculadas.</p>
                    )}
                    {p.evidence.map((v) => (
                        <article
                            className="space-y-2 rounded border p-3"
                            key={v.id}
                        >
                            <p>
                                Movimiento #{v.economic_review_id} ·{' '}
                                {v.valid
                                    ? 'Evidencia disponible'
                                    : 'Evidencia no vigente'}{' '}
                                ·{' '}
                                {v.correction_valid
                                    ? 'Corrección comprobada'
                                    : 'No acredita corrección contable'}
                            </p>
                            {v.document_snapshot && (
                                <p>
                                    {v.document_snapshot.reference} · fecha{' '}
                                    {v.document_snapshot.date || 'sin fecha'} ·
                                    importe{' '}
                                    {v.document_snapshot.amount === null
                                        ? 'manual'
                                        : money(
                                              v.document_snapshot.amount,
                                          )}{' '}
                                    · diferencia{' '}
                                    {v.document_snapshot.difference === null
                                        ? 'revisión manual'
                                        : money(v.document_snapshot.difference)}
                                </p>
                            )}
                            {v.duplicate_of && (
                                <Link
                                    className="underline"
                                    href={`${base}/${v.duplicate_of}`}
                                >
                                    Duplicado identificado #{v.duplicate_of}
                                </Link>
                            )}
                            {v.movement_attachment_id && (
                                <a
                                    className="underline"
                                    href={`${base}/${v.economic_review_id}/attachments/${v.movement_attachment_id}`}
                                >
                                    Consultar adjunto del movimiento
                                </a>
                            )}
                            {v.download && (
                                <a className="underline" href={v.download}>
                                    {v.name}
                                </a>
                            )}
                            <p className="whitespace-pre-wrap">{v.note}</p>
                            <p className="text-xs">
                                Autor #{v.created_by} ·{' '}
                                {new Date(v.created_at).toLocaleString('es-ES')}
                            </p>
                        </article>
                    ))}
                    {!closed && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                evidence.post(`${casesBase}/${c.id}`, {
                                    forceFormData: true,
                                });
                            }}
                            className="space-y-3"
                        >
                            <h3 className="font-semibold">
                                Vincular evidencia
                            </h3>
                            <Errors errors={evidence.errors} />
                            <label className="block">
                                Movimiento
                                <select
                                    className={field}
                                    value={evidence.data.economic_review_id}
                                    onChange={(e) =>
                                        evidence.setData(
                                            'economic_review_id',
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {p.movements.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            #{m.id} · {m.concept}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <div className="grid min-w-0 gap-3 sm:grid-cols-2">
                                <label>
                                    Documento oficial
                                    <select
                                        className={field}
                                        value={evidence.data.linked_type}
                                        onChange={(e) =>
                                            evidence.setData(
                                                'linked_type',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            Sin referencia oficial
                                        </option>
                                        {Object.entries({
                                            sale: 'Factura emitida',
                                            expense: 'Gasto',
                                            purchase: 'Factura proveedor',
                                            receipt: 'Cobro',
                                            payment: 'Pago',
                                            entry: 'Asiento',
                                        }).map(([k, l]) => (
                                            <option key={k} value={k}>
                                                {l}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label>
                                    Identificador existente
                                    <input
                                        className={field}
                                        type="number"
                                        min="1"
                                        value={evidence.data.linked_id}
                                        onChange={(e) =>
                                            evidence.setData(
                                                'linked_id',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </div>
                            <label className="block">
                                Adjunto privado existente
                                <select
                                    className={field}
                                    value={evidence.data.movement_attachment_id}
                                    onChange={(e) =>
                                        evidence.setData(
                                            'movement_attachment_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">Ninguno</option>
                                    {p.attachments
                                        .filter(
                                            (a) =>
                                                a.economic_review_id ===
                                                evidence.data
                                                    .economic_review_id,
                                        )
                                        .map((a) => (
                                            <option key={a.id} value={a.id}>
                                                {a.name}
                                            </option>
                                        ))}
                                </select>
                            </label>
                            <label className="block">
                                O aportar justificante real
                                <input
                                    className={field}
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    onChange={(e) =>
                                        evidence.setData(
                                            'attachment',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                            </label>
                            <label className="block">
                                Movimiento duplicado identificado (opcional)
                                <input
                                    className={field}
                                    type="number"
                                    min="1"
                                    value={evidence.data.duplicate_of}
                                    onChange={(e) =>
                                        evidence.setData(
                                            'duplicate_of',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="block">
                                Qué acredita y motivo
                                <textarea
                                    required
                                    minLength={10}
                                    className={field}
                                    value={evidence.data.reason}
                                    onChange={(e) =>
                                        evidence.setData(
                                            'reason',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <button
                                disabled={evidence.processing}
                                className="rounded bg-primary p-2 text-primary-foreground"
                            >
                                Añadir evidencia
                            </button>
                        </form>
                    )}
                </section>
            </div>
            <section className={panel}>
                <h2 className="text-lg font-semibold">
                    Decisión y cambio de estado
                </h2>
                <p className="text-sm">
                    Volver a análisis conserva las propuestas y decisiones. Los
                    cierres solo pueden rectificarse mediante reapertura
                    motivada.
                </p>
                <form
                    onSubmit={(e) => post(e, t)}
                    className="max-w-2xl space-y-3"
                >
                    <Errors errors={t.errors} />
                    <label className="block">
                        Destino
                        <select
                            className={field}
                            value={t.data.target}
                            onChange={(e) =>
                                t.setData('target', e.target.value)
                            }
                        >
                            {(targets[c.status] ?? [])
                                .filter(
                                    (k) =>
                                        p.canDecide ||
                                        (!closed &&
                                            ![
                                                'approved',
                                                'regularized',
                                                'closed_no_adjustment',
                                            ].includes(k)),
                                )
                                .map((k) => (
                                    <option key={k} value={k}>
                                        {p.states[k]}
                                    </option>
                                ))}
                        </select>
                    </label>
                    <label className="block">
                        Motivo y decisión
                        <textarea
                            required
                            minLength={10}
                            className={field}
                            value={t.data.reason}
                            onChange={(e) =>
                                t.setData('reason', e.target.value)
                            }
                        />
                    </label>
                    <button
                        disabled={t.processing || (!p.canDecide && closed)}
                        className="rounded bg-primary p-2 text-primary-foreground"
                    >
                        Registrar decisión
                    </button>
                </form>
            </section>
            <section className={panel}>
                <h2 className="text-lg font-semibold">Historial cronológico</h2>
                {p.events.map((e) => (
                    <article key={e.id} className="border-l-2 pl-4">
                        <p className="text-sm text-muted-foreground">
                            {new Date(e.created_at).toLocaleString('es-ES')} ·{' '}
                            {e.name} ·{' '}
                            {{
                                opened: 'Apertura',
                                transition: 'Decisión',
                                proposal: 'Propuesta preparada',
                                evidence: 'Evidencia vinculada',
                            }[e.action] ?? e.action}
                            {e.to && (
                                <span className="block">
                                    {e.from ? `${p.states[e.from]} → ` : ''}
                                    {p.states[e.to]}
                                </span>
                            )}
                        </p>
                        <p className="break-words whitespace-pre-wrap">
                            {e.reason}
                        </p>
                    </article>
                ))}
            </section>
        </Shell>
    );
}
