import { Head, router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { VatTabs } from '@/components/fiscal/shared';
import DeclarationFiling from '@/components/tax/declaration-filing';
import type {
    AeatLink,
    FilingForm,
    RecordedFiling,
} from '@/components/tax/declaration-filing';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import '@/../css/fiscal.css';

type Target = {
    model: string;
    year: number;
    period: string;
    filing_kind: string;
    corrected_receipt_number: string | null;
};

type Row = {
    key: string;
    page: string;
    n: number;
    box: string | null;
    type: string;
    length: number;
    description: string;
    value: string | null;
    origin: string | null;
    reason: string | null;
    editable: boolean;
    required: boolean;
};

type Check = { code: string } & Record<string, unknown>;

type Props = {
    target: Target;
    available: boolean;
    layout_available: boolean;
    layout?: { version: string; sha256: string };
    revision: string;
    rows: Row[];
    records: Record<string, string | boolean | null>[];
    zero_rate_required?: boolean;
    blockers: string[];
    checks: Check[];
    draft: {
        id: number;
        version: number;
        status: string;
        filing_kind: string;
        corrected_receipt_number: string | null;
    } | null;
    history: {
        id: number;
        version: number;
        status: string;
        filing_kind: string;
        author: string;
        reason: string;
        created_at: string;
    }[];
    exports: {
        id: number;
        file_name: string;
        sha256: string;
        bytes: number;
        author: string;
        created_at: string;
        version: number | null;
        filed: boolean;
    }[];
    aeat: AeatLink;
    filing: FilingForm | null;
    filings: RecordedFiling[];
};

const checkLabels: Record<string, string> = {
    layout_not_available:
        'No official record layout is available for this model and year',
    period_not_supported: 'This period is not supported',
    company_identity_incomplete: 'Company NIF or legal name is missing',
    census_not_supported:
        'Census data for the period is not registered or not supported',
    model_390_obligation_unknown:
        'Whether the company must file model 390 is not registered',
    model_390_not_obliged_or_unknown:
        'Model 390 obligation is not registered or does not apply',
    model_347_not_obliged_or_unknown:
        'Model 347 obligation is not registered or does not apply',
    erp_period_not_supported:
        'The ERP calculation does not cover this period yet',
    previous_period_not_recorded:
        'The filing of the previous period is not registered',
    instructions_not_published:
        'The AEAT has not yet published the instructions for this year',
    year_not_finished: 'The fiscal year has not finished',
    books_do_not_match_accounting:
        'VAT books do not match accounting (accounts 472 and 477)',
    documents_pending_review: 'There are documents pending fiscal review',
    province_unknown: 'The province of a declared party is unknown',
    erp_changed_since_saved:
        'ERP data changed after this version was saved; save a new version',
    required_field_missing: 'Required field without value',
    zero_rate_not_classified:
        '0 % documents exist: type boxes 59, 60, 120, 122, 150 or 152 with their reason',
    formula_mismatch: 'Result box does not follow the official formula',
    declaration_type_not_allowed: 'Declaration type does not match the result',
    spanish_iban_required:
        'A Spanish IBAN is required for direct debit or refund',
    period_not_finished: 'The period has not finished',
    original_already_filed:
        'An original filing is already registered for this period',
    corrected_filing_not_current:
        'The corrected receipt number is not the current filing',
    layout_error: 'A value does not fit the official record layout',
};

const originLabels: Record<string, string> = {
    erp: 'ERP',
    company: 'Company data',
    census: 'Census',
    previous_filing: 'Previous filing',
    derived: 'Formula',
    manual: 'Typed',
};

const periods: Record<string, string[]> = {
    '303': ['1T', '2T', '3T', '4T'],
    '390': ['0A'],
    '347': ['0A'],
};

function detail(check: Check): string {
    const parts = Object.entries(check)
        .filter(([key]) => key !== 'code')
        .map(
            ([key, value]) =>
                `${key}: ${Array.isArray(value) ? value.join(', ') : String(value)}`,
        );

    return parts.length ? ` (${parts.join('; ')})` : '';
}

export default function DeclarationDrafts(props: Props) {
    const {
        target,
        available,
        rows,
        records,
        blockers,
        checks,
        draft,
        history,
        exports,
    } = props;
    const { locale } = useLocale();
    const t = (key: string) => translate(key, locale);
    // The official design decides the types: a 303 of 2026 is corrected with a rectifying filing.
    const kinds = props.filing?.kinds ?? ['original'];
    const [onlyFilled, setOnlyFilled] = useState(true);
    const [search, setSearch] = useState('');
    const form = useForm<{
        model: string;
        fiscal_year: number;
        period: string;
        filing_kind: string;
        corrected_receipt_number: string;
        revision: string;
        reason: string;
        fields: Record<string, { value: string; reason: string }>;
    }>({
        model: target.model,
        fiscal_year: target.year,
        period: target.period,
        filing_kind: draft?.filing_kind ?? target.filing_kind,
        corrected_receipt_number:
            draft?.corrected_receipt_number ??
            target.corrected_receipt_number ??
            '',
        revision: props.revision,
        reason: '',
        fields: Object.fromEntries(
            rows
                .filter((row) => row.origin === 'manual')
                .map((row) => [
                    row.key,
                    { value: row.value ?? '', reason: row.reason ?? '' },
                ]),
        ),
    });

    const visible = useMemo(() => {
        const term = search.trim().toLowerCase();

        return rows.filter((row) => {
            if (term) {
                return `${row.key} ${row.box ?? ''} ${row.description}`
                    .toLowerCase()
                    .includes(term);
            }

            return (
                !onlyFilled ||
                row.required ||
                (row.value !== null && row.value.trim() !== '') ||
                form.data.fields[row.key]
            );
        });
    }, [rows, search, onlyFilled, form.data.fields]);

    const go = (changes: Partial<Target>) =>
        router.get(
            '/tax/declarations',
            { ...target, ...changes },
            { preserveScroll: true },
        );

    const setField = (key: string, part: 'value' | 'reason', value: string) => {
        const current = form.data.fields[key] ?? { value: '', reason: '' };
        form.setData('fields', {
            ...form.data.fields,
            [key]: { ...current, [part]: value },
        });
    };

    const canConfirm = draft?.status === 'draft' && checks.length === 0;
    const canExport = draft?.status === 'confirmed' && checks.length === 0;
    const errors = form.errors as Record<string, string>;

    return (
        <main className="mx-auto flex max-w-6xl flex-col gap-5 p-4">
            <Head title={t('AEAT filing files')} />
            <h1 className="text-xl font-semibold">
                {t('Model')} {target.model} · {t('File and filing')}
            </h1>
            {target.model === '303' && (
                <VatTabs
                    current="filing"
                    year={target.year}
                    quarter={Number(target.period[0]) || null}
                    canManage
                    canFile
                />
            )}
            <p className="text-sm">
                {t(
                    'The file is imported in the AEAT form for review and final filing. Arevantes does not file it. Files are produced from 2026 onwards; earlier years remain as registered history.',
                )}
            </p>

            <section className="flex flex-wrap items-end gap-3">
                <label className="flex flex-col text-sm">
                    {t('Model')}
                    <select
                        className="rounded border p-1"
                        value={target.model}
                        onChange={(event) =>
                            go({
                                model: event.target.value,
                                period: periods[event.target.value][0],
                            })
                        }
                    >
                        {Object.keys(periods).map((model) => (
                            <option key={model} value={model}>
                                {model}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="flex flex-col text-sm">
                    {t('Year')}
                    <select
                        className="rounded border p-1"
                        value={target.year}
                        onChange={(event) =>
                            go({ year: Number(event.target.value) })
                        }
                    >
                        {Array.from(
                            new Set([
                                2026,
                                new Date().getFullYear(),
                                target.year,
                            ]),
                        )
                            .sort()
                            .map((year) => (
                                <option key={year} value={year}>
                                    {year}
                                </option>
                            ))}
                    </select>
                </label>
                <label className="flex flex-col text-sm">
                    {t('Period')}
                    <select
                        className="rounded border p-1"
                        value={target.period}
                        onChange={(event) => go({ period: event.target.value })}
                    >
                        {(periods[target.model] ?? []).map((period) => (
                            <option key={period} value={period}>
                                {period}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="flex flex-col text-sm">
                    {t('Filing type')}
                    <select
                        className="rounded border p-1"
                        value={form.data.filing_kind}
                        disabled={draft !== null}
                        onChange={(event) =>
                            form.setData('filing_kind', event.target.value)
                        }
                    >
                        {kinds.map((kind) => (
                            <option key={kind} value={kind}>
                                {t(kind).charAt(0).toUpperCase() +
                                    t(kind).slice(1)}
                            </option>
                        ))}
                    </select>
                </label>
                {form.data.filing_kind !== 'original' && (
                    <label className="flex flex-col text-sm">
                        {t('Corrected receipt number')}
                        <input
                            className="rounded border p-1"
                            value={form.data.corrected_receipt_number}
                            disabled={draft !== null}
                            onChange={(event) =>
                                form.setData(
                                    'corrected_receipt_number',
                                    event.target.value,
                                )
                            }
                        />
                    </label>
                )}
            </section>

            {!available ? (
                <p className="rounded border p-3">
                    {props.layout_available
                        ? t(
                              'Not available: the drafts table has not been migrated or the company profile is missing.',
                          )
                        : t(
                              'Not available: there is no official record layout loaded for this model and year.',
                          )}
                </p>
            ) : (
                <>
                    <section className="rounded border p-3 text-sm">
                        <p>
                            {draft
                                ? `${t('Version')} ${draft.version} · ${t(draft.status)}`
                                : t(
                                      'No saved version: the proposal shown comes from the ERP and has not been saved.',
                                  )}
                        </p>
                        {props.layout && (
                            <details className="mt-1 text-xs break-all">
                                <summary className="cursor-pointer">
                                    {t('Technical detail')}
                                </summary>
                                {t('Record layout')} {props.layout.version} ·
                                SHA-256 {props.layout.sha256}
                            </details>
                        )}
                    </section>

                    <section className="flex flex-col gap-2">
                        <h2 className="font-semibold">{t('Checks')}</h2>
                        {blockers.length === 0 && checks.length === 0 ? (
                            <p className="text-sm">
                                {draft
                                    ? t('Every check passes.')
                                    : t(
                                          'No blocker in the proposal. Save a version to run every check.',
                                      )}
                            </p>
                        ) : (
                            <ul className="list-disc pl-5 text-sm">
                                {(draft
                                    ? checks
                                    : blockers.map(
                                          (code) => ({ code }) as Check,
                                      )
                                ).map((check, index) => (
                                    <li key={`${check.code}-${index}`}>
                                        {t(
                                            checkLabels[check.code] ??
                                                check.code,
                                        )}
                                        {detail(check)}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {errors.checks && (
                            <p className="text-sm text-red-700">
                                {t('Confirmation refused: some checks fail.')}
                            </p>
                        )}
                    </section>

                    {/* The boxes are filled from the invoices: they open by themselves only when one needs an answer. */}
                    <details
                        open={
                            props.zero_rate_required ||
                            checks.some(
                                (check) =>
                                    check.code === 'required_field_missing',
                            )
                        }
                    >
                        <summary className="cursor-pointer font-semibold">
                            {t('Fields')}
                        </summary>
                        <div className="my-2 flex flex-wrap items-center gap-3">
                            <label className="flex items-center gap-1 text-sm">
                                <input
                                    type="checkbox"
                                    checked={onlyFilled}
                                    onChange={(event) =>
                                        setOnlyFilled(event.target.checked)
                                    }
                                />
                                {t('Only filled or required')}
                            </label>
                            <input
                                className="rounded border p-1 text-sm"
                                placeholder={t('Search box or description')}
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                            {props.zero_rate_required && (
                                <span className="text-sm">
                                    {t(
                                        '0 % documents exist: classify them in boxes 59, 60, 120, 122, 150 or 152.',
                                    )}
                                </span>
                            )}
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="p-1">{t('Field')}</th>
                                        <th className="p-1">{t('Box')}</th>
                                        <th className="p-1">
                                            {t('Description')}
                                        </th>
                                        <th className="p-1">{t('Value')}</th>
                                        <th className="p-1">{t('Origin')}</th>
                                        <th className="p-1">
                                            {t('Typed value and reason')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {visible.map((row) => (
                                        <tr
                                            key={row.key}
                                            className="border-b align-top"
                                        >
                                            <td className="p-1 whitespace-nowrap">
                                                {row.key}
                                                {row.required && ' *'}
                                            </td>
                                            <td className="p-1">
                                                {row.box ? `[${row.box}]` : ''}
                                            </td>
                                            <td className="p-1">
                                                {row.description}
                                            </td>
                                            <td className="p-1 font-mono">
                                                {row.value === null ||
                                                row.value === ''
                                                    ? t('Not available')
                                                    : row.value}
                                            </td>
                                            <td className="p-1">
                                                {row.origin
                                                    ? (originLabels[
                                                          row.origin
                                                      ] ?? row.origin)
                                                    : ''}
                                            </td>
                                            <td className="p-1">
                                                {row.editable && (
                                                    <div className="flex flex-col gap-1">
                                                        <input
                                                            className="rounded border p-1 font-mono"
                                                            aria-label={`Value ${row.key}`}
                                                            maxLength={
                                                                row.length
                                                            }
                                                            value={
                                                                form.data
                                                                    .fields[
                                                                    row.key
                                                                ]?.value ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setField(
                                                                    row.key,
                                                                    'value',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                        {form.data.fields[
                                                            row.key
                                                        ]?.value && (
                                                            <input
                                                                className="rounded border p-1"
                                                                aria-label={`Reason ${row.key}`}
                                                                placeholder={t(
                                                                    'Source of the typed value',
                                                                )}
                                                                value={
                                                                    form.data
                                                                        .fields[
                                                                        row.key
                                                                    ]?.reason ??
                                                                    ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setField(
                                                                        row.key,
                                                                        'reason',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {errors[
                                                            `fields.${row.key}`
                                                        ] && (
                                                            <span className="text-red-700">
                                                                {
                                                                    errors[
                                                                        `fields.${row.key}`
                                                                    ]
                                                                }
                                                            </span>
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </details>

                    {target.model === '347' && (
                        <section className="flex flex-col gap-2">
                            <h2 className="font-semibold">
                                {t('Declared parties')}
                            </h2>
                            {records.length === 0 ? (
                                <p className="text-sm">
                                    {t(
                                        'No declared party above the threshold.',
                                    )}
                                </p>
                            ) : (
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="p-1">NIF</th>
                                            <th className="p-1">{t('Name')}</th>
                                            <th className="p-1">{t('Key')}</th>
                                            <th className="p-1">
                                                {t('Annual amount')}
                                            </th>
                                            <th className="p-1">Q1</th>
                                            <th className="p-1">Q2</th>
                                            <th className="p-1">Q3</th>
                                            <th className="p-1">Q4</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {records.map((record, index) => (
                                            <tr
                                                key={index}
                                                className="border-b"
                                            >
                                                <td className="p-1">
                                                    {String(
                                                        record.declared_tax_id ??
                                                            '',
                                                    )}
                                                </td>
                                                <td className="p-1">
                                                    {String(record.name ?? '')}
                                                </td>
                                                <td className="p-1">
                                                    {String(
                                                        record.operation_key ??
                                                            '',
                                                    )}
                                                </td>
                                                <td className="p-1 font-mono">
                                                    {String(
                                                        record.annual_amount ??
                                                            '',
                                                    )}
                                                </td>
                                                {[1, 2, 3, 4].map((quarter) => (
                                                    <td
                                                        key={quarter}
                                                        className="p-1 font-mono"
                                                    >
                                                        {record[
                                                            `q${quarter}_amount`
                                                        ] === null
                                                            ? t('Not available')
                                                            : String(
                                                                  record[
                                                                      `q${quarter}_amount`
                                                                  ],
                                                              )}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </section>
                    )}

                    <section className="flex flex-col gap-2">
                        <h2 className="font-semibold">{t('Save version')}</h2>
                        <textarea
                            className="rounded border p-2 text-sm"
                            placeholder={t('Reason for this version')}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                        />
                        {[
                            'reason',
                            'revision',
                            'fiscal_year',
                            'period',
                            'filing_kind',
                            'corrected_receipt_number',
                        ].map(
                            (key) =>
                                errors[key] && (
                                    <p
                                        key={key}
                                        className="text-sm text-red-700"
                                    >
                                        {errors[key]}
                                    </p>
                                ),
                        )}
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                className="rounded border px-3 py-1"
                                disabled={form.processing}
                                onClick={() =>
                                    form.post('/tax/declarations/drafts', {
                                        preserveScroll: true,
                                        onSuccess: () =>
                                            form.setData('reason', ''),
                                    })
                                }
                            >
                                {t('Save version')}
                            </button>
                            {draft && (
                                <button
                                    type="button"
                                    className="rounded border px-3 py-1"
                                    disabled={!canConfirm}
                                    onClick={() =>
                                        router.post(
                                            `/tax/declarations/drafts/${draft.id}/confirm`,
                                            { revision: props.revision },
                                            {
                                                preserveScroll: true,
                                                onError: (failed) =>
                                                    form.setError(
                                                        failed as Record<
                                                            string,
                                                            string
                                                        >,
                                                    ),
                                            },
                                        )
                                    }
                                >
                                    {t('Confirm version')}
                                </button>
                            )}
                            {draft && (
                                <button
                                    type="button"
                                    className="rounded border px-3 py-1"
                                    disabled={!canExport}
                                    onClick={() =>
                                        router.post(
                                            `/tax/declarations/drafts/${draft.id}/exports`,
                                            {},
                                            {
                                                preserveScroll: true,
                                                onError: (failed) =>
                                                    form.setError(
                                                        failed as Record<
                                                            string,
                                                            string
                                                        >,
                                                    ),
                                            },
                                        )
                                    }
                                >
                                    {t('Generate file')}
                                </button>
                            )}
                        </div>
                        {errors.draft && (
                            <p className="text-sm text-red-700">
                                {errors.draft}
                            </p>
                        )}
                    </section>

                    <section className="flex flex-col gap-2">
                        <h2 className="font-semibold">
                            {t('Generated files')}
                        </h2>
                        {exports.length === 0 ? (
                            <p className="text-sm">{t('No file generated.')}</p>
                        ) : (
                            <ul className="text-sm">
                                {exports.map((file) => (
                                    <li key={file.id}>
                                        <a
                                            className="underline"
                                            href={`/tax/declarations/exports/${file.id}`}
                                        >
                                            {file.file_name}
                                        </a>{' '}
                                        · v{file.version} · {file.bytes} B ·{' '}
                                        {file.author} ·{' '}
                                        {file.created_at
                                            .slice(0, 16)
                                            .replace('T', ' ')}
                                        {' · '}
                                        <a
                                            className="underline"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            href={`/tax/declarations/exports/${file.id}/pdf`}
                                        >
                                            {t('Draft PDF')}
                                        </a>
                                        {file.filed && ` · ${t('Filed')}`}
                                        <span className="block text-xs break-all">
                                            SHA-256 {file.sha256}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <DeclarationFiling
                        t={t}
                        target={target}
                        aeat={props.aeat}
                        confirmed={draft?.status === 'confirmed'}
                        exportsCount={exports.length}
                        latestExportId={exports[0]?.id ?? null}
                        form={props.filing}
                        filings={props.filings}
                    />

                    <section className="flex flex-col gap-2">
                        <h2 className="font-semibold">{t('Versions')}</h2>
                        {history.length === 0 ? (
                            <p className="text-sm">{t('No saved version.')}</p>
                        ) : (
                            <ul className="text-sm">
                                {history.map((item) => (
                                    <li key={item.id}>
                                        v{item.version} · {t(item.status)} ·{' '}
                                        {t(item.filing_kind)} · {item.author} ·{' '}
                                        {item.created_at
                                            .slice(0, 16)
                                            .replace('T', ' ')}{' '}
                                        · {item.reason} ·{' '}
                                        <a
                                            className="underline"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            href={`/tax/declarations/drafts/${item.id}/pdf`}
                                        >
                                            {t('Draft PDF')}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </>
            )}
        </main>
    );
}
