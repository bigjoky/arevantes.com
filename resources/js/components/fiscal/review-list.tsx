import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { date, money } from '@/components/billing/workspace';
import { purchaseIssueLabels } from '@/components/tax/purchase-issue-labels';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';

export type ReviewRow = {
    key: string;
    group: 'ordinary' | 'doubtful' | 'special';
    class: string | null;
    blocks: boolean;
    number: string;
    party: string;
    date: string;
    direction: 'issued' | 'received';
    base: number;
    vat: number;
    deductible: number | null;
    href: string;
    revision: string | null;
    issues: string[];
};

const issueLabels: Record<string, string> = {
    exchange_rate_missing: 'Falta el tipo de cambio a euros',
    regime_intra_community: 'Compra a otro país de la UE',
    regime_reverse_charge: 'Inversión del sujeto pasivo',
    regime_import: 'Importación con DUA',
    review_stale: 'Ha cambiado después de revisarse',
    document_unidentified: 'No se reconoce el tipo de documento',
    customer_country_missing: 'Falta el país del cliente',
    customer_country_non_es: 'Cliente de fuera de España',
    rate_not_supported: 'Tipo de IVA poco habitual',
    zero_rate_unverified: 'Sin IVA: hay que saber si está exenta',
    rectification_unverified: 'Factura rectificativa',
    advance_indicator: 'Anticipo: revisa cuándo se cobró',
    event_evidence_stale: 'El expediente vinculado ha cambiado',
    event_evidence_unvalidated:
        'Tiene un expediente de anticipo o rectificación',
    period_unsupported: 'Periodo no disponible en la aplicación',
    accrual_unverified: 'Fecha de devengo sin comprobar',
    classification_unverified: 'Sin revisar',
};
const classLabels: Record<string, string> = {
    domestic_current: 'Gasto corriente',
    domestic_standard: 'Venta en España',
    not_deducted: 'Sin IVA que deducir',
};

/** Invoices without fiscal review: ordinary ones together, the rest one by one. */
export function ReviewList({
    rows,
    year,
    quarter,
    canReview,
}: {
    rows: ReviewRow[];
    year: number;
    quarter: number;
    canReview: boolean;
}) {
    const ordinary = rows.filter((row) => row.group === 'ordinary');
    const alone = rows.filter((row) => row.group !== 'ordinary');

    if (!rows.length) {
        return <p>No queda ninguna factura por revisar en este trimestre.</p>;
    }

    return (
        <div className="grid gap-6">
            {ordinary.length > 0 && (
                <Ordinary
                    key={ordinary.map((row) => row.key).join()}
                    rows={ordinary}
                    year={year}
                    quarter={quarter}
                    canReview={canReview}
                />
            )}
            {alone.length > 0 && <Alone rows={alone} />}
        </div>
    );
}

function Ordinary({
    rows,
    year,
    quarter,
    canReview,
}: {
    rows: ReviewRow[];
    year: number;
    quarter: number;
    canReview: boolean;
}) {
    const limited = rows.slice(0, 200);
    const [selected, setSelected] = useState<string[]>(
        limited.map((row) => row.key),
    );
    const [confirmed, setConfirmed] = useState(false);
    const form = useForm({});
    const chosen = limited.filter((row) => selected.includes(row.key));
    const toggle = (key: string) =>
        setSelected((keys) =>
            keys.includes(key)
                ? keys.filter((item) => item !== key)
                : [...keys, key],
        );

    return (
        <section aria-labelledby="ordinary-title">
            <h3 id="ordinary-title">Facturas corrientes ({rows.length})</h3>
            <p className="fiscal-note">
                Tienen los datos completos y un tratamiento habitual. Quita las
                que no debas confirmar ahora.
            </p>
            {rows.length > limited.length && (
                <p className="fiscal-note">
                    Se muestran las primeras {limited.length}. Al confirmarlas
                    aparecerán las demás.
                </p>
            )}
            <ul className="fiscal-review">
                {limited.map((row) => (
                    <li key={row.key}>
                        {canReview && (
                            <input
                                type="checkbox"
                                aria-label={`Confirmar ${row.number}`}
                                checked={selected.includes(row.key)}
                                onChange={() => toggle(row.key)}
                            />
                        )}
                        <Row row={row} note={classLabels[row.class ?? '']} />
                        <Link href={row.href}>Abrir</Link>
                    </li>
                ))}
            </ul>
            {canReview ? (
                <form
                    className="fiscal-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.transform(() => ({
                            year,
                            quarter,
                            confirmed,
                            documents: chosen.map((row) => ({
                                key: row.key,
                                revision: row.revision,
                            })),
                        }));
                        form.post('/tax/reviews', { preserveScroll: true });
                    }}
                >
                    <label className="fiscal-check">
                        <input
                            type="checkbox"
                            checked={confirmed}
                            onChange={(event) =>
                                setConfirmed(event.target.checked)
                            }
                        />
                        <span>
                            He comprobado que son operaciones en España sin
                            criterio de caja, que el IVA deducible es correcto y
                            que ninguna compra es un bien de inversión.
                        </span>
                    </label>
                    {Object.values(form.errors as Record<string, string>).map(
                        (error) => (
                            <p
                                key={error}
                                role="alert"
                                className="text-destructive"
                            >
                                {error}
                            </p>
                        ),
                    )}
                    <div>
                        <Button
                            disabled={
                                !confirmed || !chosen.length || form.processing
                            }
                        >
                            {chosen.length === 1
                                ? 'Confirmar 1 factura'
                                : `Confirmar ${chosen.length} facturas`}
                        </Button>
                    </div>
                </form>
            ) : (
                <p className="fiscal-note">Las confirma un administrador.</p>
            )}
        </section>
    );
}

function Alone({ rows }: { rows: ReviewRow[] }) {
    const { locale } = useLocale();

    return (
        <section aria-labelledby="alone-title">
            <h3 id="alone-title">Necesitan revisión propia ({rows.length})</h3>
            <ul className="fiscal-review">
                {rows.map((row) => (
                    <li key={row.key}>
                        <Row
                            row={row}
                            note={[
                                ...new Set(
                                    row.issues
                                        .filter(
                                            (issue) =>
                                                row.issues.length === 1 ||
                                                ![
                                                    'classification_unverified',
                                                    'accrual_unverified',
                                                ].includes(issue),
                                        )
                                        .map(
                                            (issue) =>
                                                issueLabels[issue] ??
                                                translate(
                                                    purchaseIssueLabels[
                                                        issue
                                                    ] ?? issue,
                                                    locale,
                                                ),
                                        ),
                                ),
                            ].join(' · ')}
                        />
                        <Link href={row.href}>Revisar</Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function Row({ row, note }: { row: ReviewRow; note?: string }) {
    return (
        <div>
            <strong>{row.number}</strong> · {row.party}
            <small>
                {row.direction === 'issued' ? 'Emitida' : 'Recibida'} el{' '}
                {date(row.date)} · base {money(row.base)} · IVA {money(row.vat)}
                {row.deductible !== null &&
                    row.deductible !== row.vat &&
                    ` · deducible ${money(row.deductible)}`}
            </small>
            {note && <small>{note}</small>}
        </div>
    );
}
