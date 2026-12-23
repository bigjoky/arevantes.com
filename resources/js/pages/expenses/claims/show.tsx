import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { concepts, money, paidWith, shortDate, statuses } from './labels';

type Claim = {
    id: number;
    expense_date: string;
    amount: string;
    concept: string;
    merchant_name: string | null;
    merchant_tax_id: string | null;
    paid_with: string;
    notes: string | null;
    status: string;
    receipt_name: string;
    receipt_mime_type: string;
    decision_notes: string | null;
    reimbursed_at: string | null;
    user: { name: string } | null;
    reviewer: { name: string } | null;
    work_order: { number: string; title: string } | null;
    installation: {
        project_reference: string | null;
        site_name: string | null;
    } | null;
    expense: { id: number; number: string } | null;
};
type TaxLine = {
    taxable_base: string;
    tax_rate: string;
    tax_amount: string;
    deductible_percent: string;
};
type Props = {
    claim: Claim;
    categories: { id: number; name: string }[];
    today: string;
};

const selectClass =
    'h-9 w-full rounded-md border bg-background px-3 text-sm shadow-xs';
const cents = (value: number) => (Math.round(value * 100) / 100).toFixed(2);

/** Reparte un total con IVA incluido entre base y cuota. */
const split = (total: number, rate: number) => {
    const base = Math.round((total / (1 + rate / 100)) * 100) / 100;

    return { taxable_base: cents(base), tax_amount: cents(total - base) };
};

export default function ExpenseClaimShow({ claim, categories, today }: Props) {
    const receiptUrl = `/expense-claims/${claim.id}/receipt`;

    return (
        <>
            <Head title="Gasto comunicado" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <Link
                        href="/expense-claims"
                        className="text-sm underline underline-offset-2"
                    >
                        Gastos comunicados
                    </Link>
                    <h1 className="mt-2 text-xl font-semibold">
                        {money(claim.amount)} · {claim.user?.name ?? '—'}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {statuses[claim.status] ?? claim.status}
                        {claim.reviewer && ` por ${claim.reviewer.name}`}
                    </p>
                </header>
                <div className="grid gap-8 lg:grid-cols-2">
                    <section className="flex flex-col gap-4">
                        <dl className="grid gap-3 text-sm sm:grid-cols-2">
                            <Info label="Fecha del ticket">
                                {shortDate(claim.expense_date)}
                            </Info>
                            <Info label="Concepto">
                                {concepts[claim.concept] ?? claim.concept}
                            </Info>
                            <Info label="Establecimiento">
                                {claim.merchant_name ?? '—'}
                            </Info>
                            <Info label="NIF">
                                {claim.merchant_tax_id ?? '—'}
                            </Info>
                            <Info label="Pagado con">
                                {paidWith[claim.paid_with] ?? claim.paid_with}
                            </Info>
                            <Info label="Trabajo">
                                {claim.work_order
                                    ? `${claim.work_order.number} · ${claim.work_order.title}`
                                    : (claim.installation?.project_reference ??
                                      claim.installation?.site_name ??
                                      '—')}
                            </Info>
                            {claim.notes && (
                                <Info label="Notas">{claim.notes}</Info>
                            )}
                            {claim.decision_notes && (
                                <Info label="Motivo del rechazo">
                                    {claim.decision_notes}
                                </Info>
                            )}
                        </dl>
                        {claim.receipt_mime_type.startsWith('image/') && (
                            <img
                                src={receiptUrl}
                                alt="Ticket del gasto"
                                className="max-h-[40rem] w-full rounded-md border object-contain"
                            />
                        )}
                        <Button variant="outline" className="w-fit" asChild>
                            <a
                                href={receiptUrl}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Abrir ticket
                            </a>
                        </Button>
                    </section>
                    <section className="flex flex-col gap-8">
                        {claim.status === 'pending' && (
                            <>
                                <ApproveForm
                                    claim={claim}
                                    categories={categories}
                                    today={today}
                                />
                                <RejectForm claim={claim} />
                            </>
                        )}
                        {claim.expense && (
                            <p className="text-sm">
                                Registrado como{' '}
                                <Link
                                    href={`/expenses/${claim.expense.id}`}
                                    className="font-medium underline underline-offset-2"
                                >
                                    {claim.expense.number}
                                </Link>
                            </p>
                        )}
                        {claim.status === 'approved' &&
                            claim.paid_with === 'own_money' && (
                                <Reimbursement claim={claim} />
                            )}
                    </section>
                </div>
            </div>
        </>
    );
}

