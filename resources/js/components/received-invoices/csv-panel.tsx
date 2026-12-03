import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { QuickSupplier } from '@/components/quick-supplier';
import type { QuickSupplierValue } from '@/components/quick-supplier';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';

type Row = {
    id: number;
    batch_id: number;
    status: string;
    document: Record<string, string | number | null>;
    errors: string[];
    expense_id: number | null;
    evidence: string | null;
    created_at: string;
    accounting_date: string | null;
    template_version?: number;
};
type Supplier = { id: number; legal_name: string; tax_id: string | null };
type Category = { id: number; name: string };
const blank = {
    supplier_id: '',
    supplier_tax_id: '',
    expense_category_id: '',
    supplier_number: '',
    issue_date: '',
    operation_date: '',
    received_date: '',
    due_date: '',
    taxable_base: '',
    vat_rate: '',
    vat_amount: '',
    withholding_rate: '0',
    withholding_amount: '0',
    total: '',
    notes: '',
    evidence: null as File | null,
};
type FormData = typeof blank;

export type CsvPanelProps = {
    rows: Row[];
    suppliers: Supplier[];
    categories: Category[];
    selectedYear: number;
    canManageSuppliers: boolean;
};

const input =
    'min-w-0 w-full rounded-md border bg-background px-3 py-2 text-sm';

/**
 * CSV bulk load: rows are staged, reviewed and confirmed through the same
 * intake as the form. Template v1 rows (REG-2026) can still be corrected here;
 * v2 rows are corrected in the spreadsheet and imported again.
 */
