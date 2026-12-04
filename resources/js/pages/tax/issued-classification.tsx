import { Head, Link, useForm } from '@inertiajs/react';

type Props = {
    document: { id: number; number: string; type: string; issue_date: string };
    revision: string;
    available: boolean;
    review: {
        accrued_on: string;
        source_reference: string;
        reason: string;
        reviewed_at: string;
        reviewed_by: string | null;
        current: boolean;
    } | null;
    history: {
        id: number;
        version: string;
        operation_class: string;
        accrued_on: string;
        source_reference: string;
        reason: string;
        reviewed_at: string;
        reviewed_by: string | null;
        reviewed_by_id: number;
        confirmation: Record<string, boolean>;
        fingerprint: string;
        evidence_snapshot: Record<string, unknown>;
        current: boolean;
    }[];
};

export default function IssuedClassification({
    document,
    revision,
    available,
    review,
    history,
}: Props) {
    const form = useForm({
        revision,
        accrued_on: '',
        source_reference: '',
        reason: '',
        confirmed: false,
    });

    return (
        <main className="mx-auto flex max-w-3xl flex-col gap-5 p-4">
            <Head title="Revisión fiscal de factura emitida" />
            <h1 className="text-xl font-semibold">
                Revisión fiscal de factura emitida
            </h1>
            <p>
                <Link className="underline" href={`/sales/${document.id}`}>
                    {document.number}
                </Link>{' '}
                · {document.issue_date?.slice(0, 10)}
            </p>
            <p>
                Revisión limitada a factura ordinaria interior sujeta a IVA, sin
                anticipos ni rectificaciones y con devengo en el trimestre de
                emisión. La persona revisora debe verificar el lugar de
                tributación, el devengo y la documentación; esta revisión no
                prepara una declaración.
            </p>
            {review && (
                <p>
                    Última revisión:{' '}
                    {review.current
                        ? 'evidencia vigente'
                        : 'evidencia modificada, revisión pendiente'}{' '}
                    · Devengo {review.accrued_on} · {review.source_reference} ·{' '}
                    {review.reason} · {review.reviewed_by ?? '—'} ·{' '}
                    {new Date(review.reviewed_at).toLocaleString()}
                </p>
            )}
            {history.length > 0 && (
                <section
                    className="grid gap-3"
                    aria-labelledby="review-history-title"
                >
                    <h2
                        id="review-history-title"
                        className="text-lg font-semibold"
                    >
                        Historial de revisiones
                    </h2>
                    {history.map((item) => (
                        <details className="rounded border p-3" key={item.id}>
                            <summary className="cursor-pointer">
                                {item.reviewed_at} · {item.reviewed_by ?? '—'}{' '}
                                (#{item.reviewed_by_id}) ·{' '}
                                {item.current
                                    ? 'evidencia vigente'
                                    : 'evidencia obsoleta'}{' '}
                                · {item.fingerprint.slice(0, 12)}
                            </summary>
                            <dl className="mt-3 grid gap-2 text-sm">
                                <div>
                                    <dt className="font-medium">Versión</dt>
                                    <dd>{item.version}</dd>
                                </div>
                                <div>
                                    <dt className="font-medium">
                                        Clasificación
                                    </dt>
                                    <dd>{item.operation_class}</dd>
                                </div>
                                <div>
                                    <dt className="font-medium">Devengo</dt>
                                    <dd>{item.accrued_on}</dd>
                                </div>
                                <div>
                                    <dt className="font-medium">Referencia</dt>
                                    <dd>{item.source_reference}</dd>
                                </div>
                                <div>
                                    <dt className="font-medium">Motivo</dt>
                                    <dd>{item.reason}</dd>
                                </div>
                                <div>
                                    <dt className="font-medium">
                                        Confirmaciones
                                    </dt>
                                    <dd>
                                        {Object.entries(item.confirmation)
                                            .filter(([, accepted]) => accepted)
                                            .map(([key]) => key)
                                            .join(', ') || '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium">
                                        Huella SHA-256
                                    </dt>
                                    <dd className="break-all">
                                        {item.fingerprint}
                                    </dd>
                                </div>
                            </dl>
                            <pre className="mt-3 max-h-80 overflow-auto rounded bg-muted p-3 text-xs">
                                {JSON.stringify(
                                    item.evidence_snapshot,
                                    null,
                                    2,
                                )}
                            </pre>
                        </details>
                    ))}
                </section>
            )}
            {!available ? (
                <p>
                    La revisión aún no está disponible: falta preparar su
                    almacenamiento local.
                </p>
            ) : (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(`/tax/issued/${document.id}/classification`);
                    }}
                    className="grid gap-4"
                >
                    <label>
                        Fecha de devengo acreditada
                        <input
                            className="block w-full rounded border p-2"
                            type="date"
                            value={form.data.accrued_on}
                            required
                            onChange={(event) =>
                                form.setData('accrued_on', event.target.value)
                            }
                        />
                    </label>
                    <label>
                        Referencia documental
                        <input
                            className="block w-full rounded border p-2"
                            value={form.data.source_reference}
                            maxLength={255}
                            required
                            onChange={(event) =>
                                form.setData(
                                    'source_reference',
                                    event.target.value,
                                )
                            }
                        />
                    </label>
                    <label>
                        Motivo y comprobaciones
                        <textarea
                            className="block w-full rounded border p-2"
                            value={form.data.reason}
                            maxLength={1000}
                            required
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                        />
                    </label>
                    <label>
                        <input
                            type="checkbox"
                            checked={form.data.confirmed}
                            required
                            onChange={(event) =>
                                form.setData('confirmed', event.target.checked)
                            }
                        />{' '}
                        Confirmo haber revisado la operación, su localización,
                        devengo y ausencia de anticipos o rectificación.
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
                        type="submit"
                        disabled={form.processing}
                        className="rounded border px-4 py-2"
                    >
                        Guardar revisión
                    </button>
                </form>
            )}
        </main>
    );
}