function ApproveForm({ claim, categories, today }: Props) {
    const form = useForm({
        expense_category_id: '',
        type: 'receipt',
        document_number: '',
        merchant_name: claim.merchant_name ?? '',
        issuer_legal_name: claim.merchant_name ?? '',
        issuer_tax_id: claim.merchant_tax_id ?? '',
        expense_date: claim.expense_date.slice(0, 10),
        accounting_date: claim.expense_date.slice(0, 10),
        confirm_other_year: false,
        tax_lines: [
            {
                ...split(Number(claim.amount), 21),
                tax_rate: '21',
                deductible_percent: '0',
            },
        ] as TaxLine[],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const total = form.data.tax_lines.reduce(
        (sum, line) =>
            sum + Number(line.taxable_base || 0) + Number(line.tax_amount || 0),
        0,
    );
    const differs = Math.abs(total - Number(claim.amount)) > 0.005;
    const setLine = (index: number, change: Partial<TaxLine>) =>
        form.setData(
            'tax_lines',
            form.data.tax_lines.map((line, position) =>
                position === index ? { ...line, ...change } : line,
            ),
        );
    const changeRate = (index: number, rate: string) => {
        const line = form.data.tax_lines[index];
        const lineTotal =
            Number(line.taxable_base || 0) + Number(line.tax_amount || 0);
        setLine(index, {
            tax_rate: rate,
            ...split(lineTotal, Number(rate || 0)),
        });
    };

    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/expense-claims/${claim.id}/approve`, {
                    preserveScroll: true,
                });
            }}
        >
            <div>
                <h2 className="font-semibold">Aprobar y contabilizar</h2>
                <p className="text-sm text-muted-foreground">
                    Comprueba los datos con el ticket: los del empleado son
                    orientativos.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Categoría" error={errors.expense_category_id}>
                    <select
                        required
                        className={selectClass}
                        value={form.data.expense_category_id}
                        onChange={(event) =>
                            form.setData(
                                'expense_category_id',
                                event.target.value,
                            )
                        }
                    >
                        <option value="">Selecciona una categoría</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Documento" error={errors.type}>
                    <select
                        className={selectClass}
                        value={form.data.type}
                        onChange={(event) =>
                            form.setData('type', event.target.value)
                        }
                    >
                        <option value="receipt">Ticket</option>
                        <option value="simplified_invoice">
                            Factura simplificada
                        </option>
                        <option value="invoice">Factura</option>
                        <option value="other">Otro</option>
                    </select>
                </Field>
                <TextField
                    label="Número de documento"
                    value={form.data.document_number}
                    required={form.data.type === 'invoice'}
                    error={errors.document_number}
                    onChange={(value) => form.setData('document_number', value)}
                />
                <TextField
                    label="Establecimiento"
                    value={form.data.merchant_name}
                    error={errors.merchant_name}
                    onChange={(value) => form.setData('merchant_name', value)}
                />
                <TextField
                    label="Razón social del emisor"
                    value={form.data.issuer_legal_name}
                    required={form.data.type === 'invoice'}
                    error={errors.issuer_legal_name}
                    onChange={(value) =>
                        form.setData('issuer_legal_name', value)
                    }
                />
                <TextField
                    label="NIF del emisor"
                    value={form.data.issuer_tax_id}
                    required={form.data.type === 'invoice'}
                    error={errors.issuer_tax_id}
                    onChange={(value) => form.setData('issuer_tax_id', value)}
                />
                <TextField
                    label="Fecha del documento"
                    type="date"
                    max={today}
                    required
                    value={form.data.expense_date}
                    error={errors.expense_date ?? errors.issue_date}
                    onChange={(value) => form.setData('expense_date', value)}
                />
                <TextField
                    label="Fecha contable"
                    type="date"
                    required
                    value={form.data.accounting_date}
                    error={errors.accounting_date ?? errors.registered_on}
                    onChange={(value) => form.setData('accounting_date', value)}
                />
            </div>
            {form.data.tax_lines.map((line, index) => (
                <fieldset
                    key={index}
                    className="grid grid-cols-2 gap-3 border-t pt-4 sm:grid-cols-4"
                >
                    <legend className="sr-only">
                        Línea de IVA {index + 1}
                    </legend>
                    <TextField
                        label="Base"
                        type="number"
                        required
                        value={line.taxable_base}
                        error={errors[`tax_lines.${index}.taxable_base`]}
                        onChange={(value) =>
                            setLine(index, { taxable_base: value })
                        }
                    />
                    <TextField
                        label="IVA (%)"
                        type="number"
                        required
                        value={line.tax_rate}
                        error={errors[`tax_lines.${index}.tax_rate`]}
                        onChange={(value) => changeRate(index, value)}
                    />
                    <TextField
                        label="Cuota de IVA"
                        type="number"
                        required
                        value={line.tax_amount}
                        error={errors[`tax_lines.${index}.tax_amount`]}
                        onChange={(value) =>
                            setLine(index, { tax_amount: value })
                        }
                    />
                    <TextField
                        label="IVA deducible (%)"
                        type="number"
                        required
                        value={line.deductible_percent}
                        error={errors[`tax_lines.${index}.deductible_percent`]}
                        onChange={(value) =>
                            setLine(index, { deductible_percent: value })
                        }
                    />
                    {form.data.tax_lines.length > 1 && (
                        <Button
                            type="button"
                            variant="ghost"
                            className="col-span-full w-fit"
                            onClick={() =>
                                form.setData(
                                    'tax_lines',
                                    form.data.tax_lines.filter(
                                        (_, position) => position !== index,
                                    ),
                                )
                            }
                        >
                            Quitar línea
                        </Button>
                    )}
                </fieldset>
            ))}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Button
                    type="button"
                    variant="outline"
                    disabled={form.data.tax_lines.length >= 5}
                    onClick={() =>
                        form.setData('tax_lines', [
                            ...form.data.tax_lines,
                            {
                                taxable_base: '0.00',
                                tax_rate: '10',
                                tax_amount: '0.00',
                                deductible_percent: '0',
                            },
                        ])
                    }
                >
                    Añadir otro tipo de IVA
                </Button>
                <strong>Total: {money(total)}</strong>
            </div>
            {differs && (
                <p role="status" className="text-sm text-amber-700">
                    No coincide con los {money(claim.amount)} comunicados.
                </p>
            )}
            {(errors.confirm_other_year || form.data.confirm_other_year) && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={form.data.confirm_other_year}
                        onChange={(event) =>
                            form.setData(
                                'confirm_other_year',
                                event.target.checked,
                            )
                        }
                    />
                    Confirmo que se contabiliza en otro ejercicio
                </label>
            )}
            <InputError
                message={
                    errors.confirm_other_year ??
                    errors.tax_lines ??
                    errors.receipt ??
                    errors.accounting
                }
            />
            <Button className="w-fit" disabled={form.processing}>
                Aprobar y contabilizar
            </Button>
        </form>
    );
}

function RejectForm({ claim }: { claim: Claim }) {
    const form = useForm({ decision_notes: '' });

    return (
        <form
            className="grid gap-3 border-t pt-6"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/expense-claims/${claim.id}/reject`);
            }}
        >
            <h2 className="font-semibold">Rechazar</h2>
            <Field
                label="Motivo (lo verá el empleado)"
                error={form.errors.decision_notes}
            >
                <textarea
                    required
                    minLength={3}
                    maxLength={2000}
                    className="min-h-20 w-full rounded-md border bg-transparent p-3 text-sm"
                    value={form.data.decision_notes}
                    onChange={(event) =>
                        form.setData('decision_notes', event.target.value)
                    }
                />
            </Field>
            <Button
                variant="destructive"
                className="w-fit"
                disabled={form.processing}
            >
                Rechazar gasto
            </Button>
        </form>
    );
}

