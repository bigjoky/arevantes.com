import { useForm } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { Empty, money } from '@/components/billing/workspace';
import { financeLabel } from '@/components/finance/labels';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    basesByRate,
    newExpenseLine,
    pricesIncludeVat,
} from '@/lib/expense-lines';
import type { ExpenseLineInput } from '@/lib/expense-lines';
import { ExpenseLinesEditor } from './expense-lines-editor';

export type ExpenseLine = {
    id: number;
    reference: string | null;
    description: string;
    quantity: string;
    unit_price: string;
    discount_percent: string;
    tax_rate: string;
    subtotal: string;
};
type TaxLine = { kind: string; tax_rate: string; taxable_base: string };

const number = (value: string, digits = 3) =>
    new Intl.NumberFormat('es-ES', { maximumFractionDigits: digits }).format(
        Number(value),
    );
const unitPrice = (value: string) =>
    new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR',
        maximumFractionDigits: 4,
    }).format(Number(value));

/** Items of an invoice without a purchase order. Its amounts are those of the tax breakdown. */
export function ExpenseLines({
    expenseId,
    lines,
    taxLines,
    canEdit,
}: {
    expenseId: number;
    lines: ExpenseLine[];
    taxLines: TaxLine[];
    canEdit: boolean;
}) {
    const [open, setOpen] = useState(false);
    const base = taxLines
        .filter(({ kind }) => kind === 'vat')
        .reduce((sum, line) => sum + Number(line.taxable_base), 0);
    const sum = lines.reduce((total, line) => total + Number(line.subtotal), 0);
    // A later correction of the invoice may leave them behind.
    const apart =
        lines.length > 0 &&
        Math.round(Math.abs(sum - base) * 100) > Math.max(2, lines.length);

    return (
        <div className="grid gap-3">
            {lines.length > 0 ? (
                <div className="billing-table-wrap always-scroll">
                    <table className="billing-table">
                        <thead>
                            <tr>
                                <th>Descripción</th>
                                <th className="amount">Cantidad</th>
                                <th className="amount">Precio</th>
                                <th className="amount">Dto.</th>
                                <th className="amount">IVA</th>
                                <th className="amount">Importe</th>
                            </tr>
                        </thead>
                        <tbody>
                            {lines.map((line) => (
                                <tr key={line.id}>
                                    <td
                                        data-label={financeLabel('Descripción')}
                                        className="whitespace-pre-wrap"
                                    >
                                        {line.reference && (
                                            <small className="block text-muted-foreground">
                                                {line.reference}
                                            </small>
                                        )}
                                        {line.description}
                                    </td>
                                    <td
                                        data-label={financeLabel('Cantidad')}
                                        className="amount"
                                    >
                                        {number(line.quantity)}
                                    </td>
                                    <td
                                        data-label={financeLabel('Precio')}
                                        className="amount"
                                    >
                                        {unitPrice(line.unit_price)}
                                    </td>
                                    <td data-label="Dto." className="amount">
                                        {Number(line.discount_percent) > 0
                                            ? `${number(line.discount_percent)} %`
                                            : '—'}
                                    </td>
                                    <td data-label="IVA" className="amount">
                                        {number(line.tax_rate)} %
                                    </td>
                                    <td
                                        data-label={financeLabel('Importe')}
                                        className="amount"
                                    >
                                        {money(line.subtotal)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <Empty>Esta factura no tiene conceptos detallados.</Empty>
            )}
            {apart && (
                <p
                    role="status"
                    className="text-sm text-destructive [.billing-panel_&]:mx-4"
                >
                    Los conceptos suman {money(sum)} y la base de la factura es{' '}
                    {money(base)}. Revísalos.
                </p>
            )}
            {canEdit && (
                <Button
                    type="button"
                    variant="outline"
                    className="w-fit [.billing-panel_&]:mx-4"
                    onClick={() => setOpen(true)}
                >
                    {lines.length > 0 ? <Pencil /> : <Plus />}
                    {lines.length > 0 ? 'Editar conceptos' : 'Añadir conceptos'}
                </Button>
            )}
            {open && (
                <LinesDialog
                    expenseId={expenseId}
                    lines={lines}
                    taxLines={taxLines}
                    onClose={() => setOpen(false)}
                />
            )}
        </div>
    );
}

function LinesDialog({
    expenseId,
    lines,
    taxLines,
    onClose,
}: {
    expenseId: number;
    lines: ExpenseLine[];
    taxLines: TaxLine[];
    onClose: () => void;
}) {
    const vat = taxLines.filter(({ kind }) => kind === 'vat');
    const form = useForm<{ lines: ExpenseLineInput[] }>({
        lines: lines.length
            ? lines.map((line) => ({
                  key: String(line.id),
                  reference: line.reference ?? '',
                  description: line.description,
                  quantity: String(Number(line.quantity)),
                  unit_price: String(Number(line.unit_price)),
                  discount_percent: String(Number(line.discount_percent)),
                  tax_rate: String(Number(line.tax_rate)),
              }))
            : [newExpenseLine('new', String(Number(vat[0]?.tax_rate ?? 21)))],
    });
    const typed = new Map(
        basesByRate(form.data.lines).map(({ rate, base }) => [rate, base]),
    );
    const expected = new Map<number, number>();
    vat.forEach((line) =>
        expected.set(
            Number(line.tax_rate),
            (expected.get(Number(line.tax_rate)) ?? 0) +
                Number(line.taxable_base),
        ),
    );

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (
                    !open &&
                    (!form.isDirty ||
                        window.confirm('¿Descartar los cambios sin guardar?'))
                ) {
                    onClose();
                }
            }}
        >
            <DialogContent className="finance-mobile-dialog max-h-[90vh] overflow-y-auto sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>Conceptos de la factura</DialogTitle>
                    <DialogDescription>
                        Deben sumar la base de cada tipo de IVA. No cambian los
                        importes, la contabilidad ni las existencias.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put(`/expenses/${expenseId}/lines`, {
                            preserveScroll: true,
                            onSuccess: onClose,
                        });
                    }}
                >
                    <ExpenseLinesEditor
                        lines={form.data.lines}
                        onChange={(value) => form.setData('lines', value)}
                        errors={form.errors}
                    />
                    <ul className="grid gap-1 border-t pt-3 text-sm">
                        {[
                            ...new Set([...expected.keys(), ...typed.keys()]),
                        ].map((rate) => (
                            <li key={rate}>
                                IVA {number(String(rate))} %: conceptos{' '}
                                <strong>{money(typed.get(rate) ?? 0)}</strong>{' '}
                                de {money(expected.get(rate) ?? 0)}
                            </li>
                        ))}
                    </ul>
                    {pricesIncludeVat(form.data.lines, expected) && (
                        <p role="status" className="text-sm">
                            Los conceptos suman el total de la factura: parece
                            que los precios llevan el IVA incluido. Pulsa
                            «Descontar el IVA de los precios».
                        </p>
                    )}
                    <Button className="w-fit" disabled={form.processing}>
                        {form.processing ? 'Guardando…' : 'Guardar conceptos'}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
