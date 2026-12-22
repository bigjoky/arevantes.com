import { Head, Link } from '@inertiajs/react';
import { base, money, MovementForm } from './form';
import type { Movement, Options } from './form';
type Props = Options & {
    commission: {
        beneficiary: string | null;
        contract_valid: boolean;
        agreement: {
            id: number;
            agreement_id: number;
            version: number;
            status: string;
            from: string;
            until: string | null;
        } | null;
        reference_date: string;
        reference_amount: string | null;
        difference: number | null;
        missing: string[];
        simulation: {
            amount: string | null;
            version: number;
            mode: string;
            invoice: string;
        } | null;
        receipt_reference: string | null;
        funding_source: string | null;
        fiscal_reference: string | null;
    } | null;
    movement: Movement;
    installationDocuments: {
        type: string;
        id: number;
        reference: string;
        date: string;
        amount: string;
    }[];
    installationReview: {
        incoming: number;
        outgoing: number;
        reconciled: number;
        pending: number;
        discrepancies: number;
    };
    verification: {
        document: {
            reference: string;
            date: string;
            amount: string | null;
            difference: number | null;
        } | null;
        error: string | null;
        valid: boolean;
        evidence: Record<string, unknown>;
        documentation: boolean;
        reconciliation: boolean;
        accounting: boolean;
        regularization: boolean;
        discrepancy: boolean;
    };
    linkedRecord: Record<string, string> | null;
    events: {
        id: number;
        actor: string;
        action: string;
        snapshot: string;
        created_at: string;
    }[];
    attachments: { id: number; name: string; sha256: string }[];
    sales: {
        id: number;
        number: string;
        type: string;
        status: string;
        amount: string;
        paid_amount: string;
    }[];
    related: Movement[];
    duplicates: Movement[];
};
export default function Show(p: Props) {
    const m = p.movement;
    const incoming = p.related
        .filter(
            (x) =>
                x.type === 'in' &&
                !['regularized', 'discarded'].includes(x.status),
        )
        .reduce((n, x) => n + Number(x.amount), 0);
    const invoiced = p.sales
        .filter(
            (x) =>
                x.type === 'invoice' &&
                x.status !== 'draft' &&
                x.status !== 'cancelled',
        )
        .reduce((n, x) => n + Number(x.amount), 0);

    return (
        <>
            <Head title={`CTRL-${m.id}`} />
            <div className="bg-background p-4 text-foreground">
                <Link
                    className="underline"
                    href={`${base}/cases/create?movement_id=${p.movement.id}`}
                >
                    Abrir expediente de regularización
                </Link>
            </div>
            <div className="mx-auto w-full max-w-5xl space-y-6 bg-background p-4 text-foreground md:p-8">
                <Link href={base}>← Volver al registro</Link>
                <h1 className="text-2xl font-semibold">
                    CTRL-{m.id} · {m.concept}
                </h1>
                <p className="text-sm break-all text-muted-foreground">
                    Identificador: {m.operation_key} · Registrado:{' '}
                    {m.created_at} · Fecha efectiva:{' '}
                    {m.effective_date.slice(0, 10)}
                </p>
                {p.commission && (
                    <section className="space-y-3 rounded-xl border bg-card p-5 text-card-foreground">
                        <h2 className="text-lg font-semibold">
                            Comisión comercial · consulta privada
                        </h2>
                        <p>
                            Beneficiario: {p.commission.beneficiary} ·
                            desembolso {money(m.amount)} ·{' '}
                            {m.effective_date.slice(0, 10)}
                        </p>
                        <p>
                            {p.commission.agreement
                                ? `Acuerdo #${p.commission.agreement.agreement_id}, versión ${p.commission.agreement.version} (#${p.commission.agreement.id}) · ${p.commission.contract_valid ? 'aplicable' : 'no aplicable: pendiente de revisión'}`
                                : 'Sin acuerdo válido: pendiente de revisión'}
                        </p>
                        <p>
                            Referencia contractual:{' '}
                            {p.commission.reference_date} ·{' '}
                            {m.installation_id
                                ? `Instalación #${m.installation_id}`
                                : 'Sin instalación'}{' '}
                            {m.commission_details?.opportunity_id
                                ? `· Oportunidad #${m.commission_details.opportunity_id}`
                                : ''}
                        </p>
                        <p>
                            Referencia simulada:{' '}
                            {p.commission.reference_amount === null
                                ? 'No disponible / no comparable'
                                : money(p.commission.reference_amount)}{' '}
                            · diferencia{' '}
                            {p.commission.difference === null
                                ? 'Sin base comparable'
                                : money(p.commission.difference)}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            Referencia de simulación, nunca liquidación aprobada
                            ni deuda exigible. No se suma al desembolso ni
                            acredita su pago o tributación.
                        </p>
                        {p.commission.simulation && (
                            <p>
                                Factura origen:{' '}
                                {p.commission.simulation.invoice} · modalidad{' '}
                                {p.commission.simulation.mode} · versión de
                                regla simulada {p.commission.simulation.version}
                            </p>
                        )}
                        {p.commission.missing.map((text) => (
                            <p
                                key={text}
                                className="text-sm text-amber-700 dark:text-amber-300"
                            >
                                {text}
                            </p>
                        ))}
                        <p>
                            Recepción:{' '}
                            {p.commission.receipt_reference ||
                                'Pendiente de evidencia'}{' '}
                            · Fondos:{' '}
                            {p.commission.funding_source ||
                                'Origen sin identificar'}
                        </p>
                        <p>
                            Tratamiento fiscal:{' '}
                            {p.commission.fiscal_reference ||
                                'Pendiente de revisión acreditada'}
                        </p>
                    </section>
                )}
                <section className="space-y-3 rounded-xl border p-5">
                    <h2 className="font-semibold">
                        Instalación y documentos existentes
                    </h2>
                    {m.installation_id ? (
                        <>
                            <Link
                                className="underline"
                                href={`/execution/projects/${m.installation_id}`}
                            >
                                #{m.installation_id} ·{' '}
                                {m.installation?.project_reference}
                            </Link>
                            <p>
                                Cliente:{' '}
                                {m.installation?.customer?.company_name ||
                                    [
                                        m.installation?.customer?.first_name,
                                        m.installation?.customer?.last_name,
                                    ]
                                        .filter(Boolean)
                                        .join(' ') ||
                                    'Sin cliente vinculado'}
                            </p>
                            {p.sales.map((d) => (
                                <p key={d.id}>
                                    {d.number || `Documento #${d.id}`} ·{' '}
                                    {d.type} · {d.status} · {money(d.amount)} ·
                                    Cobrado: {money(d.paid_amount)}
                                </p>
                            ))}
                            {!p.sales.length && (
                                <p>Sin documentos de venta relacionados.</p>
                            )}
                            <p>
                                CTRL-01 instalación: entradas{' '}
                                {money(p.installationReview.incoming)} · salidas{' '}
                                {money(p.installationReview.outgoing)} ·
                                conciliadas {p.installationReview.reconciled} ·
                                pendientes {p.installationReview.pending} ·
                                discrepancias{' '}
                                {p.installationReview.discrepancies}. Son
                                volúmenes de revisión, no saldos.
                            </p>
                            <p>
                                Entradas pendientes del registro:{' '}
                                {money(incoming)} · Facturas existentes:{' '}
                                {money(invoiced)}.
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Son conjuntos distintos y pueden solaparse. No
                                se calcula una deuda ni un ingreso omitido a
                                partir de su diferencia. Investiga cada
                                discrepancia y los cobros vinculados.
                            </p>
                            {p.related.map((x) => (
                                <p key={x.id}>
                                    <Link
                                        className="underline"
                                        href={`${base}/${x.id}`}
                                    >
                                        CTRL-{x.id}
                                    </Link>{' '}
                                    · {x.concept} · {money(x.amount)} ·{' '}
                                    {p.states[x.status]}
                                </p>
                            ))}
                        </>
                    ) : (
                        <p>Sin instalación vinculada.</p>
                    )}
                    <p>
                        Registro vinculado:{' '}
                        {p.linkedRecord
                            ? `${p.linkedRecord.reference || 'Registro'} · ${p.linkedRecord.status || 'Pendiente de revisión'}`
                            : 'Ninguno'}
                    </p>
                </section>
                {m.installation_id && (
                    <section className="space-y-3 rounded-xl border p-5">
                        <h2 className="font-semibold">
                            Documentación económica de la instalación
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Hasta 20 registros recientes por tipo. Facturas,
                            cobros y pagos son conjuntos distintos; no se suman
                            entre sí. Los identificadores permiten continuar la
                            vinculación desde el formulario.
                        </p>
                        {p.installationDocuments.map((d) => (
                            <p key={`${d.type}-${d.id}`} className="text-sm">
                                {
                                    (
                                        {
                                            sale: 'Factura emitida',
                                            purchase: 'Factura de proveedor',
                                            expense: 'Gasto',
                                            receipt: 'Cobro',
                                            payment: 'Pago',
                                        } as Record<string, string>
                                    )[d.type]
                                }{' '}
                                #{d.id} · {d.reference} · {d.date} ·{' '}
                                {money(d.amount)}
                            </p>
                        ))}
                        {!p.installationDocuments.length && (
                            <p>Sin documentación económica relacionada.</p>
                        )}
                    </section>
                )}
                <section className="space-y-3 rounded-xl border bg-card p-5 text-card-foreground">
                    <h2 className="font-semibold">Conciliación documental</h2>
                    <p>
                        Origen CTRL-{m.id} · {m.effective_date.slice(0, 10)} ·{' '}
                        {money(m.amount)}
                    </p>
                    {p.verification.document ? (
                        <>
                            <p>
                                Documento: {p.verification.document.reference} ·{' '}
                                {p.verification.document.date} ·{' '}
                                {p.verification.document.amount === null
                                    ? 'Asiento: importe no comparable automáticamente'
                                    : money(p.verification.document.amount)}
                            </p>
                            <p>
                                Diferencia del par:{' '}
                                {p.verification.document.difference === null
                                    ? 'Revisión manual'
                                    : money(p.verification.document.difference)}
                                . No representa deuda ni ingreso omitido.
                            </p>
                        </>
                    ) : (
                        <p>
                            {p.verification.error ||
                                'Sin documento compatible vinculado.'}
                        </p>
                    )}
                    <p>
                        Documentación:{' '}
                        {p.verification.documentation
                            ? 'Comprobada'
                            : 'Pendiente'}{' '}
                        · Conciliación:{' '}
                        {p.verification.reconciliation
                            ? 'Verificada'
                            : 'Pendiente'}{' '}
                        · Revisión contable:{' '}
                        {p.verification.accounting ? 'Acreditada' : 'Pendiente'}{' '}
                        · Regularización:{' '}
                        {p.verification.regularization
                            ? 'Acreditada'
                            : 'Pendiente'}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Importes iguales no acreditan conciliación. Revisa
                        tercero, instalación y naturaleza. Cualquier cambio del
                        vínculo o de los datos comprobados invalida las etapas;
                        una discrepancia impide confirmar conciliación.
                    </p>
                    <details>
                        <summary>
                            Responsables, fechas y decisiones persistidas
                        </summary>
                        <ul className="mt-3 space-y-3 text-sm">
                            {Object.entries(p.verification.evidence)
                                .filter(
                                    ([, value]) =>
                                        value &&
                                        typeof value === 'object' &&
                                        'at' in value,
                                )
                                .map(([stage, value]) => {
                                    const evidence = value as {
                                        name?: string;
                                        user_id: number;
                                        at: string;
                                        reason: string;
                                    };

                                    return (
                                        <li key={stage}>
                                            <strong>
                                                {
                                                    (
                                                        {
                                                            documentation:
                                                                'Documentación comprobada',
                                                            reconciliation:
                                                                'Conciliación verificada',
                                                            accounting:
                                                                'Revisión contable/fiscal',
                                                            regularization:
                                                                'Regularización acreditada',
                                                        } as Record<
                                                            string,
                                                            string
                                                        >
                                                    )[stage]
                                                }
                                            </strong>
                                            <p>
                                                {evidence.name ||
                                                    `Usuario #${evidence.user_id}`}{' '}
                                                ·{' '}
                                                {new Date(
                                                    evidence.at,
                                                ).toLocaleString('es-ES')}
                                            </p>
                                            <p>{evidence.reason}</p>
                                        </li>
                                    );
                                })}
                        </ul>
                    </details>
                </section>
                {!!p.duplicates.length && (
                    <section className="rounded-xl border border-amber-500 p-4">
                        <h2>Posibles duplicados por tipo, fecha e importe</h2>
                        {p.duplicates.map((d) => (
                            <p key={d.id}>
                                <Link href={`${base}/${d.id}`}>
                                    CTRL-{d.id} · {d.concept}
                                </Link>
                            </p>
                        ))}
                    </section>
                )}
                <section className="space-y-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Revisar movimiento</h2>
                    <p className="text-sm text-muted-foreground">
                        Toda modificación requiere motivo y conserva el
                        historial. Vincular un documento no acredita su
                        conciliación. La regularización requiere vínculo
                        verificable o decisión documentada.
                    </p>
                    <MovementForm key={m.version} {...p} />
                </section>
                <section className="space-y-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Documentación privada</h2>
                    {!p.attachments.length && <p>Sin adjuntos.</p>}
                    {p.attachments.map((a) => (
                        <div key={a.id}>
                            <a
                                className="underline"
                                href={`${base}/${m.id}/attachments/${a.id}`}
                            >
                                {a.name}
                            </a>
                            <p className="text-xs break-all">
                                SHA-256: {a.sha256}
                            </p>
                        </div>
                    ))}
                </section>
                <section className="space-y-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Historial</h2>
                    {p.events.map((e) => (
                        <details className="rounded border p-3" key={e.id}>
                            <summary>
                                {e.created_at} · {e.actor} · {e.action}
                            </summary>
                            <pre className="mt-3 overflow-auto text-xs break-all whitespace-pre-wrap">
                                {JSON.stringify(
                                    typeof e.snapshot === 'string'
                                        ? JSON.parse(e.snapshot)
                                        : e.snapshot,
                                    null,
                                    2,
                                )}
                            </pre>
                        </details>
                    ))}
                </section>
            </div>
        </>
    );
}
