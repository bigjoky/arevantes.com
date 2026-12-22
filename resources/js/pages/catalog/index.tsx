import '../../../css/supply-mobile.css';
import { Head, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ThirdPartyNumberField } from '@/components/accounting/third-party-number-field';
import {
    FormActions,
    FormErrorSummary,
    FormSection,
} from '@/components/forms/form-layout';
import InputError from '@/components/input-error';
import LocationFields from '@/components/locations/location-fields';
import Dialog from '@/components/projects/protected-dialog';
import Form from '@/components/projects/protected-form';
import { SupplyDialogContent as DialogContent } from '@/components/supply/workspace';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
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
import { productLineLabels } from '@/lib/business-lines';
import type { ProductLine } from '@/lib/business-lines';

type Unit = { id: number; name: string; symbol: string };
type TaxRate = { id: number; name: string; rate: string; is_default: boolean };
type AccountingAccount = {
    code: string;
    name: string;
    type: 'income' | 'expense';
};
type Product = {
    id: number;
    type: 'product' | 'service';
    sku: string | null;
    name: string;
    description: string | null;
    business_lines: ProductLine[] | null;
    sale_price: string;
    cost_price: string;
    track_stock: boolean;
    track_serials: boolean;
    supply_criticality: 'low' | 'standard' | 'critical';
    preferred_lead_time_days: number;
    is_active: boolean;
    unit_id: number;
    tax_rate_id: number;
    sale_account_code: string;
    purchase_account_code: string;
    unit: Unit;
    tax_rate: TaxRate;
    components: ProductComponent[];
};
type ProductComponent = {
    id?: number;
    component_product_id: number;
    quantity: string;
    fulfillment_kind: 'stock' | 'activity' | 'recurring' | 'none';
    visibility: 'detailed' | 'summary' | 'hidden';
    interval_months: number | null;
    product: Pick<Product, 'id' | 'name' | 'sku' | 'cost_price'>;
};
type Supplier = {
    id: number;
    account_number?: number | null;
    legal_name: string;
    trade_name: string | null;
    tax_id: string | null;
    email: string | null;
    phone: string | null;
    address_line_1: string | null;
    address_line_2: string | null;
    postal_code: string | null;
    city: string | null;
    locality: string | null;
    province: string | null;
    country: string;
    iban: string | null;
    bic: string | null;
    payment_terms_days: number;
    notes: string | null;
    is_active: boolean;
};
type Series = {
    id: number;
    document_type: string;
    name: string;
    prefix: string;
    next_number: number;
    fiscal_year: number | null;
};
type Tab = 'items' | 'suppliers' | 'settings';

