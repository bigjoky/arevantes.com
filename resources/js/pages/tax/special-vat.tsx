import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Panel, date, money } from '@/components/billing/workspace';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import '@/../css/fiscal.css';

type Current = {
    operation_kind?: string;
    legal_basis?: string | null;
    supplier_vat_number?: string | null;
    investment: boolean;
    tax_rate?: string;
    output_vat?: string;
    import_vat?: string;
    deductible_vat: string;
    taxable_base: string;
    customs_reference?: string;
    customs_date?: string;
    accrual_year?: number;
    accrual_quarter?: number;
    deduction_year: number;
    deduction_quarter: number;
    author_name: string;
    entry: string | null;
};
type Props = {
    expense: {
        id: number;
        number: string;
        document_number: string | null;
        issuer_legal_name: string | null;
        issuer_country: string | null;
        issuer_tax_id: string | null;
        expense_date: string;
        subtotal: string;
        currency_code: string;
        tax_regime: string;
    };
    kind: 'import' | 'self_assessed';
    issues: string[];
    revision: string;
    current: Current | null;
    defaults: { year: number; quarter: number };
    rates: number[];
    accounts: { id: number; code: string; name: string }[];
    history: {
        id: number;
        author: string;
        date: string | null;
        vat: string;
        deductible: string;
        period: string;
        reason: string;
    }[];
};

const kinds: Record<string, [string, string][]> = {
    intra_community: [
        ['intra_eu_goods', 'Compra de bienes en la UE'],
        ['intra_eu_services', 'Servicios de un proveedor de la UE'],
    ],
    reverse_charge: [
        ['reverse_charge_domestic', 'Inversión del sujeto pasivo en España'],
        [
            'reverse_charge_foreign_services',
            'Servicios de un proveedor de fuera de la UE',
        ],
    ],
};

