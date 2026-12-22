import { useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';

export type AeatLink = {
    available: boolean;
    url?: string;
    label?: string;
    source?: string;
    checked_on?: string;
    note?: string;
};

export type FilingExport = {
    id: number;
    file_name: string;
    version: number;
    filing_kind: string;
    corrected_receipt_number: string | null;
    boxes: Record<string, string>;
    errors: string[];
};

export type FilingForm = {
    kinds: string[];
    boxes: Record<string, { box: string; description: string }[]>;
    exports: FilingExport[];
};

export type RecordedFiling = {
    id: number;
    filing_kind: string;
    receipt_number: string;
    csv: string;
    filed_on: string;
    author: string;
    file_name: string | null;
    version: number | null;
    comparison: {
        state: string;
        differences: {
            box: string;
            filed: string | null;
            file: string | null;
            status: string;
        }[];
    };
};

type Props = {
    t: (key: string) => string;
    target: { model: string; year: number; period: string };
    aeat: AeatLink;
    confirmed: boolean;
    exportsCount: number;
    latestExportId: number | null;
    form: FilingForm | null;
    filings: RecordedFiling[];
};

const comparisonLabels: Record<string, string> = {
    matches: 'Matches the exported file',
    differs: 'Differs from the exported file: review it before reconciling',
    no_file: 'Filed without an Arevantes file',
    file_unreadable: 'The exported file cannot be read or has changed',
};

/** Boxes that decide the result; the rest are shown on demand. */
const summaryBoxes = ['27', '45', '46', '110', '78', '87', '71'];

/** Accepts the amount as the receipt prints it: 1.234,56 */
const plainAmount = (value: string) => {
    const text = value.trim();

    return /^-?[\d.]*,\d{1,2}$/.test(text)
        ? text.replaceAll('.', '').replace(',', '.')
        : text;
};

export default function DeclarationFiling({
    t,
    target,
    aeat,
    confirmed,
    exportsCount,
    latestExportId,
    form: filingForm,
    filings,
}: Props) {
    const [allBoxes, setAllBoxes] = useState(false);
    const form = useForm<{
        model: string;
        fiscal_year: number;
        period: string;
        tax_declaration_export_id: string;
        filing_kind: string;
        corrected_receipt_number: string;
        receipt_number: string;
        csv: string;
        filed_on: string;
        reason: string;
        matches_export: boolean;
        boxes: Record<string, string>;
        negative_result_option: string;
        receipt: File | null;
    }>({
        model: target.model,
        fiscal_year: target.year,
        period: target.period,
        tax_declaration_export_id: '',
        filing_kind: filingForm?.kinds[0] ?? 'original',
        corrected_receipt_number: '',
        receipt_number: '',
        csv: '',
        filed_on: '',
        reason: t('Filing recorded with its AEAT receipt'),
        matches_export: false,
        boxes: {},
        negative_result_option: '',
        receipt: null,
    });
    const selectedExport = filingForm?.exports.find(
        (item) => String(item.id) === form.data.tax_declaration_export_id,
    );
    const boxes = useMemo(
        () =>
            (filingForm?.boxes[form.data.filing_kind] ?? []).filter(
                (item) =>
                    allBoxes ||
                    (target.model === '303' &&
                        summaryBoxes.includes(item.box)) ||
                    (form.data.boxes[item.box] ?? '') !== '' ||
                    target.model === '347',
            ),
        [
            filingForm,
            form.data.filing_kind,
            form.data.boxes,
            allBoxes,
            target.model,
        ],
    );
    // The last quarter is the only one that can ask for the money back.
    const asksRefund =
        target.model === '303' &&
        target.period === '4T' &&
        form.data.filing_kind === 'original' &&
        (form.data.boxes['71'] ?? '').trim().startsWith('-');
    const errors = form.errors as Record<string, string>;
    const recorded = filings.some((filing) => filing.file_name !== null);

    const chooseExport = (id: string) => {
        const chosen = filingForm?.exports.find(
            (item) => String(item.id) === id,
        );
        form.setData({
            ...form.data,
            tax_declaration_export_id: id,
            filing_kind: chosen?.filing_kind ?? form.data.filing_kind,
            corrected_receipt_number:
                chosen?.corrected_receipt_number ??
                form.data.corrected_receipt_number,
            // The boxes are proposed from the file; the person confirms them against the receipt.
            boxes: chosen ? { ...chosen.boxes } : {},
            matches_export: false,
        });
    };

    const step = (done: boolean, label: string) => (
        <li className="flex gap-2">
            <span aria-hidden>{done ? '✓' : '○'}</span>
            <span>{t(label)}</span>
        </li>
    );

    return (
        <>
            <section className="flex flex-col gap-2">
                <h2 className="font-semibold">{t('Filing with the AEAT')}</h2>
                <ol className="flex flex-col gap-1 text-sm">
                    {step(confirmed, 'Confirmed version')}
                    {step(exportsCount > 0, 'File generated')}
                    <li className="flex gap-2">
                        <span aria-hidden>○</span>
                        <span>
                            {t('Review the draft PDF')}
                            {latestExportId && (
                                <>
                                    {' · '}
                                    <a
                                        className="underline"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        href={`/tax/declarations/exports/${latestExportId}/pdf`}
                                    >
                                        {t('Draft PDF')}
                                    </a>
                                </>
                            )}
                        </span>
                    </li>
                    <li className="flex gap-2">
                        <span aria-hidden>○</span>
                        <span>
                            {t(
                                'In the AEAT form: import the file, press "Vista previa" to get the official draft, then sign and send',
                            )}
                            {' · '}
                            {aeat.available && aeat.url ? (
                                <a
                                    className="underline"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    href={aeat.url}
                                >
                                    {aeat.label}
                                </a>
                            ) : (
                                <span>
                                    {t(
                                        'Official form not available for this year yet',
                                    )}
                                    {aeat.note ? ` (${aeat.note})` : ''}
                                </span>
                            )}
                            {aeat.checked_on && (
                                <span className="block text-xs">
                                    {t('Checked on the AEAT Sede on')}{' '}
                                    {aeat.checked_on}
                                </span>
                            )}
                        </span>
                    </li>
                    {step(recorded, 'Receipt recorded in Arevantes')}
                </ol>
            </section>

            <section className="flex flex-col gap-2">
                <h2 className="font-semibold">{t('Recorded filings')}</h2>
                {filings.length === 0 ? (
                    <p className="text-sm">
                        {t('No filing recorded for this period.')}
                    </p>
                ) : (
                    <ul className="flex flex-col gap-2 text-sm">
                        {filings.map((filing) => (
                            <li key={filing.id}>
                                {filing.filed_on} · {t(filing.filing_kind)} ·{' '}
                                {t('Filing receipt')} {filing.receipt_number} ·
                                CSV {filing.csv} · {filing.author}
                                {filing.file_name &&
                                    ` · ${filing.file_name} (v${filing.version})`}
                                <span className="block">
                                    {t(
                                        comparisonLabels[
                                            filing.comparison.state
                                        ] ?? filing.comparison.state,
                                    )}
                                </span>
                                {filing.comparison.differences.length > 0 && (
                                    <ul className="list-disc pl-5 text-red-700">
                                        {filing.comparison.differences.map(
                                            (item) => (
                                                <li key={item.box}>
                                                    [{item.box}]{' '}
                                                    {t('Filing receipt')}:{' '}
                                                    {item.filed ??
                                                        t('Not informed')}{' '}
                                                    · {t('File')}:{' '}
                                                    {item.file ?? '—'}
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            {filingForm ? (
                <section className="flex flex-col gap-2">
                    <h2 className="font-semibold">{t('Record a filing')}</h2>
                    <p className="text-sm">
                        {t(
                            'Record the receipt of a filing made at the AEAT Sede, also for periods filed outside Arevantes.',
                        )}
                    </p>
                    <div className="flex flex-wrap gap-3">
                        <label className="flex flex-col text-sm">
                            {t('Arevantes file')}
                            <select
                                className="rounded border p-1"
                                value={form.data.tax_declaration_export_id}
                                onChange={(event) =>
                                    chooseExport(event.target.value)
                                }
                            >
                                <option value="">
                                    {t('Filed without an Arevantes file')}
                                </option>
                                {filingForm.exports.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.file_name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="flex flex-col text-sm">
                            {t('Filing type')}
                            <select
                                className="rounded border p-1"
                                value={form.data.filing_kind}
                                disabled={selectedExport !== undefined}
                                onChange={(event) =>
                                    form.setData(
                                        'filing_kind',
                                        event.target.value,
                                    )
                                }
                            >
                                {filingForm.kinds.map((kind) => (
                                    <option key={kind} value={kind}>
                                        {t(kind)}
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
                                    disabled={selectedExport !== undefined}
                                    onChange={(event) =>
                                        form.setData(
                                            'corrected_receipt_number',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                        )}
                        <label className="flex flex-col text-sm">
                            {t('Receipt number')}
                            <input
                                className="rounded border p-1"
                                value={form.data.receipt_number}
                                onChange={(event) =>
                                    form.setData(
                                        'receipt_number',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label className="flex flex-col text-sm">
                            CSV
                            <input
                                className="rounded border p-1"
                                value={form.data.csv}
                                onChange={(event) =>
                                    form.setData('csv', event.target.value)
                                }
                            />
                        </label>
                        <label className="flex flex-col text-sm">
                            {t('Filing date')}
                            <input
                                type="date"
                                className="rounded border p-1"
                                value={form.data.filed_on}
                                onChange={(event) =>
                                    form.setData('filed_on', event.target.value)
                                }
                            />
                        </label>
                        <label className="flex flex-col text-sm">
                            {t('Receipt PDF')}
                            <input
                                type="file"
                                accept="application/pdf"
                                className="rounded border p-1"
                                onChange={(event) =>
                                    form.setData(
                                        'receipt',
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </label>
                    </div>

                    <div className="flex items-center gap-3 text-sm">
                        <span className="font-medium">
                            {t('Boxes of the receipt')}
                        </span>
                        {target.model !== '347' && (
                            <label className="flex items-center gap-1">
                                <input
                                    type="checkbox"
                                    checked={allBoxes}
                                    onChange={(event) =>
                                        setAllBoxes(event.target.checked)
                                    }
                                />
                                {t('Show every box')}
                            </label>
                        )}
                    </div>
                    {selectedExport && (
                        <p className="text-sm">
                            {t(
                                'Boxes proposed from the exported file. Check each one against the receipt before recording it.',
                            )}
                        </p>
                    )}
                    <div className="max-h-96 overflow-y-auto">
                        <table className="w-full text-left text-sm">
                            <tbody>
                                {boxes.length === 0 && (
                                    <tr>
                                        <td className="p-1">
                                            {t(
                                                'Show every box to type the boxes of the receipt.',
                                            )}
                                        </td>
                                    </tr>
                                )}
                                {boxes.map((item) => (
                                    <tr
                                        key={item.box}
                                        className="border-b align-top"
                                    >
                                        <td className="p-1 whitespace-nowrap">
                                            [{item.box}]
                                        </td>
                                        <td className="p-1">
                                            {item.description}
                                        </td>
                                        <td className="p-1">
                                            <input
                                                className="w-36 rounded border p-1 font-mono"
                                                aria-label={`${t('Box')} ${item.box}`}
                                                value={
                                                    form.data.boxes[item.box] ??
                                                    ''
                                                }
                                                onChange={(event) =>
                                                    form.setData('boxes', {
                                                        ...form.data.boxes,
                                                        [item.box]:
                                                            event.target.value,
                                                    })
                                                }
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {target.model === '303' &&
                        form.data.filing_kind === 'original' && (
                            <p className="text-sm">
                                {t(
                                    'Box 71 is the amount to pay or to compensate. It protects the quarter, posts its entry and enables the payment.',
                                )}
                            </p>
                        )}
                    {asksRefund && (
                        <label className="flex flex-col text-sm">
                            {t('Negative result of the year')}
                            <select
                                className="rounded border p-1"
                                value={form.data.negative_result_option}
                                onChange={(event) =>
                                    form.setData(
                                        'negative_result_option',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">{t('Choose one')}</option>
                                <option value="compensate">
                                    {t('Compensate it next year')}
                                </option>
                                <option value="refund">
                                    {t('Ask for the refund')}
                                </option>
                            </select>
                        </label>
                    )}
                    <textarea
                        className="rounded border p-2 text-sm"
                        placeholder={t('Reason for recording this filing')}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                    {selectedExport && (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.matches_export}
                                onChange={(event) =>
                                    form.setData(
                                        'matches_export',
                                        event.target.checked,
                                    )
                                }
                            />
                            {t(
                                'I confirm that the boxes match the receipt of the AEAT',
                            )}
                        </label>
                    )}
                    {Object.entries(errors).map(([key, message]) => (
                        <p key={key} className="text-sm text-red-700">
                            {message}
                        </p>
                    ))}
                    <div>
                        <button
                            type="button"
                            className="rounded border px-3 py-1"
                            disabled={form.processing}
                            onClick={() => {
                                form.transform((data) => ({
                                    ...data,
                                    negative_result_option: asksRefund
                                        ? data.negative_result_option
                                        : '',
                                    boxes: Object.fromEntries(
                                        Object.entries(data.boxes).map(
                                            ([box, value]) => [
                                                box,
                                                plainAmount(value),
                                            ],
                                        ),
                                    ),
                                }));
                                form.post('/tax/declarations/filings', {
                                    forceFormData: true,
                                    preserveScroll: true,
                                    onSuccess: () => form.reset(),
                                });
                            }}
                        >
                            {t('Record filing')}
                        </button>
                    </div>
                </section>
            ) : (
                <p className="text-sm">
                    {t(
                        'Not available: the link between files and filings has not been migrated.',
                    )}
                </p>
            )}
        </>
    );
}