function Reimbursement({ claim }: { claim: Claim }) {
    const form = useForm({});

    if (claim.reimbursed_at) {
        return (
            <p className="text-sm">
                Reembolsado al empleado el {shortDate(claim.reimbursed_at)}.
            </p>
        );
    }

    return (
        <form
            className="grid gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/expense-claims/${claim.id}/reimburse`);
            }}
        >
            <p className="text-sm text-muted-foreground">
                El empleado lo pagó con su dinero. Marcarlo como reembolsado le
                avisa, pero no registra el pago: hazlo en la ficha del gasto.
            </p>
            <Button className="w-fit" disabled={form.processing}>
                Marcar como reembolsado
            </Button>
        </form>
    );
}

function Info({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium whitespace-pre-line">{children}</dd>
        </div>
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
        <div className="grid content-start gap-2">
            <Label className="grid gap-2">
                {label}
                {children}
            </Label>
            <InputError message={error} />
        </div>
    );
}

function TextField({
    label,
    value,
    onChange,
    error,
    type = 'text',
    required = false,
    max,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    type?: string;
    required?: boolean;
    max?: string;
}) {
    return (
        <Field label={label} error={error}>
            <Input
                type={type}
                step={type === 'number' ? '0.01' : undefined}
                min={type === 'number' ? '0' : undefined}
                max={max}
                required={required}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </Field>
    );
}