export function CsvImportPanel({
    rows,
    suppliers,
    categories,
    selectedYear,
    canManageSuppliers,
}: CsvPanelProps) {
    const { locale } = useLocale();
    const t = (key: string) => translate(key, locale);
    const [addedSuppliers, setAddedSuppliers] = useState<QuickSupplierValue[]>(
        [],
    );
    const allSuppliers = [
        ...suppliers,
        ...addedSuppliers.filter(
            (item) => !suppliers.some((supplier) => supplier.id === item.id),
        ),
    ];
    const [editing, setEditing] = useState<number | null>(null);
    const [confirming, setConfirming] = useState<number | null>(null);
    const [accountingDate, setAccountingDate] = useState('');
    const [confirmError, setConfirmError] = useState('');
    const form = useForm<FormData>(blank);
    const csv = useForm<{ csv: File | null }>({ csv: null });

    function edit(row: Row) {
        const values = { ...blank };
        (Object.keys(blank) as (keyof FormData)[]).forEach((key) => {
            if (key !== 'evidence') {
                values[key] = String(row.document[key] ?? blank[key]);
            }
        });
        setEditing(row.id);
        form.setData(values);
        form.setDefaults(values);
        form.clearErrors();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function startConfirm(row: Row) {
        setConfirming(row.id);
        setConfirmError('');
        setAccountingDate(
            row.accounting_date ?? String(row.document.accounting_date ?? ''),
        );
    }

    function save(event: React.FormEvent) {
        event.preventDefault();
        form.post(`/billing/historical-invoices/${editing}`, {
            forceFormData: true,
            onSuccess: () => {
                form.setDefaults(blank);
                form.setData(blank);
                setEditing(null);
            },
        });
    }

    const field = ({
        name,
        label,
        type = 'text',
    }: {
        name: Exclude<keyof FormData, 'evidence'>;
        label: string;
        type?: string;
    }) => (
        <label className="grid min-w-0 gap-1 text-sm">
            {label}
            <input
                className={input}
                type={type}
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
            />
            {form.errors[name] && (
                <span className="text-destructive">{form.errors[name]}</span>
            )}
        </label>
    );

    if (![2024, 2025, 2026].includes(selectedYear)) {
        return (
            <p role="alert" className="rounded-lg border p-5">
                {t('Select fiscal year 2024, 2025 or 2026 to import.')}
            </p>
        );
    }

    return (
        <div className="space-y-6">
            <section className="rounded-lg border p-5">
                <h2 className="mb-2 text-base font-semibold">
                    {t('Import CSV')}
                </h2>
                <p className="mb-3 text-sm text-muted-foreground">
                    {t(
                        'Up to 1 MB and 1,000 rows. Importing stages rows for review; it creates no obligations or journal entries. Each row is confirmed with the same validations as the form.',
                    )}
                </p>
                <div className="flex flex-wrap gap-4 text-sm">
                    <a
                        className="text-primary underline"
                        href="/billing/historical-invoices/template"
                    >
                        {t('Download CSV template (v2)')}
                    </a>
                    <a
                        className="text-muted-foreground underline"
                        href="/billing/historical-invoices/template?version=1"
                    >
                        {t('Previous template (v1)')}
                    </a>
                </div>
                <form
                    className="mt-3 flex flex-wrap items-center gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        csv.post('/billing/historical-invoices/import', {
                            forceFormData: true,
                        });
                    }}
                >
                    <input
                        className="max-w-full text-sm"
                        type="file"
                        accept=".csv,.txt"
                        aria-label={t('CSV file')}
                        onChange={(event) =>
                            csv.setData('csv', event.target.files?.[0] ?? null)
                        }
                    />
                    <Button disabled={csv.processing}>
                        {t('Import for review')}
                    </Button>
                    {csv.errors.csv && (
                        <span className="text-sm text-destructive">
                            {csv.errors.csv}
                        </span>
                    )}
                </form>
            </section>

            {editing !== null && (
                <section className="rounded-lg border p-5">
                    <h2 className="mb-2 text-base font-semibold">
                        {t('Correct staged row')} #{editing}
                    </h2>
                    {canManageSuppliers && (
                        <a
                            href="/suppliers/manage"
                            className="mb-4 inline-block text-sm text-primary underline"
                        >
                            {t('Create or manage suppliers')}
                        </a>
                    )}
                    <form onSubmit={save} className="grid gap-4 md:grid-cols-3">
                        <label className="grid min-w-0 gap-1 text-sm">
                            {t('Supplier')}
                            <select
                                className={input}
                                value={form.data.supplier_id}
                                onChange={(event) => {
                                    const id = event.target.value;
                                    const supplier = allSuppliers.find(
                                        (item) => String(item.id) === id,
                                    );
                                    form.setData((data) => ({
                                        ...data,
                                        supplier_id: id,
                                        supplier_tax_id:
                                            data.supplier_tax_id ||
                                            supplier?.tax_id ||
                                            '',
                                    }));
                                }}
                            >
                                <option value="">{t('Select')}</option>
                                {allSuppliers.map((supplier) => (
                                    <option
                                        key={supplier.id}
                                        value={supplier.id}
                                    >
                                        {supplier.legal_name}
                                    </option>
                                ))}
                            </select>
                            {form.errors.supplier_id && (
                                <span className="text-destructive">
                                    {form.errors.supplier_id}
                                </span>
                            )}
                        </label>
                        {canManageSuppliers && (
                            <QuickSupplier
                                onSelect={(supplier) => {
                                    setAddedSuppliers((items) => [
                                        ...items,
                                        supplier,
                                    ]);
                                    form.setData((data) => ({
                                        ...data,
                                        supplier_id: String(supplier.id),
                                        supplier_tax_id: supplier.tax_id || '',
                                    }));
                                }}
                            />
                        )}
                        {field({
                            name: 'supplier_tax_id',
                            label: t('Supplier tax ID'),
                        })}
                        <label className="grid min-w-0 gap-1 text-sm">
                            {t('Expense category')}
                            <select
                                className={input}
                                value={form.data.expense_category_id}
                                onChange={(event) =>
                                    form.setData(
                                        'expense_category_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">{t('Select')}</option>
                                {categories.map((category) => (
                                    <option
                                        key={category.id}
                                        value={category.id}
                                    >
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                            {form.errors.expense_category_id && (
                                <span className="text-destructive">
                                    {form.errors.expense_category_id}
                                </span>
                            )}
                        </label>
                        {field({
                            name: 'supplier_number',
                            label: t('Issuer invoice number'),
                        })}
                        {field({
                            name: 'issue_date',
                            label: t('Invoice date'),
                            type: 'date',
                        })}
                        {field({
                            name: 'operation_date',
                            label: t('Operation date'),
                            type: 'date',
                        })}
                        {field({
                            name: 'received_date',
                            label: t(
                                'Proven receipt date (only if different; requires review)',
                            ),
                            type: 'date',
                        })}
                        {field({
                            name: 'due_date',
                            label: t('Due date'),
                            type: 'date',
                        })}
                        {field({
                            name: 'taxable_base',
                            label: t('Taxable base'),
                        })}
                        {field({ name: 'vat_rate', label: t('VAT %') })}
                        {field({ name: 'vat_amount', label: t('VAT amount') })}
                        {field({
                            name: 'withholding_rate',
                            label: t('Withholding (%)'),
                        })}
                        {field({
                            name: 'withholding_amount',
                            label: t('Withholding amount'),
                        })}
                        {field({ name: 'total', label: t('Total') })}
                        {field({
                            name: 'notes',
                            label: t('Internal notes (optional)'),
                        })}
                        <label className="grid min-w-0 gap-1 text-sm">
                            {t('PDF evidence')}
                            <input
                                className="max-w-full"
                                type="file"
                                accept="application/pdf"
                                onChange={(event) =>
                                    form.setData(
                                        'evidence',
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                            />
                            {form.errors.evidence && (
                                <span className="text-destructive">
                                    {form.errors.evidence}
                                </span>
                            )}
                        </label>
                        <div className="flex items-end gap-2">
                            <Button type="submit" disabled={form.processing}>
                                {t('Save staged row')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    form.reset();
                                    setEditing(null);
                                }}
                            >
                                {t('Cancel')}
                            </Button>
                        </div>
                    </form>
                </section>
            )}

            <section className="rounded-lg border p-5">
                <h2 className="mb-3 text-base font-semibold">
                    {t('Staged rows')}
                </h2>
                {rows.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('There are no staged rows.')}
                    </p>
                )}
                <div className="space-y-3">
                    {rows.map((row) => {
                        const otherYear =
                            accountingDate !== '' &&
                            !accountingDate.startsWith(`${selectedYear}-`);

                        return (
                            <article
                                key={row.id}
                                className="rounded-md border p-4"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <strong>
                                        #{row.id} ·{' '}
                                        {String(
                                            row.document.supplier_number ||
                                                t('No number'),
                                        )}
                                    </strong>
                                    <span className="text-sm">
                                        {row.status === 'registered'
                                            ? t('Registrada')
                                            : t('Pending review')}
                                        {' · '}
                                        {`v${row.template_version ?? 1}`}
                                    </span>
                                </div>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {t('Batch')} {row.batch_id} ·{' '}
                                    {t('Invoice date')}{' '}
                                    {String(row.document.issue_date || '—')} ·{' '}
                                    {t('Evidence')}: {row.evidence || '—'}
                                </p>
                                {row.errors.length > 0 && (
                                    <ul className="mt-2 list-disc pl-5 text-sm text-destructive">
                                        {row.errors.map((error, index) => (
                                            <li key={index}>{error}</li>
                                        ))}
                                    </ul>
                                )}
                                {row.expense_id ? (
                                    <Link
                                        className="mt-2 inline-block text-sm text-primary underline"
                                        href={`/billing/suppliers/expense/${row.expense_id}`}
                                    >
                                        {t('Open registered invoice')}
                                    </Link>
                                ) : (
                                    <div className="mt-3 flex flex-wrap items-end gap-3">
                                        {(row.template_version ?? 1) === 1 && (
                                            <Button
                                                variant="outline"
                                                type="button"
                                                onClick={() => edit(row)}
                                            >
                                                {t('Review and correct')}
                                            </Button>
                                        )}
                                        <label className="grid min-w-0 gap-1 text-sm">
                                            {t('Accounting date')}
                                            <input
                                                className={input}
                                                type="date"
                                                value={
                                                    confirming === row.id
                                                        ? accountingDate
                                                        : ''
                                                }
                                                onFocus={() => {
                                                    if (confirming !== row.id) {
                                                        startConfirm(row);
                                                    }
                                                }}
                                                onChange={(event) =>
                                                    setAccountingDate(
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <Button
                                            type="button"
                                            disabled={
                                                confirming !== row.id ||
                                                !accountingDate ||
                                                (editing === row.id &&
                                                    form.isDirty)
                                            }
                                            onClick={() => {
                                                const message = otherYear
                                                    ? t(
                                                          'The accounting date belongs to another fiscal year. Confirm the posting in that year?',
                                                      )
                                                    : t(
                                                          'Confirm the staged data and post it on the accounting date?',
                                                      );

                                                if (window.confirm(message)) {
                                                    router.post(
                                                        `/billing/historical-invoices/${row.id}/confirm`,
                                                        {
                                                            accounting_date:
                                                                accountingDate,
                                                            confirm_other_year:
                                                                otherYear,
                                                        },
                                                        {
                                                            onError: (errors) =>
                                                                setConfirmError(
                                                                    Object.values(
                                                                        errors,
                                                                    ).join(' '),
                                                                ),
                                                        },
                                                    );
                                                }
                                            }}
                                        >
                                            {t('Confirm registration')}
                                        </Button>
                                        {confirming === row.id &&
                                            confirmError && (
                                                <p
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {confirmError}
                                                </p>
                                            )}
                                    </div>
                                )}
                            </article>
                        );
                    })}
                </div>
            </section>
        </div>
    );
}
