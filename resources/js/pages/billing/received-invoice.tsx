import { Form, Head, usePage } from '@inertiajs/react';
import { FilePlus2, Plus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { AccountingOperationFields } from '@/components/accounting/operation-fields';
import { ExpenseCalculationPreview } from '@/components/expense-calculation-preview';
import { ExpenseIssuerFields } from '@/components/expense-issuer-fields';
import type { ExpenseIssuerHandle } from '@/components/expense-issuer-fields';
import {
    FormActions,
    FormErrorSummary,
    FormSection,
} from '@/components/forms/form-layout';
import InputError from '@/components/input-error';
import { PageHeader, PageShell } from '@/components/page-shell';
import { QuickSupplier } from '@/components/quick-supplier';
import type { QuickSupplierValue } from '@/components/quick-supplier';
import { ChargeTypeField } from '@/components/received-invoices/charge-type-field';
import { CsvImportPanel } from '@/components/received-invoices/csv-panel';
import type { CsvPanelProps } from '@/components/received-invoices/csv-panel';
import { ExpenseLinesEditor } from '@/components/received-invoices/expense-lines-editor';
import { IntakeDates } from '@/components/received-invoices/intake-dates';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import { vatRowsFromLines } from '@/lib/expense-lines';
import type { ExpenseLineInput } from '@/lib/expense-lines';

type Category = { id: number; name: string };
type Supplier = {
    id: number;
    legal_name: string;
    trade_name: string | null;
    tax_id: string | null;
    country: string;
};
type Installation = {
    id: number;
    project_reference: string | null;
    site_name: string | null;
};
type Order = {
    id: number;
    number: string;
    issue_date: string;
    amount: string;
    status: string;
    supplier: { id: number; legal_name: string; tax_id: string | null } | null;
};
type Tab = 'invoice' | 'order' | 'csv';

export default function ReceivedInvoice({
    tab: initialTab,
    today,
    canRegister,
    categories,
    countries,
    suppliers,
    installations,
    orders,
    csv,
}: {
    tab: Tab;
    today: string;
    canRegister: boolean;
    categories: Category[];
    countries: { code: string; name: string }[];
    suppliers: Supplier[];
    installations: Installation[];
    orders: Order[];
    csv: CsvPanelProps | null;
}) {
    const { locale } = useLocale();
    const canInvoiceOrders = usePage().props.auth.abilities.managePurchases;
    const tabs = (
        [
            {
                name: 'invoice',
                label: translate('Invoice', locale),
                allowed: canRegister,
            },
            {
                name: 'order',
                label: translate('Linked to a purchase order', locale),
                allowed: canInvoiceOrders,
            },
            {
                name: 'csv',
                label: translate('CSV import', locale),
                allowed: csv !== null,
            },
        ] as { name: Tab; label: string; allowed: boolean }[]
    ).filter(({ allowed }) => allowed);
    const [tab, setTab] = useState<Tab>(
        tabs.some(({ name }) => name === initialTab)
            ? initialTab
            : (tabs[0]?.name ?? 'invoice'),
    );

    return (
        <PageShell>
            <Head title={translate('Register received invoice', locale)} />
            <PageHeader
                title={translate('Register received invoice', locale)}
                description={translate(
                    'One form for every supplier invoice, current or past. The CSV import feeds the same validations.',
                    locale,
                )}
                breadcrumbs={[
                    { title: translate('Billing', locale), href: '/billing' },
                    {
                        title: translate('Supplier invoices', locale),
                        href: '/billing/suppliers',
                    },
                    {
                        title: translate('Register received invoice', locale),
                        href: '/billing/supplier-invoices/new',
                    },
                ]}
            />
            {/* One row on every width: equal columns on mobile, inline tabs from sm. */}
            <nav
                className="grid border-b sm:flex sm:gap-1"
                style={{
                    gridTemplateColumns: `repeat(${tabs.length}, minmax(0, 1fr))`,
                }}
                aria-label={translate('Registration method', locale)}
            >
                {tabs.map(({ name: key, label }) => (
                    <button
                        key={key}
                        type="button"
                        aria-current={tab === key ? 'page' : undefined}
                        onClick={() => setTab(key)}
                        className={`-mb-px border-b-2 px-2 py-2 text-center text-sm leading-tight sm:px-3 sm:text-left ${tab === key ? 'border-primary font-medium' : 'border-transparent text-muted-foreground'}`}
                    >
                        {label}
                    </button>
                ))}
            </nav>
            <div className="mt-4">
                {tab === 'invoice' && canRegister ? (
                    <ExpenseInvoiceForm
                        categories={categories}
                        countries={countries}
                        suppliers={suppliers}
                        installations={installations}
                        today={today}
                    />
                ) : null}
                {tab === 'order' ? (
                    <OrderInvoiceForm orders={orders} today={today} />
                ) : null}
                {tab === 'csv' && csv ? <CsvImportPanel {...csv} /> : null}
            </div>
        </PageShell>
    );
}

function OrderInvoiceForm({
    orders,
    today,
}: {
    orders: Order[];
    today: string;
}) {
    const { locale } = useLocale();
    const [orderId, setOrderId] = useState('');

    if (orders.length === 0) {
        return (
            <p className="rounded-lg border p-5 text-sm text-muted-foreground">
                {translate(
                    'There are no purchase orders pending invoicing.',
                    locale,
                )}
            </p>
        );
    }

    return (
        <Form
            action={orderId ? `/purchases/${orderId}/invoice` : '#'}
            method="post"
            className="grid gap-4"
        >
            {({ errors, processing }) => (
                <>
                    <FormErrorSummary errors={errors} />
                    <input name="intake" type="hidden" value="unified" />
                    <FormSection
                        title={translate(
                            'Purchase order and supplier invoice',
                            locale,
                        )}
                        description={translate(
                            'The invoice is matched against the pending lines of the order. Differences require approval in the purchase file.',
                            locale,
                        )}
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label>
                                    {translate('Purchase order', locale)}
                                </Label>
                                <Select
                                    value={orderId}
                                    onValueChange={setOrderId}
                                >
                                    <SelectTrigger>
                                        <SelectValue
                                            placeholder={translate(
                                                'Select',
                                                locale,
                                            )}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {orders.map((order) => (
                                            <SelectItem
                                                key={order.id}
                                                value={String(order.id)}
                                            >
                                                {order.number} ·{' '}
                                                {order.supplier?.legal_name ??
                                                    '—'}{' '}
                                                · {money(order.amount)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="order-supplier-number">
                                    {translate('Issuer invoice number', locale)}
                                </Label>
                                <Input
                                    id="order-supplier-number"
                                    name="supplier_number"
                                    required
                                    maxLength={255}
                                />
                                <p className="text-xs text-muted-foreground">
                                    {translate(
                                        'The number printed on the supplier invoice, not the internal or journal number.',
                                        locale,
                                    )}
                                </p>
                                <InputError message={errors.supplier_number} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="order-shipping-cost">
                                    {translate(
                                        'Transport or picking (before tax)',
                                        locale,
                                    )}
                                </Label>
                                <Input
                                    id="order-shipping-cost"
                                    name="shipping_cost"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                />
                                <p className="text-xs text-muted-foreground">
                                    {translate(
                                        'If left empty, the amount pending on the order is used.',
                                        locale,
                                    )}
                                </p>
                                <InputError message={errors.shipping_cost} />
                            </div>
                            <ChargeTypeField error={errors.shipping_concept} />
                        </div>
                    </FormSection>
                    <IntakeDates
                        errors={errors}
                        today={today}
                        issueName="issue_date"
                    />
                    <FormActions
                        processing={processing || !orderId}
                        submitLabel={translate('Register invoice', locale)}
                        processingLabel={translate(
                            'Registering invoice…',
                            locale,
                        )}
                        description={translate(
                            'The invoice is posted on its accounting date and booked on its registration date.',
                            locale,
                        )}
                        icon={<FilePlus2 />}
                    />
                </>
            )}
        </Form>
    );
}

function ExpenseInvoiceForm({
    categories,
    countries,
    suppliers,
    installations,
    today,
}: {
    categories: Category[];
    countries: { code: string; name: string }[];
    suppliers: Supplier[];
    installations: Installation[];
    today: string;
}) {
    const { locale } = useLocale();
    const [addedSuppliers, setAddedSuppliers] = useState<QuickSupplierValue[]>(
        [],
    );
    const [selectedSupplier, setSelectedSupplier] = useState('none');
    const issuerRef = useRef<ExpenseIssuerHandle>(null);
    const canManageSuppliers = usePage().props.auth.abilities.manageCatalog;
    const allSuppliers = [
        ...suppliers,
        ...addedSuppliers.filter(
            (item) => !suppliers.some((supplier) => supplier.id === item.id),
        ),
    ];
    const canUseGroupedCalculation = usePage<{
        canUseGroupedCalculation: boolean;
    }>().props.canUseGroupedCalculation;
    const [taxLines, setTaxLines] = useState([
        {
            calculationId: 'initial-line',
            kind: 'vat',
            base: 0,
            rate: 21,
            deductible: 100,
            quota: null as number | null,
        },
    ]);
    const [items, setItems] = useState<ExpenseLineInput[]>([]);
    const changeItems = (next: ExpenseLineInput[]) => {
        setItems(next);
        setTaxLines((rows) =>
            vatRowsFromLines(rows, next, () => ({
                calculationId: crypto.randomUUID(),
                kind: 'vat',
                base: 0,
                rate: 21,
                deductible: 100,
                quota: null,
            })),
        );
    };
    const [withholdingRate, setWithholdingRate] = useState(0);
    const [currency, setCurrency] = useState('EUR');
    const subtotal = taxLines
        .filter((line) => line.kind === 'vat')
        .reduce((sum, line) => sum + line.base, 0);
    const taxAmount = taxLines.reduce(
        (sum, line) =>
            sum +
            (line.quota ??
                Math.round(((line.base * line.rate) / 100 + 1e-9) * 100) / 100),
        0,
    );
    const withholdingAmount = (subtotal * withholdingRate) / 100;
    const total = subtotal + taxAmount - withholdingAmount;

    return (
        <Form
            action="/expenses"
            method="post"
            encType="multipart/form-data"
            className="grid gap-4"
        >
            {({ errors, processing }) => (
                <>
                    <FormErrorSummary errors={errors} />
                    <ExpenseCalculationPreview
                        available={canUseGroupedCalculation}
                        lineIds={taxLines.map((line) => line.calculationId)}
                    />
                    <input name="intake" type="hidden" value="unified" />
                    <input
                        name="subtotal"
                        type="hidden"
                        value={subtotal.toFixed(2)}
                    />
                    <input
                        name="tax_amount"
                        type="hidden"
                        value={taxAmount.toFixed(2)}
                    />
                    <input
                        name="withholding_amount"
                        type="hidden"
                        value={withholdingAmount.toFixed(2)}
                    />
                    <FormSection
                        title={translate('Document and supplier', locale)}
                        description={translate(
                            'Identify the supporting document, issuer, category and related installation.',
                            locale,
                        )}
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <SelectField
                                label={translate(
                                    'Fiscal document type',
                                    locale,
                                )}
                                name="type"
                                error={errors.type}
                                options={[
                                    [
                                        'invoice',
                                        translate('Full invoice', locale),
                                    ],
                                    [
                                        'receipt',
                                        translate('Receipt / ticket', locale),
                                    ],
                                    [
                                        'simplified_invoice',
                                        translate('Simplified invoice', locale),
                                    ],
                                    [
                                        'other',
                                        translate(
                                            'Other supporting document',
                                            locale,
                                        ),
                                    ],
                                ]}
                            />
                            <SelectField
                                label={translate('Category', locale)}
                                name="expense_category_id"
                                error={errors.expense_category_id}
                                placeholder={translate(
                                    'Choose a category',
                                    locale,
                                )}
                                options={categories.map((c) => [
                                    String(c.id),
                                    c.name,
                                ])}
                            />
                            <div className="grid gap-2">
                                <Label>Proveedor (opcional)</Label>
                                <Select
                                    name="supplier_id"
                                    value={selectedSupplier}
                                    onValueChange={(value) => {
                                        setSelectedSupplier(value);
                                        const supplier = allSuppliers.find(
                                            (item) => String(item.id) === value,
                                        );

                                        if (supplier) {
                                            issuerRef.current?.applySupplier(
                                                supplier,
                                            );
                                        }
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            Sin proveedor asociado
                                        </SelectItem>
                                        {allSuppliers.map((supplier) => (
                                            <SelectItem
                                                key={supplier.id}
                                                value={String(supplier.id)}
                                            >
                                                {supplier.legal_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.supplier_id} />
                                {canManageSuppliers && (
                                    <QuickSupplier
                                        onSelect={(supplier) => {
                                            setAddedSuppliers((items) => [
                                                ...items,
                                                supplier,
                                            ]);
                                            setSelectedSupplier(
                                                String(supplier.id),
                                            );
                                            issuerRef.current?.applySupplier(
                                                supplier,
                                            );
                                        }}
                                    />
                                )}
                            </div>
                            <SelectField
                                label={translate(
                                    'Installation (optional)',
                                    locale,
                                )}
                                name="installation_id"
                                error={errors.installation_id}
                                options={[
                                    [
                                        'none',
                                        translate(
                                            'No linked installation',
                                            locale,
                                        ),
                                    ],
                                    ...installations.map((installation) => [
                                        String(installation.id),
                                        installation.project_reference ||
                                            installation.site_name ||
                                            `#${installation.id}`,
                                    ]),
                                ]}
                            />
                            <Field
                                label={translate(
                                    'Issuer invoice number',
                                    locale,
                                )}
                                name="document_number"
                                error={errors.document_number}
                            />
                            <Field
                                label={translate(
                                    'Invoice series (optional)',
                                    locale,
                                )}
                                name="invoice_series"
                                error={errors.invoice_series}
                            />
                            <ExpenseIssuerFields
                                errors={errors}
                                countries={countries}
                                ref={issuerRef}
                            />
                            <SelectField
                                label={translate('VAT treatment', locale)}
                                name="tax_regime"
                                error={errors.tax_regime}
                                options={[
                                    ['standard', translate('Standard', locale)],
                                    ['exempt', translate('Exempt', locale)],
                                    [
                                        'non_subject',
                                        translate('Not subject to VAT', locale),
                                    ],
                                    [
                                        'reverse_charge',
                                        translate('Reverse charge', locale),
                                    ],
                                    [
                                        'intra_community',
                                        translate('Intra-Community', locale),
                                    ],
                                    ['import', translate('Import', locale)],
                                ]}
                            />
                            <Field
                                label={translate(
                                    'Deductible expense (%)',
                                    locale,
                                )}
                                name="deductible_expense_percent"
                                type="number"
                                value="100"
                                step="0.01"
                                error={errors.deductible_expense_percent}
                            />
                        </div>
                    </FormSection>

                    <IntakeDates
                        errors={errors}
                        today={today}
                        issueName="expense_date"
                    />

                    <FormSection
                        title="Conceptos (opcional)"
                        description="Copia las líneas de la factura. La base de cada tipo de IVA se rellena sola con su suma; no mueven existencias."
                    >
                        <ExpenseLinesEditor
                            lines={items}
                            onChange={changeItems}
                            errors={errors}
                            currency={currency}
                        />
                    </FormSection>

                    <FormSection
                        title={translate('Tax breakdown', locale)}
                        description={translate(
                            'Add one row for each VAT rate shown on the document.',
                            locale,
                        )}
                    >
                        <div className="flex items-center justify-between gap-3">
                            <span aria-hidden="true" />
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setTaxLines((lines) => [
                                        ...lines,
                                        {
                                            calculationId: crypto.randomUUID(),
                                            kind: 'vat',
                                            base: 0,
                                            rate: 21,
                                            deductible: 100,
                                            quota: null,
                                        },
                                    ])
                                }
                            >
                                <Plus />
                                {translate('Add tax rate', locale)}
                            </Button>
                        </div>
                        {taxLines.map((line, index) => {
                            const quota =
                                line.quota ??
                                Math.round(
                                    ((line.base * line.rate) / 100 + 1e-9) *
                                        100,
                                ) / 100;

                            return (
                                <div
                                    key={line.calculationId}
                                    className="grid gap-3 border-t pt-3 sm:grid-cols-[1.2fr_1fr_1fr_1fr_1fr_auto] sm:items-end"
                                >
                                    <SelectField
                                        label={translate('Tax', locale)}
                                        name={`tax_lines[${index}][kind]`}
                                        onValueChange={(value) =>
                                            setTaxLines((lines) =>
                                                lines.map((item, itemIndex) =>
                                                    itemIndex === index
                                                        ? {
                                                              ...item,
                                                              kind: value,
                                                              deductible:
                                                                  value ===
                                                                  'equivalence_surcharge'
                                                                      ? 0
                                                                      : item.deductible,
                                                          }
                                                        : item,
                                                ),
                                            )
                                        }
                                        options={[
                                            ['vat', translate('VAT', locale)],
                                            [
                                                'equivalence_surcharge',
                                                translate(
                                                    'Equivalence surcharge',
                                                    locale,
                                                ),
                                            ],
                                        ]}
                                    />
                                    <FiscalNumber
                                        label={translate(
                                            'Taxable base',
                                            locale,
                                        )}
                                        name={`tax_lines[${index}][taxable_base]`}
                                        value={line.base}
                                        onChange={(value) =>
                                            setTaxLines((lines) =>
                                                lines.map((item, itemIndex) =>
                                                    itemIndex === index
                                                        ? {
                                                              ...item,
                                                              base: value,
                                                              quota: null,
                                                          }
                                                        : item,
                                                ),
                                            )
                                        }
                                        error={
                                            errors[
                                                `tax_lines.${index}.taxable_base`
                                            ]
                                        }
                                    />
                                    <FiscalNumber
                                        label={translate('Rate (%)', locale)}
                                        name={`tax_lines[${index}][tax_rate]`}
                                        value={line.rate}
                                        onChange={(value) =>
                                            setTaxLines((lines) =>
                                                lines.map((item, itemIndex) =>
                                                    itemIndex === index
                                                        ? {
                                                              ...item,
                                                              rate: value,
                                                              quota: null,
                                                          }
                                                        : item,
                                                ),
                                            )
                                        }
                                        error={
                                            errors[
                                                `tax_lines.${index}.tax_rate`
                                            ]
                                        }
                                    />
                                    <div className="grid gap-2">
                                        <FiscalNumber
                                            label={translate(
                                                'Tax amount',
                                                locale,
                                            )}
                                            name={`tax_lines[${index}][tax_amount]`}
                                            value={quota}
                                            onChange={(value) =>
                                                setTaxLines((lines) =>
                                                    lines.map(
                                                        (item, itemIndex) =>
                                                            itemIndex === index
                                                                ? {
                                                                      ...item,
                                                                      quota: value,
                                                                  }
                                                                : item,
                                                    ),
                                                )
                                            }
                                            error={
                                                errors[
                                                    `tax_lines.${index}.tax_amount`
                                                ]
                                            }
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            {translate(
                                                'Use the supplier invoice amount. Up to 0.02 difference per tax line; changing the base or rate recalculates it.',
                                                locale,
                                            )}
                                        </p>
                                    </div>
                                    <FiscalNumber
                                        label={translate(
                                            'Deductible (%)',
                                            locale,
                                        )}
                                        name={`tax_lines[${index}][deductible_percent]`}
                                        value={line.deductible}
                                        onChange={(value) =>
                                            setTaxLines((lines) =>
                                                lines.map((item, itemIndex) =>
                                                    itemIndex === index
                                                        ? {
                                                              ...item,
                                                              deductible: value,
                                                          }
                                                        : item,
                                                ),
                                            )
                                        }
                                        error={
                                            errors[
                                                `tax_lines.${index}.deductible_percent`
                                            ]
                                        }
                                    />
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        disabled={taxLines.length === 1}
                                        onClick={() =>
                                            setTaxLines((lines) =>
                                                lines.filter(
                                                    (_, itemIndex) =>
                                                        itemIndex !== index,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            );
                        })}
                    </FormSection>

                    <FormSection
                        title={translate('Withholding and totals', locale)}
                        description={translate(
                            'Check the withholding and final amount before registering the expense.',
                            locale,
                        )}
                    >
                        <div className="mb-4 grid gap-4 sm:grid-cols-3">
                            <div className="grid content-start gap-2">
                                <Label htmlFor="expense-currency">
                                    {translate('Invoice currency', locale)}
                                </Label>
                                <Input
                                    id="expense-currency"
                                    name="currency_code"
                                    required
                                    minLength={3}
                                    maxLength={3}
                                    value={currency}
                                    onChange={(event) =>
                                        setCurrency(
                                            event.target.value.toUpperCase(),
                                        )
                                    }
                                />
                                <InputError message={errors.currency_code} />
                            </div>
                            {currency !== 'EUR' && (
                                <div className="grid gap-2 sm:col-span-2">
                                    <Label htmlFor="expense-rate">
                                        {translate(
                                            'Exchange rate: units per euro',
                                            locale,
                                        )}
                                    </Label>
                                    <Input
                                        id="expense-rate"
                                        name="exchange_rate"
                                        type="number"
                                        min="0.000001"
                                        step="0.000001"
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {translate(
                                            'Type the amounts of the invoice in its currency: they are saved in euros. Without the rate the expense waits outside VAT and accounting.',
                                            locale,
                                        )}
                                    </p>
                                    <InputError
                                        message={errors.exchange_rate}
                                    />
                                </div>
                            )}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <FiscalNumber
                                label={translate('Withholding (%)', locale)}
                                name="withholding_rate"
                                value={withholdingRate}
                                onChange={setWithholdingRate}
                                error={errors.withholding_rate}
                            />
                            <div className="grid gap-2 text-sm">
                                <span className="text-muted-foreground">
                                    {translate('Withholding amount', locale)}
                                </span>
                                <strong>
                                    {money(
                                        withholdingAmount.toFixed(2),
                                        currency,
                                    )}
                                </strong>
                            </div>
                            <div className="grid gap-2 text-sm">
                                <span className="text-muted-foreground">
                                    {translate('Document total', locale)}
                                </span>
                                <strong className="text-lg">
                                    {money(total.toFixed(2), currency)}
                                </strong>
                            </div>
                        </div>
                    </FormSection>

                    <FormSection
                        title={translate('Evidence and notes', locale)}
                        description={translate(
                            'Attach the fiscal evidence and record any accounting context.',
                            locale,
                        )}
                    >
                        <div className="grid gap-2">
                            <Label>
                                {translate('Receipts or invoices', locale)}
                            </Label>
                            <Input
                                name="attachments[]"
                                type="file"
                                multiple
                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                            />
                            <InputError
                                message={
                                    errors.attachments ||
                                    errors['attachments.0']
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label>{translate('Notes', locale)}</Label>
                            <textarea
                                name="notes"
                                className="min-h-20 rounded-md border bg-transparent p-3 text-sm"
                            />
                            <InputError message={errors.notes} />
                            <InputError message={errors.accounting} />
                        </div>
                    </FormSection>
                    <AccountingOperationFields kind="expense" />
                    <FormActions
                        processing={processing}
                        submitLabel={translate('Register expense', locale)}
                        processingLabel={translate(
                            'Registering expense…',
                            locale,
                        )}
                        description={translate(
                            'The expense will be posted with its fiscal breakdown and supporting evidence.',
                            locale,
                        )}
                        icon={<FilePlus2 />}
                    />
                </>
            )}
        </Form>
    );
}

function SelectField({
    label,
    name,
    options,
    error,
    onValueChange,
    placeholder,
}: {
    label: string;
    name: string;
    options: string[][];
    error?: string;
    onValueChange?: (value: string) => void;
    /** Starts empty and forces an explicit choice. */
    placeholder?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            <Select
                name={name}
                defaultValue={placeholder ? undefined : options[0]?.[0]}
                required={Boolean(placeholder)}
                onValueChange={onValueChange}
            >
                <SelectTrigger aria-label={label} aria-invalid={Boolean(error)}>
                    <SelectValue placeholder={placeholder} />
                </SelectTrigger>
                <SelectContent>
                    {options.map(([id, text]) => (
                        <SelectItem key={id} value={id}>
                            {text}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}
function FiscalNumber({
    label,
    name,
    value,
    onChange,
    error,
}: {
    label: string;
    name: string;
    value: number;
    onChange: (value: number) => void;
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            <Input
                name={name}
                type="number"
                min="0"
                step="0.01"
                value={value}
                onChange={(event) => onChange(Number(event.target.value))}
            />
            <InputError message={error} />
        </div>
    );
}
function Field({
    label,
    name,
    type = 'text',
    value,
    step,
    error,
}: {
    label: string;
    name: string;
    type?: string;
    value?: string;
    step?: string;
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            <Input name={name} type={type} defaultValue={value} step={step} />
            <InputError message={error} />
        </div>
    );
}

const money = (v: string, currency = 'EUR') =>
    new Intl.NumberFormat(document.documentElement.lang, {
        style: 'currency',
        // An unfinished code is not a valid currency yet.
        currency: /^[A-Z]{3}$/.test(currency) ? currency : 'EUR',
    }).format(Number(v));

ReceivedInvoice.layout = {
    breadcrumbs: [{ title: 'Supplier invoices', href: '/billing/suppliers' }],
};
