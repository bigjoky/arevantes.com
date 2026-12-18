import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { money, qty } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';

type Line = {
    product: {
        id: number;
        sku: string | null;
        name: string;
        unit: string | null;
        track_serials: boolean;
    };
    needs_count: boolean;
    counted_at: string | null;
    counted_quantity: number | null;
    expected_quantity: number | null;
    difference: number | null;
    missing_serials: string[];
    unexpected_serials: string[];
};
type Count = {
    id: number;
    number: string;
    status: string;
    warehouse: { id: number; name: string };
    assigned: { name: string } | null;
    submitted_by: { name: string } | null;
    submitted_at: string | null;
    due_on: string | null;
    notes: string | null;
    review_notes: string | null;
    can_review: boolean;
    movement: { number: string } | null;
    reviewer: { name: string } | null;
    lines: Line[];
};
type Amounts = Record<string, string | number | null>;
type Props = {
    count: Count;
    costs: Amounts | null;
    current: Amounts;
    pendingLosses: Amounts;
};

const statuses: Record<string, string> = {
    pending: 'Por contar',
    recount: 'Se está repasando',
    review: 'Por confirmar',
    posted: 'Cerrado',
    cancelled: 'Cancelado',
};
const time = (value: string) =>
    new Date(value).toLocaleString('es-ES', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
const differs = (line: Line) =>
    Boolean(line.difference) ||
    line.missing_serials.length + line.unexpected_serials.length > 0;

export default function StockCountReview(props: Props) {
    const { count, costs } = props;
    const counting = ['pending', 'recount'].includes(count.status);
    const different = count.lines.filter(differs);
    const matching = count.lines.filter((line) => !differs(line));
    const value = costs
        ? different.reduce(
              (total, line) =>
                  total +
                  (line.difference ?? 0) * Number(costs[line.product.id] ?? 0),
              0,
          )
        : null;

    return (
        <>
            <Head title={count.number} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div className="grid gap-1 text-sm">
                        <h1 className="text-xl font-semibold">
                            {count.warehouse.name} · {count.number}
                        </h1>
                        <p>{statuses[count.status]}</p>
                        <p className="text-muted-foreground">
                            {count.submitted_by && count.submitted_at
                                ? `Contado por ${count.submitted_by.name}, enviado el ${time(count.submitted_at)}`
                                : `Lo cuenta ${count.assigned?.name ?? 'quien decida la oficina'}`}
                            {count.due_on &&
                                counting &&
                                ` · vence el ${new Date(`${count.due_on}T12:00:00`).toLocaleDateString('es-ES')}`}
                        </p>
                        {count.notes && <p>{count.notes}</p>}
                        {count.review_notes && (
                            <p>Nota de la oficina: {count.review_notes}</p>
                        )}
                    </div>
                    <Button variant="outline" asChild>
                        <Link href="/inventory/counts">Recuentos</Link>
                    </Button>
                </header>
                {counting || count.status === 'cancelled' ? (
                    <section className="grid gap-2 text-sm">
                        {counting && (
                            <p>
                                Se cuenta desde la app. Lo esperado y las
                                diferencias aparecerán aquí al enviarlo.
                            </p>
                        )}
                        <ul className="divide-y border-y">
                            {count.lines.map((line) => (
                                <li key={line.product.id} className="py-2">
                                    <ProductName line={line} />
                                </li>
                            ))}
                        </ul>
                    </section>
                ) : (
                    <>
                        <Differences
                            {...props}
                            lines={different}
                            value={value}
                        />
                        {matching.length > 0 && (
                            <details className="text-sm">
                                <summary className="cursor-pointer font-medium">
                                    {matching.length} productos cuadran
                                </summary>
                                <ul className="mt-2 divide-y border-y">
                                    {matching.map((line) => (
                                        <li
                                            key={line.product.id}
                                            className="flex justify-between gap-3 py-2"
                                        >
                                            <ProductName line={line} />
                                            {qty(
                                                line.counted_quantity ?? 0,
                                            )}{' '}
                                            {line.product.unit}
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                        {count.status === 'posted' && (
                            <p className="text-sm text-muted-foreground">
                                {count.movement
                                    ? `Ajustado con el movimiento ${count.movement.number}${count.reviewer ? `, confirmado por ${count.reviewer.name}` : ''}.`
                                    : 'Todo cuadraba: no hizo falta ajustar nada.'}
                            </p>
                        )}
                    </>
                )}
                {(counting || count.status === 'review') && (
                    <Button
                        variant="ghost"
                        className="w-fit"
                        onClick={() => {
                            if (
                                confirm(
                                    `¿Cancelar el recuento ${count.number}? Lo contado no se aplicará.`,
                                )
                            ) {
                                router.delete(`/inventory/counts/${count.id}`);
                            }
                        }}
                    >
                        Cancelar recuento
                    </Button>
                )}
            </div>
        </>
    );
}

function ProductName({ line }: { line: Line }) {
    return (
        <span>
            <span className="font-medium">{line.product.name}</span>{' '}
            <span className="text-muted-foreground">{line.product.sku}</span>
        </span>
    );
}

function Differences({
    count,
    costs,
    current,
    pendingLosses,
    lines,
    value,
}: Props & { lines: Line[]; value: number | null }) {
    const [selected, setSelected] = useState<number[]>([]);
    const approve = useForm({});
    const recount = useForm({ product_ids: [] as number[], notes: '' });
    const errors = {
        ...approve.errors,
        ...recount.errors,
    } as Record<string, string | undefined>;
    const processing = approve.processing || recount.processing;

    if (lines.length === 0) {
        return null;
    }

    return (
        <section className="grid gap-4">
            <h2 className="font-medium">
                {lines.length} con diferencias
                {value !== null && ` · ${money(value)}`}
            </h2>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[44rem] text-sm">
                    <thead>
                        <tr className="border-b text-left text-muted-foreground">
                            {count.can_review && (
                                <th className="w-8">
                                    <span className="sr-only">Repetir</span>
                                </th>
                            )}
                            <th className="py-2 font-normal">Producto</th>
                            <th className="text-right font-normal">Esperado</th>
                            <th className="text-right font-normal">Contado</th>
                            <th className="text-right font-normal">
                                Diferencia
                            </th>
                            {costs && (
                                <th className="text-right font-normal">
                                    Valor
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {lines.map((line) => {
                            const id = line.product.id;
                            const difference = line.difference ?? 0;

                            return (
                                <tr key={id} className="border-b align-top">
                                    {count.can_review && (
                                        <td className="py-3">
                                            <input
                                                type="checkbox"
                                                aria-label={`Pedir que se repita ${line.product.name}`}
                                                checked={selected.includes(id)}
                                                onChange={(event) =>
                                                    setSelected(
                                                        event.target.checked
                                                            ? [...selected, id]
                                                            : selected.filter(
                                                                  (item) =>
                                                                      item !==
                                                                      id,
                                                              ),
                                                    )
                                                }
                                            />
                                        </td>
                                    )}
                                    <td className="py-3">
                                        <ProductName line={line} />
                                        <div className="grid gap-1 text-muted-foreground">
                                            {line.counted_at && (
                                                <span>
                                                    Contado el{' '}
                                                    {time(line.counted_at)}
                                                </span>
                                            )}
                                            {line.missing_serials.length >
                                                0 && (
                                                <span>
                                                    Faltan:{' '}
                                                    {line.missing_serials.join(
                                                        ', ',
                                                    )}
                                                </span>
                                            )}
                                            {line.unexpected_serials.length >
                                                0 && (
                                                <span>
                                                    Sobran:{' '}
                                                    {line.unexpected_serials.join(
                                                        ', ',
                                                    )}
                                                </span>
                                            )}
                                            {count.can_review &&
                                                Number(current[id] ?? 0) !==
                                                    line.expected_quantity && (
                                                    <span>
                                                        Ha habido movimientos
                                                        después: ahora constan{' '}
                                                        {qty(current[id] ?? 0)}
                                                    </span>
                                                )}
                                            {pendingLosses[id] && (
                                                <span className="text-amber-700">
                                                    Hay una merma de{' '}
                                                    {qty(pendingLosses[id])} sin
                                                    confirmar. Si es la misma
                                                    diferencia,{' '}
                                                    <Link
                                                        href="/inventory/losses"
                                                        className="underline"
                                                    >
                                                        resuelve la merma
                                                    </Link>{' '}
                                                    y pide repetir el recuento.
                                                </span>
                                            )}
                                        </div>
                                    </td>
                                    <td className="py-3 text-right">
                                        {qty(line.expected_quantity ?? 0)}
                                    </td>
                                    <td className="py-3 text-right">
                                        {qty(line.counted_quantity ?? 0)}
                                    </td>
                                    <td className="py-3 text-right font-medium">
                                        {difference > 0 ? '+' : ''}
                                        {qty(difference)} {line.product.unit}
                                    </td>
                                    {costs && (
                                        <td className="py-3 text-right">
                                            {money(
                                                difference *
                                                    Number(costs[id] ?? 0),
                                            )}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            {count.can_review && (
                <div className="grid gap-6 text-sm lg:grid-cols-2">
                    <form
                        className="grid content-start gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            approve.post(
                                `/inventory/counts/${count.id}/approve`,
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <p>
                            Se sumará o restará cada diferencia a las
                            existencias actuales.
                        </p>
                        <Button className="w-fit" disabled={processing}>
                            Confirmar y ajustar
                        </Button>
                        <InputError message={errors.lines ?? errors.status} />
                    </form>
                    <form
                        className="grid content-start gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            recount.transform((data) => ({
                                ...data,
                                product_ids: selected,
                            }));
                            recount.post(
                                `/inventory/counts/${count.id}/recount`,
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <label className="grid gap-1">
                            Marca los productos que hay que repetir y explica el
                            motivo
                            <input
                                required
                                minLength={3}
                                maxLength={2000}
                                className="h-9 rounded-md border bg-transparent px-3"
                                value={recount.data.notes}
                                onChange={(event) =>
                                    recount.setData('notes', event.target.value)
                                }
                            />
                        </label>
                        <p className="text-muted-foreground">
                            Quien cuenta verá este texto: no escribas
                            cantidades.
                        </p>
                        <InputError
                            message={errors.product_ids ?? errors.notes}
                        />
                        <Button
                            variant="outline"
                            className="w-fit"
                            disabled={processing || selected.length === 0}
                        >
                            Pedir que se repita
                        </Button>
                    </form>
                </div>
            )}
        </section>
    );
}

StockCountReview.layout = {
    breadcrumbs: [
        { title: 'Supply', href: '/inventory' },
        { title: 'Stock counts', href: '/inventory/counts' },
        { title: 'Count', href: '#' },
    ],
};
