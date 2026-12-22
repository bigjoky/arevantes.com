import '@/../css/fiscal.css';
import { Head, Link, router } from '@inertiajs/react';
import { ReviewList } from '@/components/fiscal/review-list';
import type { ReviewRow } from '@/components/fiscal/review-list';
import { VatTabs } from '@/components/fiscal/shared';
import { purchaseIssueLabels } from '@/components/tax/purchase-issue-labels';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';

type Evidence = {
    source_type: string;
    source_id: number;
    number: string;
    date: string;
    party: string;
    base: number;
    vat: number;
    deductible_vat?: number | null;
    fiscal_issues?: string[];
    event_evidence_cases?: {
        case_id: number;
        event_type: string;
        version: number;
        status: string;
        gaps: string[];
    }[];
    review_current?: boolean;
    registered_on?: string | null;
    deduction_year?: number | null;
    deduction_quarter?: number | null;
};
type Group = {
    base_box: string;
    rate_box: string | null;
    vat_box: string;
    rate: number | null;
    base: number | null;
    vat: number | null;
    documents: Evidence[];
};
type Preview = {
    period: { year: number; quarter: number };
    version: string | null;
    source: string | null;
    regulatory_context: {
        status: string;
        source: string | null;
        casillas?: string;
        changes: { id: string; calculable: boolean; missing_data?: string[] }[];
    };
    supported: boolean;
    ready: boolean;
    special_payment_deduction: {
        box: string;
        status: 'unavailable';
        amount: null;
        reason: string;
        source: string;
    } | null;
    groups: Group[];
    pendingIssued: Evidence[];
    issuedDiagnostics: (Evidence & { candidate: boolean })[];
    pendingReceived: Evidence[];
    deferredReceived: Evidence[];
    deductions: {
        base_box: string;
        vat_box: string;
        operation_class: string;
        base: number | null;
        vat: number | null;
        documents: Evidence[];
    }[];
};

const issuedIssueLabels: Record<string, string> = {
    review_stale: 'Fiscal review evidence has changed',
    classification_unverified: 'Fiscal classification has not been verified',
    accrual_unverified: 'Accrual date and treatment require review',
    period_unsupported: 'No validated box design exists for this period',
    document_unidentified: 'Document type or source is unavailable',
    customer_country_missing: 'Customer country is missing',
    customer_country_non_es: 'Customer country is not Spain',
    rate_not_supported: 'VAT rate is outside the preliminary candidate scope',
    zero_rate_unverified:
        '0 % rate: zero-rated or exempt supply not verified (boxes 150-152 not calculated)',
    rectification_unverified:
        'Rectification cause and treatment require review',
    advance_indicator: 'Advance indicator: review payment and accrual dates',
    event_evidence_stale:
        'Linked event evidence has changed; review its latest version',
    event_evidence_unvalidated:
        'An evidence-only event case is linked; it does not validate treatment or assign a tax period',
};

const deductionLabels: Record<string, string> = {
    domestic_current: 'Domestic current goods and services',
    domestic_investment: 'Domestic investment goods',
};

const isExpense = (row: Evidence) => row.source_type === 'expense';
const isPurchase = (row: Evidence) => row.source_type === 'purchase_document';

type Reconciliation = {
    matches: boolean;
    pending_rows: number;
    rows: {
        direction: string;
        candidate_vat: number | null;
        book_vat: number | null;
        ledger_vat: number | null;
        book_difference: number | null;
        ledger_difference: number | null;
        unexplained_difference: number | null;
    }[];
    differences: {
        source_type: string;
        source_id: number;
        number: string;
        difference: number;
        reason: string;
    }[];
};
const reconciliationReasons: Record<string, string> = {
    added_period: 'Included from another invoice period',
    deferred_period: 'Assigned to another deduction period',
    pending_review: 'Not included: fiscal review pending',
    quota_difference: 'Documentary deductible quota difference',
};
const reconciliationDirections: Record<string, string> = {
    output: 'Output VAT',
    input: 'Deductible VAT',
};
const savedTotalLabels: Record<string, string> = {
    output: 'Output VAT',
    input: 'Deductible VAT',
    net: 'Provisional VAT balance, not box 71',
};
type SavedComparison = {
    id: number;
    status: string;
    protected: boolean;
    evidence_available: boolean;
    books_unchanged: boolean;
    totals: {
        key: string;
        saved: number | null;
        candidate: number | null;
        difference: number | null;
    }[];
    book_changes: {
        counts: { added: number; removed: number; modified: number };
        truncated: boolean;
        documents: {
            key: string;
            kind: string;
            before: { number: string } | null;
            after: { number: string } | null;
        }[];
    } | null;
};
const savedChangeLabels: Record<string, string> = {
    added: 'Added document',
    removed: 'Removed document',
    modified: 'Modified document',
};