export default function SpecialVat(p: Props) {
    const { locale } = useLocale();
    const isImport = p.kind === 'import';
    const { year, quarter } = p.defaults;
    const title = isImport ? 'IVA de importación' : 'IVA autorrepercutido';

    return (
        <PageShell className="fiscal-workspace">
            <Head title={title} />
            <PageHeader
                secondaryNavigation={null}
                breadcrumbs={[
                    { title: 'Fiscal', href: '/fiscal' },
                    {
                        title: 'IVA',
                        href: `/tax/models/303?year=${year}&quarter=${quarter}`,
                    },
                    { title, href: '#' },
                ]}
                title={title}
                description={
                    isImport
                        ? 'El IVA que se pagó en la aduana, según el DUA.'
                        : 'El proveedor no cobra IVA: la empresa lo declara y, si procede, lo deduce.'
                }
            />
            <div className="fiscal-two">
                <Panel title="Factura">
                    <dl className="fiscal-dl">
                        <div>
                            <dt>Gasto</dt>
                            <dd>
                                <Link href={`/expenses/${p.expense.id}`}>
                                    {p.expense.number}
                                </Link>
                            </dd>
                        </div>
                        <div>
                            <dt>Proveedor</dt>
                            <dd>
                                {p.expense.issuer_legal_name ?? '—'} (
                                {p.expense.issuer_country ?? 'sin país'})
                            </dd>
                        </div>
                        <div>
                            <dt>Factura y fecha</dt>
                            <dd>
                                {p.expense.document_number ?? '—'} ·{' '}
                                {date(p.expense.expense_date)}
                            </dd>
                        </div>
                        <div>
                            <dt>Base</dt>
                            <dd>
                                {p.expense.currency_code === 'EUR'
                                    ? money(p.expense.subtotal)
                                    : `${p.expense.subtotal} ${p.expense.currency_code}`}
                            </dd>
                        </div>
                    </dl>
                </Panel>
                <Panel title="Revisión vigente">
                    {p.current ? (
                        <dl className="fiscal-dl">
                            <div>
                                <dt>IVA</dt>
                                <dd>
                                    {money(
                                        p.current.output_vat ??
                                            p.current.import_vat ??
                                            '0',
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>Deducible</dt>
                                <dd>
                                    {money(p.current.deductible_vat)} en el{' '}
                                    {p.current.deduction_quarter}T{' '}
                                    {p.current.deduction_year}
                                </dd>
                            </div>
                            <div>
                                <dt>Asiento</dt>
                                <dd>
                                    {p.current.entry ??
                                        'Pendiente de hacer a mano'}
                                </dd>
                            </div>
                            <div>
                                <dt>Revisado por</dt>
                                <dd>{p.current.author_name}</dd>
                            </div>
                        </dl>
                    ) : (
                        <p className="fiscal-note">
                            Sin revisar, o la factura ha cambiado desde la
                            última revisión.
                        </p>
                    )}
                </Panel>
            </div>
            <Panel title={p.current ? 'Corregir la revisión' : 'Revisar'}>
                {p.issues.length > 0 ? (
                    <div className="fiscal-alert">
                        {p.issues.map((issue) => (
                            <p key={issue}>{translate(issue, locale)}</p>
                        ))}
                        <Link href={`/expenses/${p.expense.id}/edit`}>
                            Corregir el gasto
                        </Link>
                    </div>
                ) : isImport ? (
                    <ImportForm key={p.revision} {...p} />
                ) : (
                    <SelfForm key={p.revision} {...p} />
                )}
            </Panel>
            {p.history.length > 0 && (
                <Panel title="Historial">
                    <ul className="fiscal-list">
                        {p.history.map((item) => (
                            <li key={item.id}>
                                {date(item.date)} · {item.author} · IVA{' '}
                                {money(item.vat)}, deducible{' '}
                                {money(item.deductible)} en el {item.period} ·{' '}
                                {item.reason}
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
        </PageShell>
    );
}

function SelfForm(p: Props) {
    const c = p.current;
    const options = kinds[p.expense.tax_regime] ?? [];
    const form = useForm({
        revision: p.revision,
        operation_kind:
            c?.operation_kind ??
            (p.expense.tax_regime === 'reverse_charge' &&
            p.expense.issuer_country !== 'ES'
                ? 'reverse_charge_foreign_services'
                : options[0]?.[0]),
        investment: c?.investment ?? false,
        legal_basis: c?.legal_basis ?? '',
        supplier_vat_number:
            c?.supplier_vat_number ?? p.expense.issuer_tax_id ?? '',
        tax_rate: String(Number(c?.tax_rate ?? 21)),
        deductible_vat:
            c?.deductible_vat ?? (Number(p.expense.subtotal) * 0.21).toFixed(2),
        accrual_year: c?.accrual_year ?? p.defaults.year,
        accrual_quarter: c?.accrual_quarter ?? p.defaults.quarter,
        deduction_year: c?.deduction_year ?? p.defaults.year,
        deduction_quarter: c?.deduction_quarter ?? p.defaults.quarter,
        invoice_mention_confirmed: false,
        source_reference: p.expense.document_number ?? '',
        reason: c ? '' : 'Factura revisada',
    });
    const vat = (Number(p.expense.subtotal) * Number(form.data.tax_rate)) / 100;

    return (
        <form
            className="fiscal-form"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/tax/expenses/${p.expense.id}/special-vat`);
            }}
        >
            <div className="fiscal-inline">
                <Field label="Operación" error={form.errors.operation_kind}>
                    <select
                        value={form.data.operation_kind}
                        onChange={(e) =>
                            form.setData('operation_kind', e.target.value)
                        }
                    >
                        {options.map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </Field>
                {form.data.operation_kind?.startsWith('intra_eu') && (
                    <Field
                        label="NIF-IVA del proveedor, con el prefijo de su país"
                        error={form.errors.supplier_vat_number}
                    >
                        <input
                            required
                            value={form.data.supplier_vat_number}
                            onChange={(e) =>
                                form.setData(
                                    'supplier_vat_number',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                )}
                {form.data.operation_kind === 'reverse_charge_domestic' && (
                    <Field
                        label="Artículo que lo justifica"
                        error={form.errors.legal_basis}
                    >
                        <input
                            required
                            value={form.data.legal_basis}
                            onChange={(e) =>
                                form.setData('legal_basis', e.target.value)
                            }
                        />
                    </Field>
                )}
                <Field label="Tipo de IVA" error={form.errors.tax_rate}>
                    <select
                        value={form.data.tax_rate}
                        onChange={(e) =>
                            form.setData((data) => ({
                                ...data,
                                tax_rate: e.target.value,
                                deductible_vat: (
                                    (Number(p.expense.subtotal) *
                                        Number(e.target.value)) /
                                    100
                                ).toFixed(2),
                            }))
                        }
                    >
                        {p.rates.map((rate) => (
                            <option key={rate} value={String(Number(rate))}>
                                {Number(rate)} %
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label={`Deducible, de ${money(vat)}`}
                    error={form.errors.deductible_vat}
                >
                    <input
                        inputMode="decimal"
                        required
                        value={form.data.deductible_vat}
                        onChange={(e) =>
                            form.setData('deductible_vat', e.target.value)
                        }
                    />
                </Field>
                <Period
                    label="Se declara en"
                    year={form.data.accrual_year}
                    quarter={form.data.accrual_quarter}
                    error={form.errors.accrual_quarter}
                    onChange={(accrual_year, accrual_quarter) =>
                        form.setData((data) => ({
                            ...data,
                            accrual_year,
                            accrual_quarter,
                        }))
                    }
                />
                <Period
                    label="Se deduce en"
                    year={form.data.deduction_year}
                    quarter={form.data.deduction_quarter}
                    error={form.errors.deduction_quarter}
                    onChange={(deduction_year, deduction_quarter) =>
                        form.setData((data) => ({
                            ...data,
                            deduction_year,
                            deduction_quarter,
                        }))
                    }
                />
            </div>
            <Common form={form} />
            <label className="fiscal-check">
                <input
                    type="checkbox"
                    required
                    checked={form.data.invoice_mention_confirmed}
                    onChange={(e) =>
                        form.setData(
                            'invoice_mention_confirmed',
                            e.target.checked,
                        )
                    }
                />
                <span>
                    La factura indica que está exenta o que hay inversión del
                    sujeto pasivo.
                </span>
            </label>
            <p className="fiscal-note">
                Al guardar se genera el asiento del IVA (472 y 477). No cambia
                la factura ni lo que se debe al proveedor.
            </p>
            <div>
                <Button disabled={form.processing}>Guardar revisión</Button>
            </div>
        </form>
    );
}

function ImportForm(p: Props) {
    const c = p.current;
    const form = useForm({
        revision: p.revision,
        customs_reference: c?.customs_reference ?? '',
        customs_date: c?.customs_date?.slice(0, 10) ?? '',
        taxable_base: c?.taxable_base ?? '',
        import_vat: c?.import_vat ?? '',
        deductible_vat: c?.deductible_vat ?? '',
        investment: c?.investment ?? false,
        deduction_year: c?.deduction_year ?? p.defaults.year,
        deduction_quarter: c?.deduction_quarter ?? p.defaults.quarter,
        customs_document_confirmed: false,
        counterpart_id: '',
        entry_date: '',
        source_reference: '',
        reason: c ? '' : 'DUA revisado',
    });

    return (
        <form
            className="fiscal-form"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    source_reference: `DUA ${data.customs_reference}`,
                }));
                form.post(`/tax/expenses/${p.expense.id}/special-vat`);
            }}
        >
            <div className="fiscal-inline">
                <Field
                    label="MRN del DUA (18 caracteres)"
                    error={form.errors.customs_reference}
                >
                    <input
                        required
                        value={form.data.customs_reference}
                        onChange={(e) =>
                            form.setData('customs_reference', e.target.value)
                        }
                    />
                </Field>
                <Field label="Fecha del DUA" error={form.errors.customs_date}>
                    <input
                        type="date"
                        required
                        value={form.data.customs_date}
                        onChange={(e) =>
                            form.setData('customs_date', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Base del IVA en euros"
                    error={form.errors.taxable_base}
                >
                    <input
                        inputMode="decimal"
                        required
                        value={form.data.taxable_base}
                        onChange={(e) =>
                            form.setData('taxable_base', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="IVA de importación"
                    error={form.errors.import_vat}
                >
                    <input
                        inputMode="decimal"
                        required
                        value={form.data.import_vat}
                        onChange={(e) =>
                            form.setData((data) => ({
                                ...data,
                                import_vat: e.target.value,
                                deductible_vat:
                                    data.deductible_vat === data.import_vat
                                        ? e.target.value
                                        : data.deductible_vat,
                            }))
                        }
                    />
                </Field>
                <Field label="Deducible" error={form.errors.deductible_vat}>
                    <input
                        inputMode="decimal"
                        required
                        value={form.data.deductible_vat}
                        onChange={(e) =>
                            form.setData('deductible_vat', e.target.value)
                        }
                    />
                </Field>
                <Period
                    label="Se deduce en"
                    year={form.data.deduction_year}
                    quarter={form.data.deduction_quarter}
                    error={form.errors.deduction_quarter}
                    onChange={(deduction_year, deduction_quarter) =>
                        form.setData((data) => ({
                            ...data,
                            deduction_year,
                            deduction_quarter,
                        }))
                    }
                />
                <Field
                    label="Quién pagó ese IVA"
                    error={form.errors.counterpart_id}
                >
                    <select
                        value={form.data.counterpart_id}
                        onChange={(e) =>
                            form.setData((data) => ({
                                ...data,
                                counterpart_id: e.target.value,
                                entry_date:
                                    data.entry_date || data.customs_date,
                            }))
                        }
                    >
                        <option value="">Ya está contabilizado</option>
                        {p.accounts.map((account) => (
                            <option key={account.id} value={account.id}>
                                {account.code} · {account.name}
                            </option>
                        ))}
                    </select>
                </Field>
                {form.data.counterpart_id && (
                    <Field
                        label="Fecha del asiento"
                        error={form.errors.entry_date}
                    >
                        <input
                            type="date"
                            required
                            value={form.data.entry_date}
                            onChange={(e) =>
                                form.setData('entry_date', e.target.value)
                            }
                        />
                    </Field>
                )}
            </div>
            <Common form={form} hideReference />
            <label className="fiscal-check">
                <input
                    type="checkbox"
                    required
                    checked={form.data.customs_document_confirmed}
                    onChange={(e) =>
                        form.setData(
                            'customs_document_confirmed',
                            e.target.checked,
                        )
                    }
                />
                <span>He comprobado los importes con el DUA.</span>
            </label>
            <p className="fiscal-note">
                Elige la cuenta del banco o del transitario que pagó el IVA y se
                genera el asiento (472). Si ya lo contabilizaste, déjalo como
                está.
            </p>
            <div>
                <Button disabled={form.processing}>Guardar revisión</Button>
            </div>
        </form>
    );
}

type CommonData = {
    investment: boolean;
    source_reference: string;
    reason: string;
};

function Common({
    form,
    hideReference = false,
}: {
    form: {
        data: CommonData;
        errors: Partial<Record<string, string>>;
        setData: (key: keyof CommonData, value: never) => void;
    };
    hideReference?: boolean;
}) {
    const set = (key: keyof CommonData, value: string | boolean) =>
        form.setData(key, value as never);

    return (
        <>
            <div className="fiscal-inline">
                {!hideReference && (
                    <Field
                        label="Documento comprobado"
                        error={form.errors.source_reference}
                    >
                        <input
                            required
                            maxLength={255}
                            value={form.data.source_reference}
                            onChange={(e) =>
                                set('source_reference', e.target.value)
                            }
                        />
                    </Field>
                )}
                <Field label="Motivo" error={form.errors.reason}>
                    <input
                        required
                        maxLength={1000}
                        value={form.data.reason}
                        onChange={(e) => set('reason', e.target.value)}
                    />
                </Field>
            </div>
            <label className="fiscal-check">
                <input
                    type="checkbox"
                    checked={form.data.investment}
                    onChange={(e) => set('investment', e.target.checked)}
                />
                <span>Es un bien de inversión.</span>
            </label>
            {(['investment', 'revision', 'entry', 'lines'] as const).map(
                (key) =>
                    form.errors[key] && (
                        <p key={key} role="alert" className="text-destructive">
                            {form.errors[key]}
                        </p>
                    ),
            )}
        </>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <label>
            {label}
            {children}
            {error && (
                <span role="alert" className="text-destructive">
                    {error}
                </span>
            )}
        </label>
    );
}

function Period({
    label,
    year,
    quarter,
    error,
    onChange,
}: {
    label: string;
    year: number;
    quarter: number;
    error?: string;
    onChange: (year: number, quarter: number) => void;
}) {
    const options = [year - 1, year, year + 1].flatMap((y) =>
        [1, 2, 3, 4].map((q) => [y, q] as const),
    );

    return (
        <Field label={label} error={error}>
            <select
                value={`${year}-${quarter}`}
                onChange={(e) => {
                    const [y, q] = e.target.value.split('-').map(Number);
                    onChange(y, q);
                }}
            >
                {options.map(([y, q]) => (
                    <option key={`${y}-${q}`} value={`${y}-${q}`}>
                        {q}T {y}
                    </option>
                ))}
            </select>
        </Field>
    );
}