export default function CatalogIndex({
    initialTab,
    products,
    suppliers,
    units,
    taxRates,
    documentSeries,
    accountingAccounts,
}: {
    initialTab: Tab;
    products: Product[];
    suppliers: Supplier[];
    units: Unit[];
    taxRates: TaxRate[];
    documentSeries: Series[];
    accountingAccounts: AccountingAccount[];
}) {
    const tab = initialTab;
    const { locale } = useLocale();
    const title = {
        items: 'Products & services',
        suppliers: 'Suppliers',
        settings: 'Configuration',
    }[tab];

    return (
        <>
            <Head title={translate(title, locale)} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-xl font-semibold">
                        {translate(title, locale)}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Products, services, suppliers and document
                        configuration.
                    </p>
                </header>

                {tab === 'items' && (
                    <section>
                        <div className="mb-4 flex items-center justify-between gap-3">
                            <div>
                                <h2 className="font-semibold">
                                    Products & services
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Commercial and inventory master data.
                                </p>
                            </div>
                            <ProductDialog
                                units={units}
                                taxRates={taxRates}
                                accountingAccounts={accountingAccounts}
                                catalogProducts={products}
                            />
                        </div>
                        <div className="overflow-x-auto border-y">
                            <table className="w-full min-w-[54rem] text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="py-2">Code</th>
                                        <th>Item</th>
                                        <th>Type</th>
                                        <th>Unit</th>
                                        <th>Cost</th>
                                        <th>Sale</th>
                                        <th>Tax</th>
                                        <th>Control</th>
                                        <th className="w-24" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {products.map((product) => (
                                        <tr
                                            key={product.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="py-3 font-mono text-xs">
                                                {product.sku || '—'}
                                            </td>
                                            <td>
                                                <div className="font-medium">
                                                    {product.name}
                                                </div>
                                                {product.business_lines &&
                                                    product.business_lines
                                                        .length > 0 && (
                                                        <div className="mt-1 flex flex-wrap gap-1">
                                                            {product.business_lines.map(
                                                                (line) => (
                                                                    <Badge
                                                                        key={
                                                                            line
                                                                        }
                                                                        variant="outline"
                                                                        className="text-[10px]"
                                                                    >
                                                                        {
                                                                            productLineLabels[
                                                                                line
                                                                            ]
                                                                        }
                                                                    </Badge>
                                                                ),
                                                            )}
                                                        </div>
                                                    )}
                                                {!product.is_active && (
                                                    <span className="text-xs text-muted-foreground">
                                                        Inactive
                                                    </span>
                                                )}
                                            </td>
                                            <td>
                                                <Badge variant="secondary">
                                                    {product.type}
                                                </Badge>
                                                {product.track_stock && (
                                                    <Badge
                                                        variant={
                                                            product.supply_criticality ===
                                                            'critical'
                                                                ? 'destructive'
                                                                : 'outline'
                                                        }
                                                        className="ml-1"
                                                    >
                                                        {
                                                            product.supply_criticality
                                                        }
                                                    </Badge>
                                                )}
                                            </td>
                                            <td>{product.unit.symbol}</td>
                                            <td>{money(product.cost_price)}</td>
                                            <td className="font-medium">
                                                {money(product.sale_price)}
                                            </td>
                                            <td>{product.tax_rate.rate}%</td>
                                            <td className="text-xs text-muted-foreground">
                                                {product.components.length > 0
                                                    ? `Compuesto · ${product.components.length}`
                                                    : product.track_serials
                                                      ? 'Serials'
                                                      : product.track_stock
                                                        ? 'Stock'
                                                        : 'None'}
                                            </td>
                                            <td>
                                                <div className="flex justify-end gap-1">
                                                    <ProductDialog
                                                        product={product}
                                                        units={units}
                                                        taxRates={taxRates}
                                                        catalogProducts={
                                                            products
                                                        }
                                                        accountingAccounts={
                                                            accountingAccounts
                                                        }
                                                    />
                                                    <DeleteButton
                                                        action={`/catalog/products/${product.id}`}
                                                        label={product.name}
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {products.length === 0 && (
                                <Empty text="No products or services yet." />
                            )}
                        </div>
                    </section>
                )}

                {tab === 'suppliers' && (
                    <section>
                        <div className="mb-4 flex items-center justify-between gap-3">
                            <div>
                                <h2 className="font-semibold">Suppliers</h2>
                                <p className="text-sm text-muted-foreground">
                                    Purchasing and payment information.
                                </p>
                            </div>
                            <SupplierDialog />
                        </div>
                        <div className="grid gap-3 md:hidden">
                            {suppliers.map((supplier) => (
                                <article
                                    key={supplier.id}
                                    className="grid gap-3 rounded-lg border p-4"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <h3 className="truncate font-medium">
                                                {supplier.legal_name}
                                            </h3>
                                            <p className="text-xs text-muted-foreground">
                                                {supplier.trade_name ||
                                                    supplier.tax_id ||
                                                    'No tax ID'}
                                            </p>
                                        </div>
                                        {!supplier.is_active && (
                                            <Badge variant="outline">
                                                Inactive
                                            </Badge>
                                        )}
                                    </div>
                                    <dl className="grid grid-cols-2 gap-3 text-sm">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Contact
                                            </dt>
                                            <dd className="break-words">
                                                {supplier.email ||
                                                    supplier.phone ||
                                                    '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Payment
                                            </dt>
                                            <dd>
                                                {supplier.payment_terms_days}{' '}
                                                days
                                            </dd>
                                        </div>
                                        <div className="col-span-2">
                                            <dt className="text-xs text-muted-foreground">
                                                Location
                                            </dt>
                                            <dd>
                                                {[
                                                    supplier.locality,
                                                    supplier.city,
                                                    supplier.province,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ') || '—'}
                                            </dd>
                                        </div>
                                    </dl>
                                    <div className="flex justify-end gap-1 border-t pt-2">
                                        <SupplierDialog supplier={supplier} />
                                        <DeleteButton
                                            action={`/catalog/suppliers/${supplier.id}`}
                                            label={supplier.legal_name}
                                        />
                                    </div>
                                </article>
                            ))}
                        </div>
                        <div className="hidden overflow-x-auto border-y md:block">
                            <table className="w-full min-w-[48rem] text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="py-2">Supplier</th>
                                        <th>Tax ID</th>
                                        <th>Contact</th>
                                        <th>Location</th>
                                        <th>Payment</th>
                                        <th className="w-24" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {suppliers.map((supplier) => (
                                        <tr
                                            key={supplier.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="py-3">
                                                <div className="font-medium">
                                                    {supplier.legal_name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {supplier.trade_name ||
                                                        (!supplier.is_active
                                                            ? 'Inactive'
                                                            : '')}
                                                </div>
                                            </td>
                                            <td>{supplier.tax_id || '—'}</td>
                                            <td>
                                                <div>
                                                    {supplier.email || '—'}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {supplier.phone}
                                                </div>
                                            </td>
                                            <td>
                                                {[
                                                    supplier.locality,
                                                    supplier.city,
                                                    supplier.province,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ') || '—'}
                                            </td>
                                            <td>
                                                {supplier.payment_terms_days}{' '}
                                                days
                                            </td>
                                            <td>
                                                <div className="flex justify-end gap-1">
                                                    <SupplierDialog
                                                        supplier={supplier}
                                                    />
                                                    <DeleteButton
                                                        action={`/catalog/suppliers/${supplier.id}`}
                                                        label={
                                                            supplier.legal_name
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {suppliers.length === 0 && (
                            <Empty text="No suppliers yet." />
                        )}
                    </section>
                )}

                {tab === 'settings' && (
                    <section className="grid gap-8 xl:grid-cols-3">
                        <ConfigList
                            title="Units"
                            rows={units.map((unit) => [unit.name, unit.symbol])}
                        />
                        <ConfigList
                            title="Tax rates"
                            rows={taxRates.map((tax) => [
                                tax.name,
                                `${tax.rate}%${tax.is_default ? ' · Default' : ''}`,
                            ])}
                        />
                        <ConfigList
                            title="Document series"
                            rows={documentSeries.map((series) => [
                                series.document_type.replaceAll('_', ' '),
                                `${series.prefix}-${series.fiscal_year ?? ''} · next ${series.next_number}`,
                            ])}
                        />
                    </section>
                )}
            </div>
        </>
    );
}

export function ProductDialog({
    product,
    units,
    taxRates,
    accountingAccounts,
    catalogProducts,
}: {
    product?: Product;
    units: Unit[];
    taxRates: TaxRate[];
    accountingAccounts: AccountingAccount[];
    catalogProducts: Product[];
}) {
    const [open, setOpen] = useState(false);
    const [components, setComponents] = useState<ProductComponent[]>(
        product?.components ?? [],
    );
    const defaultTax =
        product?.tax_rate_id ?? taxRates.find((tax) => tax.is_default)?.id;
    const updateComponent = (index: number, data: Partial<ProductComponent>) =>
        setComponents((current) =>
            current.map((item, position) =>
                position === index ? { ...item, ...data } : item,
            ),
        );

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                setOpen(nextOpen);

                if (nextOpen) {
                    setComponents(product?.components ?? []);
                }
            }}
        >
            <DialogTrigger asChild>
                <Button
                    size={product ? 'icon' : 'default'}
                    variant={product ? 'ghost' : 'default'}
                    title={product ? 'Edit item' : undefined}
                >
                    {product ? (
                        <Pencil />
                    ) : (
                        <>
                            <Plus /> New item
                        </>
                    )}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92dvh] w-[calc(100%-1rem)] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {product ? 'Edit item' : 'New product or service'}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    action={
                        product
                            ? `/catalog/products/${product.id}`
                            : '/catalog/products'
                    }
                    method={product ? 'patch' : 'post'}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <FormErrorSummary errors={errors} />
                            <FormSection
                                title="Item identity"
                                description="Core catalog, unit and tax information."
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <SelectField
                                        label="Type"
                                        name="type"
                                        value={product?.type ?? 'product'}
                                        options={[
                                            ['product', 'Product'],
                                            ['service', 'Service'],
                                        ]}
                                    />
                                    <Field
                                        label="SKU / code"
                                        name="sku"
                                        value={product?.sku}
                                        error={errors.sku}
                                    />
                                    <Field
                                        label="Name"
                                        name="name"
                                        value={product?.name}
                                        error={errors.name}
                                        className="sm:col-span-2"
                                    />
                                    <Field
                                        label="Description"
                                        name="description"
                                        value={product?.description}
                                        className="sm:col-span-2"
                                    />
                                    <SelectField
                                        label="Unit"
                                        name="unit_id"
                                        value={String(
                                            product?.unit_id ?? units[0]?.id,
                                        )}
                                        options={units.map((unit) => [
                                            String(unit.id),
                                            `${unit.name} (${unit.symbol})`,
                                        ])}
                                    />
                                    <SelectField
                                        label="Tax"
                                        name="tax_rate_id"
                                        value={String(defaultTax ?? '')}
                                        options={taxRates.map((tax) => [
                                            String(tax.id),
                                            `${tax.name} · ${tax.rate}%`,
                                        ])}
                                    />
                                </div>
                            </FormSection>
                            <FormSection
                                title="Prices and planning"
                                description="Commercial values, accounting allocation and supply expectations."
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Cost price"
                                        name="cost_price"
                                        value={product?.cost_price ?? '0'}
                                        inputMode="decimal"
                                        error={errors.cost_price}
                                    />
                                    <Field
                                        label="Sale price"
                                        name="sale_price"
                                        value={product?.sale_price ?? '0'}
                                        inputMode="decimal"
                                        error={errors.sale_price}
                                    />
                                    <SelectField
                                        label="Sales account"
                                        name="sale_account_code"
                                        value={
                                            product?.sale_account_code ??
                                            (product?.type === 'service'
                                                ? '705'
                                                : '700')
                                        }
                                        options={accountingAccounts
                                            .filter(
                                                (account) =>
                                                    account.type === 'income',
                                            )
                                            .map((account) => [
                                                account.code,
                                                `${account.code} · ${account.name}`,
                                            ])}
                                    />
                                    <SelectField
                                        label="Purchase account"
                                        name="purchase_account_code"
                                        value={
                                            product?.purchase_account_code ??
                                            '600'
                                        }
                                        options={accountingAccounts
                                            .filter(
                                                (account) =>
                                                    account.type === 'expense',
                                            )
                                            .map((account) => [
                                                account.code,
                                                `${account.code} · ${account.name}`,
                                            ])}
                                    />
                                    <SelectField
                                        label="Supply criticality"
                                        name="supply_criticality"
                                        value={
                                            product?.supply_criticality ??
                                            'standard'
                                        }
                                        options={[
                                            ['low', 'Low'],
                                            ['standard', 'Standard'],
                                            ['critical', 'Critical spare'],
                                        ]}
                                    />
                                    <Field
                                        label="Preferred lead time (days)"
                                        name="preferred_lead_time_days"
                                        value={String(
                                            product?.preferred_lead_time_days ??
                                                7,
                                        )}
                                        type="number"
                                        min="0"
                                        max="365"
                                        error={errors.preferred_lead_time_days}
                                    />
                                </div>
                            </FormSection>
                            <FormSection
                                title="Business lines"
                                description="Classify this material or service so quotes and supply planning can reuse it by activity."
                            >
                                <input
                                    type="hidden"
                                    name="business_lines_submitted"
                                    value="1"
                                />
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {Object.entries(productLineLabels).map(
                                        ([line, label]) => (
                                            <label
                                                key={line}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    name="business_lines[]"
                                                    value={line}
                                                    defaultChecked={product?.business_lines?.includes(
                                                        line as ProductLine,
                                                    )}
                                                    className="size-4"
                                                />
                                                {label}
                                            </label>
                                        ),
                                    )}
                                </div>
                            </FormSection>
                            <FormSection
                                title="Reusable composition"
                                description="Add products or services that will be copied to the technical breakdown of the proposal."
                            >
                                <div className="grid min-w-0 gap-3">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 flex-1" />
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={
                                                !catalogProducts.some(
                                                    (item) =>
                                                        item.id !== product?.id,
                                                )
                                            }
                                            onClick={() => {
                                                setComponents((current) => {
                                                    const first =
                                                        catalogProducts.find(
                                                            (item) =>
                                                                item.id !==
                                                                    product?.id &&
                                                                !current.some(
                                                                    (
                                                                        component,
                                                                    ) =>
                                                                        component.component_product_id ===
                                                                        item.id,
                                                                ),
                                                        );

                                                    if (!first) {
                                                        return current;
                                                    }

                                                    return [
                                                        ...current,
                                                        {
                                                            component_product_id:
                                                                first.id,
                                                            quantity: '1',
                                                            fulfillment_kind:
                                                                first.track_stock
                                                                    ? 'stock'
                                                                    : first.type ===
                                                                        'service'
                                                                      ? 'activity'
                                                                      : 'none',
                                                            visibility:
                                                                'detailed',
                                                            interval_months:
                                                                null,
                                                            product: first,
                                                        },
                                                    ];
                                                });
                                            }}
                                        >
                                            <Plus /> Add component
                                        </Button>
                                    </div>
                                    {components.map((component, index) => (
                                        <div
                                            key={`${component.component_product_id}-${index}`}
                                            className="grid min-w-0 gap-2 rounded-md border p-2 sm:grid-cols-2"
                                        >
                                            <input
                                                type="hidden"
                                                name={`components[${index}][component_product_id]`}
                                                value={
                                                    component.component_product_id
                                                }
                                            />
                                            <input
                                                type="hidden"
                                                name={`components[${index}][fulfillment_kind]`}
                                                value={
                                                    component.fulfillment_kind
                                                }
                                            />
                                            <input
                                                type="hidden"
                                                name={`components[${index}][visibility]`}
                                                value={component.visibility}
                                            />
                                            <select
                                                className="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
                                                value={
                                                    component.component_product_id
                                                }
                                                onChange={(event) => {
                                                    const selected =
                                                        catalogProducts.find(
                                                            (item) =>
                                                                item.id ===
                                                                Number(
                                                                    event.target
                                                                        .value,
                                                                ),
                                                        );

                                                    if (!selected) {
                                                        return;
                                                    }

                                                    updateComponent(index, {
                                                        component_product_id:
                                                            selected.id,
                                                        product: selected,
                                                    });
                                                }}
                                            >
                                                {catalogProducts
                                                    .filter(
                                                        (item) =>
                                                            item.id !==
                                                            product?.id,
                                                    )
                                                    .map((item) => (
                                                        <option
                                                            key={item.id}
                                                            value={item.id}
                                                        >
                                                            {item.sku
                                                                ? `${item.sku} · `
                                                                : ''}
                                                            {item.name}
                                                        </option>
                                                    ))}
                                            </select>
                                            <Input
                                                type="number"
                                                min="0.001"
                                                step="0.001"
                                                name={`components[${index}][quantity]`}
                                                value={component.quantity}
                                                aria-label="Cantidad"
                                                onChange={(event) =>
                                                    updateComponent(index, {
                                                        quantity:
                                                            event.target.value,
                                                    })
                                                }
                                            />
                                            <select
                                                className="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
                                                value={
                                                    component.fulfillment_kind
                                                }
                                                onChange={(event) =>
                                                    updateComponent(index, {
                                                        fulfillment_kind: event
                                                            .target
                                                            .value as ProductComponent['fulfillment_kind'],
                                                    })
                                                }
                                            >
                                                <option value="stock">
                                                    Stock control
                                                </option>
                                                <option value="activity">
                                                    Operational tracking
                                                </option>
                                                <option value="recurring">
                                                    Recurring service
                                                </option>
                                                <option value="none">
                                                    Descriptive only
                                                </option>
                                            </select>
                                            <div className="flex min-w-0 gap-2">
                                                <select
                                                    className="h-9 min-w-0 flex-1 rounded-md border bg-background px-3 text-sm"
                                                    value={component.visibility}
                                                    onChange={(event) =>
                                                        updateComponent(index, {
                                                            visibility: event
                                                                .target
                                                                .value as ProductComponent['visibility'],
                                                        })
                                                    }
                                                >
                                                    <option value="detailed">
                                                        Visible quantity
                                                    </option>
                                                    <option value="summary">
                                                        Description only
                                                    </option>
                                                    <option value="hidden">
                                                        Internal only
                                                    </option>
                                                </select>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    title="Remove component"
                                                    onClick={() =>
                                                        setComponents(
                                                            (current) =>
                                                                current.filter(
                                                                    (
                                                                        _,
                                                                        position,
                                                                    ) =>
                                                                        position !==
                                                                        index,
                                                                ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>
                                            {component.fulfillment_kind ===
                                                'recurring' && (
                                                <Field
                                                    label="Frequency (months)"
                                                    name={`components[${index}][interval_months]`}
                                                    value={String(
                                                        component.interval_months ??
                                                            12,
                                                    )}
                                                    type="number"
                                                />
                                            )}
                                        </div>
                                    ))}
                                    {errors.components && (
                                        <InputError
                                            message={errors.components}
                                        />
                                    )}
                                </div>
                            </FormSection>
                            <FormSection
                                title="Inventory and availability"
                                description="Control stock, serial traceability and catalog visibility."
                            >
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <BooleanField
                                        name="track_stock"
                                        label="Track stock"
                                        checked={product?.track_stock ?? false}
                                    />
                                    <BooleanField
                                        name="track_serials"
                                        label="Track serial numbers"
                                        checked={
                                            product?.track_serials ?? false
                                        }
                                    />
                                    <BooleanField
                                        name="is_active"
                                        label="Active"
                                        checked={product?.is_active ?? true}
                                    />
                                </div>
                            </FormSection>
                            <FormActions
                                processing={processing}
                                submitLabel={
                                    product ? 'Save changes' : 'Create item'
                                }
                                description="The item will be available to proposals, purchases and operational planning."
                            />
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export function SupplierDialog({ supplier }: { supplier?: Supplier }) {
    const [open, setOpen] = useState(false);
    const [taxId, setTaxId] = useState('');
    const nextNumber = usePage().props.nextSupplierNumber as number | undefined;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    size={supplier ? 'icon' : 'default'}
                    variant={supplier ? 'ghost' : 'default'}
                    title={supplier ? 'Edit supplier' : undefined}
                >
                    {supplier ? (
                        <Pencil />
                    ) : (
                        <>
                            <Plus /> New supplier
                        </>
                    )}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92dvh] w-[calc(100%-1rem)] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {supplier ? 'Edit supplier' : 'New supplier'}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    action={
                        supplier
                            ? `/catalog/suppliers/${supplier.id}`
                            : '/catalog/suppliers'
                    }
                    method={supplier ? 'patch' : 'post'}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <FormErrorSummary errors={errors} />
                            <FormSection
                                title="Fiscal identity"
                                description="Legal and operational data used in purchasing documents."
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Legal name"
                                        name="legal_name"
                                        value={supplier?.legal_name}
                                        error={errors.legal_name}
                                    />
                                    <Field
                                        label="Trade name"
                                        name="trade_name"
                                        value={supplier?.trade_name}
                                    />
                                    <Field
                                        label="Tax ID"
                                        name="tax_id"
                                        value={supplier?.tax_id}
                                        error={errors.tax_id}
                                        onValueChange={setTaxId}
                                    />
                                    <ThirdPartyNumberField
                                        kind="supplier"
                                        defaultValue={
                                            supplier
                                                ? supplier.account_number
                                                : nextNumber
                                        }
                                        error={errors.account_number}
                                        taxId={supplier ? undefined : taxId}
                                    />
                                    <Field
                                        label="Email"
                                        name="email"
                                        type="email"
                                        value={supplier?.email}
                                        error={errors.email}
                                    />
                                    <Field
                                        label="Phone"
                                        name="phone"
                                        value={supplier?.phone}
                                    />
                                </div>
                            </FormSection>
                            <FormSection
                                title="Postal address"
                                description="Select country, province, municipality and locality in order."
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Address"
                                        name="address_line_1"
                                        value={supplier?.address_line_1}
                                        className="sm:col-span-2"
                                    />
                                    <Field
                                        label="Address details"
                                        name="address_line_2"
                                        value={supplier?.address_line_2}
                                        className="sm:col-span-2"
                                    />
                                </div>
                                <LocationFields
                                    errors={errors}
                                    provinceField="province"
                                    countryValue="code"
                                    defaults={{
                                        country: supplier?.country,
                                        province: supplier?.province,
                                        municipality: supplier?.city,
                                        locality: supplier?.locality,
                                        postalCode: supplier?.postal_code,
                                    }}
                                />
                            </FormSection>
                            <FormSection
                                title="Payment and management"
                                description="Default payment conditions and internal notes."
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Payment terms (days)"
                                        name="payment_terms_days"
                                        type="number"
                                        min="0"
                                        max="365"
                                        value={String(
                                            supplier?.payment_terms_days ?? 30,
                                        )}
                                        error={errors.payment_terms_days}
                                    />
                                    <Field
                                        label="IBAN"
                                        name="iban"
                                        value={supplier?.iban}
                                        error={errors.iban}
                                    />
                                    <Field
                                        label="BIC"
                                        name="bic"
                                        value={supplier?.bic}
                                        error={errors.bic}
                                    />
                                    <Field
                                        label="Notes"
                                        name="notes"
                                        value={supplier?.notes}
                                        className="sm:col-span-2"
                                    />
                                </div>
                                <BooleanField
                                    name="is_active"
                                    label="Active supplier"
                                    checked={supplier?.is_active ?? true}
                                />
                            </FormSection>
                            <FormActions
                                processing={processing}
                                submitLabel={
                                    supplier
                                        ? 'Save changes'
                                        : 'Create supplier'
                                }
                                description="The saved identity will be frozen when a new purchase document is created."
                            />
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function Field({
    label,
    name,
    value,
    error,
    type = 'text',
    inputMode,
    step,
    min,
    max,
    className = '',
    onValueChange,
}: {
    label: string;
    name: string;
    value?: string | null;
    error?: string;
    type?: string;
    inputMode?: 'decimal' | 'numeric' | 'text';
    step?: string;
    min?: string;
    max?: string;
    className?: string;
    onValueChange?: (value: string) => void;
}) {
    return (
        <div className={`grid gap-1.5 ${className}`}>
            <Label htmlFor={name}>{label}</Label>
            <Input
                id={name}
                name={name}
                type={type}
                inputMode={inputMode}
                step={step}
                min={min}
                max={max}
                defaultValue={value ?? ''}
                onChange={(event) => onValueChange?.(event.target.value)}
            />
            <InputError message={error} />
        </div>
    );
}
function SelectField({
    label,
    name,
    value,
    options,
}: {
    label: string;
    name: string;
    value?: string;
    options: [string, string][];
}) {
    return (
        <div className="grid gap-1.5">
            <Label>{label}</Label>
            <Select name={name} defaultValue={value}>
                <SelectTrigger>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {options.map(([id, text]) => (
                        <SelectItem key={id} value={id}>
                            {text}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
function BooleanField({
    name,
    label,
    checked,
}: {
    name: string;
    label: string;
    checked: boolean;
}) {
    return (
        <label className="flex items-center gap-2 text-sm">
            <input type="hidden" name={name} value="0" />
            <Checkbox name={name} value="1" defaultChecked={checked} />
            {label}
        </label>
    );
}
function DeleteButton({ action, label }: { action: string; label: string }) {
    return (
        <Form
            action={action}
            method="delete"
            onBefore={() => confirm(`Delete ${label}?`)}
        >
            <Button type="submit" size="icon" variant="ghost" title="Delete">
                <Trash2 />
            </Button>
        </Form>
    );
}
function Empty({ text }: { text: string }) {
    return (
        <div className="py-10 text-center text-sm text-muted-foreground">
            {text}
        </div>
    );
}
function ConfigList({
    title,
    rows,
}: {
    title: string;
    rows: [string, string][];
}) {
    return (
        <div>
            <h2 className="mb-2 font-semibold">{title}</h2>
            <div className="border-y">
                {rows.map(([name, value]) => (
                    <div
                        key={`${name}-${value}`}
                        className="flex items-center justify-between gap-4 border-b py-3 text-sm last:border-0"
                    >
                        <span className="capitalize">{name}</span>
                        <span className="text-right text-muted-foreground">
                            {value}
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}
function money(value: string) {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: 'EUR',
    }).format(Number(value));
}

CatalogIndex.layout = (props: { initialTab: Tab }) => {
    const section = {
        items: { title: 'Products & services', href: '/catalog' },
        suppliers: { title: 'Suppliers', href: '/suppliers' },
        settings: { title: 'Configuration', href: '/catalog/settings' },
    }[props.initialTab];

    return { breadcrumbs: [section] };
};