export default function Model303({
    preview,
    census,
    reconciliation,
    savedComparison,
    canFile,
    review,
}: {
    canFile: boolean;
    review: ReviewRow[];
    preview: Preview;
    reconciliation: Reconciliation;
    savedComparison: SavedComparison | null;
    census: {
        current: boolean;
        supported: boolean;
        author: string | null;
        version_id: number | null;
    };
}) {
    const { locale } = useLocale();
    const t = (key: string) => translate(key, locale);
    const amount = (value: number | null) =>
        value === null
            ? t('Pending classification')
            : new Intl.NumberFormat(locale, {
                  style: 'currency',
                  currency: 'EUR',
              }).format(value);
    const navigate = (year: number, quarter: number) =>
        router.get('/tax/models/303', { year, quarter });

    return (
        <>
            <Head title={t('Model 303')} />
            <main className="fiscal-workspace fiscal-mobile07 flex flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">
                        {t('Model 303 boxes and review')}
                    </h1>
                </header>
                <VatTabs
                    current="boxes"
                    year={preview.period.year}
                    quarter={preview.period.quarter}
                    canManage
                    canFile={canFile}
                />
                <div className="flex flex-wrap items-end gap-3">
                    <label className="grid gap-1 text-sm">
                        {t('Year')}
                        <Input
                            type="number"
                            min={2020}
                            max={2100}
                            className="w-28"
                            defaultValue={preview.period.year}
                            key={preview.period.year}
                            onBlur={(event) => {
                                const year = Number(event.target.value);

                                if (
                                    Number.isInteger(year) &&
                                    year >= 2020 &&
                                    year <= 2100 &&
                                    year !== preview.period.year
                                ) {
                                    navigate(year, preview.period.quarter);
                                }
                            }}
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        {t('Quarter')}
                        <select
                            className="h-9 rounded-md border bg-background px-3"
                            value={preview.period.quarter}
                            onChange={(event) =>
                                navigate(
                                    preview.period.year,
                                    Number(event.target.value),
                                )
                            }
                        >
                            {[1, 2, 3, 4].map((quarter) => (
                                <option key={quarter} value={quarter}>
                                    {quarter}T
                                </option>
                            ))}
                        </select>
                    </label>
                    {preview.source ? (
                        <a
                            href={preview.source}
                            target="_blank"
                            rel="noreferrer"
                            className="text-sm underline"
                        >
                            {t('AEAT instructions')}
                        </a>
                    ) : null}
                </div>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Amounts calculated from the reviewed invoices. The final result and the amount carried forward are completed in the filing step.',
                    )}
                </p>
                {(!census.current || !census.supported) && (
                    <p className="fiscal-alert">
                        {t(
                            census.current
                                ? 'The reviewed census data is outside what the application can prepare.'
                                : 'The census data must be reviewed before preparing the 303.',
                        )}{' '}
                        <Link
                            className="underline"
                            href={`/company-fiscal/census?year=${preview.period.year}`}
                        >
                            {t('Review census data')}
                        </Link>
                    </p>
                )}
                <section className="grid gap-3 rounded-lg border p-4">
                    <h2 className="font-semibold">{t('Invoices to review')}</h2>
                    {preview.supported ? (
                        <ReviewList
                            rows={review}
                            year={preview.period.year}
                            quarter={preview.period.quarter}
                            canReview={canFile}
                        />
                    ) : (
                        <p className="text-sm">
                            {t(
                                'The 303 of this period is not available in the application yet.',
                            )}
                        </p>
                    )}
                </section>
                <section className="grid gap-3">
                    <h2 className="font-semibold">{t('Output VAT boxes')}</h2>
                    {preview.groups.map((group) => (
                        <article
                            key={group.base_box}
                            className="rounded-lg border p-4"
                        >
                            <div className="grid gap-3 sm:grid-cols-3">
                                <p>
                                    {t('Taxable base')} [{group.base_box}]<br />
                                    <strong>{amount(group.base)}</strong>
                                </p>
                                <p>
                                    {group.rate_box
                                        ? `${t('Rate')} [${group.rate_box}]`
                                        : t(
                                              'Modifications of taxable bases and VAT',
                                          )}
                                    <br />
                                    <strong>
                                        {group.rate === null
                                            ? '—'
                                            : `${group.rate}%`}
                                    </strong>
                                </p>
                                <p>
                                    {t('VAT')} [{group.vat_box}]<br />
                                    <strong>{amount(group.vat)}</strong>
                                </p>
                            </div>
                            {group.documents.length > 0 && (
                                <EvidenceList rows={group.documents} />
                            )}
                        </article>
                    ))}
                </section>
                <section className="grid gap-3 rounded-lg border p-4">
                    <h2 className="font-semibold">
                        {t('Deductible VAT boxes')}
                    </h2>
                    {preview.deductions.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'No received invoice reviewed for this period yet.',
                            )}
                        </p>
                    )}
                    {preview.deductions.map((group) => (
                        <article
                            className="rounded border p-3"
                            key={group.base_box}
                        >
                            <h3 className="font-medium">
                                {t(deductionLabels[group.operation_class])}
                            </h3>
                            <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                <p>
                                    {t('Taxable base')} [{group.base_box}]:{' '}
                                    <strong>{amount(group.base)}</strong>
                                </p>
                                <p>
                                    {t('Deductible VAT')} [{group.vat_box}]:{' '}
                                    <strong>{amount(group.vat)}</strong>
                                </p>
                            </div>
                            {group.documents.length > 0 && (
                                <EvidenceList rows={group.documents} />
                            )}
                        </article>
                    ))}
                    {preview.deferredReceived.length > 0 && (
                        <>
                            <h3 className="mt-3 font-medium">
                                {t(
                                    'Received invoices assigned to another deduction period',
                                )}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    'These reviewed received invoices do not contribute to this period. Their invoice dates remain unchanged in the accounting books.',
                                )}
                            </p>
                            <EvidenceList rows={preview.deferredReceived} />
                        </>
                    )}
                </section>
                <section className="rounded-lg border p-4 text-sm">
                    <h2 className="font-semibold">
                        {t('Check against books and accounting')}
                    </h2>

                    <p className="my-2 font-medium">
                        {reconciliation.matches
                            ? t('Amounts match.')
                            : t('There are differences or invoices to review.')}
                    </p>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left">
                            <caption className="sr-only">
                                {t('Check against books and accounting')}
                            </caption>
                            <thead className="sr-only lg:not-sr-only">
                                <tr>
                                    {[
                                        'VAT',
                                        '303 candidate',
                                        'VAT books',
                                        'VAT ledger',
                                        'Difference vs books',
                                        'Difference vs ledger',
                                        'Unexplained difference',
                                    ].map((label) => (
                                        <th
                                            key={label}
                                            scope="col"
                                            className="p-2"
                                        >
                                            {t(label)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {reconciliation.rows.map((row) => (
                                    <tr
                                        key={row.direction}
                                        className="mb-3 grid rounded-lg border p-2 lg:mb-0 lg:table-row lg:rounded-none lg:border-x-0 lg:border-b-0 lg:p-0"
                                    >
                                        <th scope="row" className="p-2">
                                            {t(
                                                reconciliationDirections[
                                                    row.direction
                                                ],
                                            )}
                                        </th>
                                        {[
                                            row.candidate_vat,
                                            row.book_vat,
                                            row.ledger_vat,
                                            row.book_difference,
                                            row.ledger_difference,
                                            row.unexplained_difference,
                                        ].map((value, index) => (
                                            <td
                                                key={index}
                                                className="p-2 whitespace-nowrap tabular-nums"
                                            >
                                                <span className="mr-1 font-medium after:content-[':'] lg:hidden">
                                                    {t(
                                                        [
                                                            '303 candidate',
                                                            'VAT books',
                                                            'VAT ledger',
                                                            'Difference vs books',
                                                            'Difference vs ledger',
                                                            'Unexplained difference',
                                                        ][index],
                                                    )}
                                                </span>
                                                {value === null
                                                    ? '—'
                                                    : amount(value)}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {reconciliation.differences.length > 0 ? (
                        <ul className="mt-3 space-y-2">
                            {reconciliation.differences.map((row) => (
                                <li
                                    key={`${row.source_type}:${row.source_id}`}
                                    className="flex flex-wrap gap-2"
                                >
                                    <Link
                                        className="underline"
                                        href={
                                            row.source_type === 'expense'
                                                ? `/expenses/${row.source_id}`
                                                : row.source_type ===
                                                    'purchase_document'
                                                  ? `/purchases/${row.source_id}`
                                                  : `/sales/${row.source_id}`
                                        }
                                    >
                                        {row.number}
                                    </Link>
                                    <span>
                                        {t(reconciliationReasons[row.reason])} ·{' '}
                                        {amount(row.difference)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    ) : null}
                </section>
                <details className="rounded-lg border p-4 text-sm">
                    <summary className="cursor-pointer font-semibold">
                        {t('Technical detail')}
                    </summary>
                    <div className="mt-3 grid gap-5">
                        <section className="text-sm">
                            <h2 className="font-semibold">
                                {t('Scope and limits')}
                            </h2>

                            {!preview.supported ? (
                                <p className="mt-2 font-semibold">
                                    {t(
                                        'The 2027 law includes published changes, but its 303 boxes are not available in this preview.',
                                    )}
                                </p>
                            ) : null}
                            {preview.period.year === 2027 ? (
                                <p className="mt-2">
                                    {t(
                                        'RDL 43/2026 defines an optional annual VAT regime for qualifying small businesses. Eligibility and option are not confirmed for this company; no 2026 boxes or calculations are reused.',
                                    )}
                                </p>
                            ) : null}
                            {preview.period.year === 2026 &&
                            preview.period.quarter >= 2 &&
                            preview.regulatory_context.changes.some(
                                (change) => !change.calculable,
                            ) ? (
                                <p className="mt-2">
                                    {t(
                                        'The specific HAC/27/2026 guaranteed advance-payment deduction is not calculated: the ERP lacks the qualifying payment and guarantee evidence.',
                                    )}
                                </p>
                            ) : null}
                            {preview.special_payment_deduction ? (
                                <p className="mt-2">
                                    {t('Box')} [
                                    {preview.special_payment_deduction.box}
                                    ]:{' '}
                                    {t(
                                        'Unavailable: required qualifying payment and delivery evidence is not recorded. No amount is included.',
                                    )}
                                </p>
                            ) : null}

                            <p className="mt-2 font-mono">{preview.version}</p>
                        </section>
                        <section className="text-sm">
                            <h2 className="font-semibold">
                                {t('Saved VAT settlement comparison')}
                            </h2>
                            <p className="my-2">
                                {t(
                                    'This is an accounting settlement, not a saved official 303. Provisional balance excludes carried-forward credits and other result adjustments.',
                                )}
                            </p>
                            {savedComparison ? (
                                <>
                                    <p className="font-mono">
                                        #{savedComparison.id} ·{' '}
                                        {t(savedComparison.status)}
                                    </p>
                                    <p className="my-2">
                                        {savedComparison.books_unchanged
                                            ? t(
                                                  'Saved VAT book evidence matches the current books.',
                                              )
                                            : savedComparison.evidence_available
                                              ? t(
                                                    'The VAT books have changed since this settlement was saved.',
                                                )
                                              : t(
                                                    'Complete saved book evidence is unavailable; equivalence cannot be confirmed.',
                                                )}
                                    </p>
                                    {savedComparison.protected ? (
                                        <p className="my-2">
                                            {t(
                                                'Prepared or filed settlement: read-only comparison, no automatic correction.',
                                            )}
                                        </p>
                                    ) : null}
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left">
                                            <caption className="sr-only">
                                                {t(
                                                    'Saved VAT settlement comparison',
                                                )}
                                            </caption>
                                            <thead className="sr-only lg:not-sr-only">
                                                <tr>
                                                    {[
                                                        'VAT',
                                                        'Saved settlement',
                                                        '303 candidate',
                                                        'Difference',
                                                    ].map((label) => (
                                                        <th
                                                            scope="col"
                                                            key={label}
                                                            className="p-2"
                                                        >
                                                            {t(label)}
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {savedComparison.totals.map(
                                                    (row) => (
                                                        <tr
                                                            className="mb-3 grid rounded-lg border p-2 lg:mb-0 lg:table-row lg:rounded-none lg:border-x-0 lg:border-b-0 lg:p-0"
                                                            key={row.key}
                                                        >
                                                            <th
                                                                scope="row"
                                                                className="p-2"
                                                            >
                                                                {t(
                                                                    savedTotalLabels[
                                                                        row.key
                                                                    ],
                                                                )}
                                                            </th>
                                                            {[
                                                                row.saved,
                                                                row.candidate,
                                                                row.difference,
                                                            ].map(
                                                                (
                                                                    value,
                                                                    index,
                                                                ) => (
                                                                    <td
                                                                        key={
                                                                            index
                                                                        }
                                                                        className="p-2 whitespace-nowrap tabular-nums"
                                                                    >
                                                                        <span className="mr-1 font-medium after:content-[':'] lg:hidden">
                                                                            {t(
                                                                                [
                                                                                    'Saved settlement',
                                                                                    '303 candidate',
                                                                                    'Difference',
                                                                                ][
                                                                                    index
                                                                                ],
                                                                            )}
                                                                        </span>
                                                                        {value ===
                                                                        null
                                                                            ? '—'
                                                                            : amount(
                                                                                  value,
                                                                              )}
                                                                    </td>
                                                                ),
                                                            )}
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                    <ul className="my-3 space-y-1">
                                        {savedComparison.book_changes?.documents.map(
                                            (change) => (
                                                <li key={change.key}>
                                                    {t(
                                                        savedChangeLabels[
                                                            change.kind
                                                        ],
                                                    )}{' '}
                                                    ·{' '}
                                                    {change.after?.number ??
                                                        change.before?.number ??
                                                        change.key}
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                    {savedComparison.book_changes?.truncated ? (
                                        <p>
                                            {t(
                                                'Only the first 50 document changes are shown.',
                                            )}
                                        </p>
                                    ) : null}
                                </>
                            ) : (
                                <p>
                                    {t(
                                        'No VAT settlement has been saved for this period.',
                                    )}
                                </p>
                            )}
                            <Link
                                className="mt-2 inline-block underline"
                                href={`/tax?year=${preview.period.year}&quarter=${preview.period.quarter}`}
                            >
                                {t('VAT')}
                            </Link>
                        </section>
                        <section className="text-sm">
                            <h2 className="font-semibold">
                                {t('Issued VAT review diagnostics')}
                            </h2>
                            <p className="text-sm">
                                {t(
                                    'Candidates are not verified fiscal classifications. Customer country does not establish where VAT is due. Advance indicators do not determine accrual.',
                                )}
                            </p>
                            <EvidenceList rows={preview.issuedDiagnostics} />
                        </section>
                    </div>
                </details>
            </main>
        </>
    );
}

function EvidenceList({
    rows,
    open = false,
}: {
    rows: Evidence[];
    open?: boolean;
}) {
    const { locale } = useLocale();
    const t = (key: string) => translate(key, locale);

    return (
        <details className="mt-3 text-sm" open={open}>
            <summary className="cursor-pointer">
                {t('Source evidence')} ({rows.length})
            </summary>
            <div className="mt-2 max-h-[32rem] overflow-auto">
                <table className="w-full text-left">
                    <caption className="sr-only">
                        {t('Source evidence')}
                    </caption>
                    <thead className="sr-only lg:not-sr-only">
                        <tr>
                            <th className="p-2">{t('Document')}</th>
                            <th className="p-2">{t('Taxable base')}</th>
                            <th className="p-2">{t('VAT')}</th>
                            <th className="p-2">{t('Deductible VAT')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row, index) => (
                            <tr
                                className="mb-3 grid rounded-lg border p-2 lg:mb-0 lg:table-row lg:rounded-none lg:border-x-0 lg:border-b-0 lg:p-0"
                                key={`${row.source_type}-${row.source_id}-${index}`}
                            >
                                <td className="p-2">
                                    <span className="block">
                                        {row.number} · {row.date}
                                    </span>
                                    <span>{row.party}</span>
                                    {row.deduction_year &&
                                    row.deduction_quarter ? (
                                        <p className="mt-1 text-muted-foreground">
                                            {t('Deduction period')}:{' '}
                                            {`${row.deduction_year} / ${row.deduction_quarter}T`}{' '}
                                            · {t('Fiscal registration date')}:{' '}
                                            {row.registered_on ?? '—'}
                                        </p>
                                    ) : null}
                                    {row.source_type === 'sales_document' ? (
                                        <>
                                            <Link
                                                className="mt-1 block underline"
                                                href={`/sales/${row.source_id}`}
                                            >
                                                {t('View issued document')}
                                            </Link>
                                            <Link
                                                className="mt-1 block underline"
                                                href={`/tax/issued/${row.source_id}/classification`}
                                            >
                                                {t(
                                                    'Review fiscal classification',
                                                )}
                                            </Link>
                                            <Link
                                                className="mt-1 block underline"
                                                href="/tax/issued/evidence"
                                            >
                                                {t(
                                                    'Open advance and rectification evidence',
                                                )}
                                            </Link>
                                            {(
                                                row.event_evidence_cases ?? []
                                            ).map((eventCase) => (
                                                <Link
                                                    className="mt-1 block underline"
                                                    key={eventCase.case_id}
                                                    href={`/tax/issued/evidence/${eventCase.case_id}`}
                                                >
                                                    {t(
                                                        eventCase.event_type ===
                                                            'advance'
                                                            ? 'Advance evidence case'
                                                            : 'Rectification evidence case',
                                                    )}{' '}
                                                    #{eventCase.case_id} ·{' '}
                                                    {t(eventCase.status)}
                                                </Link>
                                            ))}
                                            {row.review_current && (
                                                <p>
                                                    {t(
                                                        'Fiscal review recorded and evidence unchanged',
                                                    )}
                                                </p>
                                            )}
                                            {'candidate' in row && (
                                                <p>
                                                    {(
                                                        row as Evidence & {
                                                            candidate: boolean;
                                                        }
                                                    ).candidate
                                                        ? t(
                                                              'Preliminary candidate',
                                                          )
                                                        : t(
                                                              'Not assigned to a candidate box',
                                                          )}
                                                </p>
                                            )}
                                            <ul className="mt-2 list-disc pl-4 text-muted-foreground">
                                                {(row.fiscal_issues ?? []).map(
                                                    (issue) => (
                                                        <li key={issue}>
                                                            {t(
                                                                issuedIssueLabels[
                                                                    issue
                                                                ] ??
                                                                    'Pending classification',
                                                            )}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </>
                                    ) : null}
                                    {isExpense(row) ? (
                                        <Link
                                            className="mt-1 block underline"
                                            href={`/tax/expenses/${row.source_id}/classification`}
                                        >
                                            {t('Review fiscal classification')}
                                        </Link>
                                    ) : null}
                                    {isPurchase(row) ? (
                                        <>
                                            <Link
                                                className="mt-1 block underline"
                                                href={`/purchases/${row.source_id}`}
                                            >
                                                {t('View purchase document')}
                                            </Link>
                                            <Link
                                                className="mt-1 block underline"
                                                href={`/tax/purchases/${row.source_id}/classification`}
                                            >
                                                {t(
                                                    'Review fiscal classification',
                                                )}
                                            </Link>
                                            <ul className="mt-2 list-disc space-y-1 pl-4 text-muted-foreground">
                                                {(row.fiscal_issues ?? []).map(
                                                    (issue) => (
                                                        <li key={issue}>
                                                            {t(
                                                                purchaseIssueLabels[
                                                                    issue
                                                                ] ??
                                                                    'Pending classification',
                                                            )}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </>
                                    ) : null}
                                </td>
                                <td className="p-2 tabular-nums">
                                    <span className="mr-1 font-medium after:content-[':'] lg:hidden">
                                        {t('Taxable base')}
                                    </span>
                                    {new Intl.NumberFormat(locale, {
                                        minimumFractionDigits: 2,
                                        maximumFractionDigits: 2,
                                    }).format(row.base)}
                                </td>
                                <td className="p-2 tabular-nums">
                                    <span className="mr-1 font-medium after:content-[':'] lg:hidden">
                                        {t('VAT')}
                                    </span>
                                    {new Intl.NumberFormat(locale, {
                                        minimumFractionDigits: 2,
                                        maximumFractionDigits: 2,
                                    }).format(row.vat)}
                                </td>
                                <td className="p-2 tabular-nums">
                                    <span className="mr-1 font-medium after:content-[':'] lg:hidden">
                                        {t('Deductible VAT')}
                                    </span>
                                    {row.deductible_vat === null ||
                                    row.deductible_vat === undefined
                                        ? '—'
                                        : new Intl.NumberFormat(locale, {
                                              minimumFractionDigits: 2,
                                              maximumFractionDigits: 2,
                                          }).format(row.deductible_vat)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}
