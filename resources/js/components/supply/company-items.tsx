import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    date,
    money,
    SupplyDialogContent,
} from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type CompanyItem = {
    id: number;
    code: string;
    kind: string;
    name: string;
    brand: string | null;
    model: string | null;
    serial_number: string | null;
    quantity: string;
    remaining_quantity: string;
    status: string;
    supplier_id: number | null;
    supplier: string | null;
    vendor_name: string | null;
    location: string | null;
    notes: string | null;
    purchased_on: string;
    warranty_until: string | null;
    holder: string | null;
    unit_cost: string | null;
    invoice: string | null;
};
export type Invoice = {
    value: string;
    number: string | null;
    date: string;
    vendor: string | null;
    supplier_id: number | null;
    subtotal: string;
    url: string;
};
export type ItemOptions = {
    today: string;
    suppliers: { id: number; legal_name: string }[];
    users: { id: number; name: string }[];
    invoices: Invoice[];
    finance: boolean;
};

export const kindLabels: Record<string, string> = {
    tool: 'Herramienta',
    equipment: 'Equipo',
    material: 'Material',
};
export const statusLabels: Record<string, string> = {
    available: 'Disponible',
    assigned: 'Entregado',
    repair: 'En reparación',
    consumed: 'Gastado',
    lost: 'Perdido',
    retired: 'De baja',
};
export const eventLabels: Record<string, string> = {
    registered: 'Compra registrada',
    assigned: 'Entregado',
    returned: 'Devuelto',
    repair: 'Enviado a reparar',
    repaired: 'Reparado',
    consumed: 'Material gastado',
    lost: 'Perdido',
    found: 'Encontrado',
    retired: 'Dado de baja',
};
const actionLabels: Record<string, string> = {
    assigned: 'Entregar a una persona',
    returned: 'Registrar devolución',
    repair: 'Enviar a reparar',
    repaired: 'Vuelve de reparación',
    consumed: 'Registrar gasto de material',
    lost: 'Marcar como perdido',
    found: 'Ha aparecido',
    retired: 'Dar de baja',
};

const selectClass =
    'h-9 w-full min-w-0 rounded-md border bg-background px-3 text-sm';

type Errors = Record<string, string | undefined>;
type Purchase = {
    purchased_on: string;
    supplier_id: string;
    vendor_name: string;
    invoice: string;
    warranty_until: string;
    location: string;
};

function Field({
    id,
    label,
    error,
    hint,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid min-w-0 content-start gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

function PurchaseFields({
    prefix,
    data,
    change,
    errors,
    options,
}: {
    prefix: string;
    data: Purchase;
    change: (values: Partial<Purchase>) => void;
    errors: Errors;
    options: ItemOptions;
}) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {options.finance && (
                <div className="sm:col-span-2">
                    <Field
                        id={`${prefix}-invoice`}
                        label="Factura o tique"
                        error={errors.invoice}
                        hint="Elige una factura ya registrada. Si todavía no lo está, puedes enlazarla más tarde."
                    >
                        <select
                            id={`${prefix}-invoice`}
                            className={selectClass}
                            value={data.invoice}
                            onChange={(event) => {
                                const invoice = options.invoices.find(
                                    (row) => row.value === event.target.value,
                                );
                                change(
                                    invoice
                                        ? {
                                              invoice: invoice.value,
                                              purchased_on: invoice.date,
                                              supplier_id: String(
                                                  invoice.supplier_id ?? '',
                                              ),
                                              vendor_name: invoice.supplier_id
                                                  ? ''
                                                  : (invoice.vendor ?? ''),
                                          }
                                        : { invoice: '' },
                                );
                            }}
                        >
                            <option value="">Sin factura enlazada</option>
                            {options.invoices.map((row) => (
                                <option key={row.value} value={row.value}>
                                    {[
                                        date(row.date),
                                        row.vendor,
                                        row.number,
                                        money(row.subtotal),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </option>
                            ))}
                        </select>
                    </Field>
                </div>
            )}
            <Field
                id={`${prefix}-date`}
                label="Fecha de compra"
                error={errors.purchased_on}
            >
                <Input
                    id={`${prefix}-date`}
                    type="date"
                    required
                    max={options.today}
                    value={data.purchased_on}
                    onChange={(event) =>
                        change({ purchased_on: event.target.value })
                    }
                />
            </Field>
            <Field
                id={`${prefix}-supplier`}
                label="Proveedor"
                error={errors.supplier_id}
            >
                <select
                    id={`${prefix}-supplier`}
                    className={selectClass}
                    value={data.supplier_id}
                    onChange={(event) =>
                        change({
                            supplier_id: event.target.value,
                            vendor_name: '',
                        })
                    }
                >
                    <option value="">Otro comercio</option>
                    {options.suppliers.map((supplier) => (
                        <option key={supplier.id} value={supplier.id}>
                            {supplier.legal_name}
                        </option>
                    ))}
                </select>
            </Field>
            {!data.supplier_id && (
                <Field
                    id={`${prefix}-vendor`}
                    label="Comercio"
                    error={errors.vendor_name}
                >
                    <Input
                        id={`${prefix}-vendor`}
                        maxLength={255}
                        value={data.vendor_name}
                        onChange={(event) =>
                            change({ vendor_name: event.target.value })
                        }
                    />
                </Field>
            )}
            <Field
                id={`${prefix}-warranty`}
                label="Garantía hasta"
                error={errors.warranty_until}
            >
                <Input
                    id={`${prefix}-warranty`}
                    type="date"
                    min={data.purchased_on}
                    value={data.warranty_until}
                    onChange={(event) =>
                        change({ warranty_until: event.target.value })
                    }
                />
            </Field>
            <Field
                id={`${prefix}-location`}
                label="Dónde se guarda"
                error={errors.location}
            >
                <Input
                    id={`${prefix}-location`}
                    maxLength={255}
                    placeholder="Taller, furgoneta, oficina..."
                    value={data.location}
                    onChange={(event) =>
                        change({ location: event.target.value })
                    }
                />
            </Field>
        </div>
    );
}

const emptyLine = {
    kind: 'tool',
    name: '',
    brand: '',
    model: '',
    serial_number: '',
    quantity: '1',
    unit_cost: '',
};
type Line = typeof emptyLine;

export function RegisterPurchaseDialog({
    options,
    invoice,
    trigger,
}: {
    options: ItemOptions;
    invoice?: Invoice;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm<Purchase & { lines: Line[] }>({
        purchased_on: invoice?.date ?? options.today,
        supplier_id: String(invoice?.supplier_id ?? ''),
        vendor_name: invoice?.supplier_id ? '' : (invoice?.vendor ?? ''),
        invoice: invoice?.value ?? '',
        warranty_until: '',
        location: '',
        lines: [emptyLine],
    });
    const errors = form.errors as Errors;
    const setLine = (index: number, values: Partial<Line>) =>
        form.setData(
            'lines',
            form.data.lines.map((line, position) =>
                position === index ? { ...line, ...values } : line,
            ),
        );
    const total = form.data.lines.reduce(
        (sum, line) => sum + Number(line.quantity) * Number(line.unit_cost),
        0,
    );
    form.transform(({ invoice: linked, lines, ...purchase }) => ({
        ...purchase,
        ...(options.finance ? { invoice: linked } : {}),
        lines: lines.map(({ unit_cost, ...line }) =>
            options.finance ? { ...line, unit_cost } : line,
        ),
    }));

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <SupplyDialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-3xl">
                <form
                    className="grid min-w-0 gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/company-items', {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                setOpen(false);
                            },
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Registrar compra</DialogTitle>
                        <DialogDescription>
                            Para lo que la empresa compra y se queda. Lo que se
                            vende o se instala va por Compras e Inventario.
                        </DialogDescription>
                    </DialogHeader>
                    <PurchaseFields
                        prefix="register"
                        data={form.data}
                        change={(values) =>
                            form.setData((current) => ({
                                ...current,
                                ...values,
                            }))
                        }
                        errors={errors}
                        options={options}
                    />
                    <fieldset className="grid min-w-0 gap-3">
                        <legend className="mb-2 text-sm font-semibold">
                            Qué se ha comprado
                        </legend>
                        {form.data.lines.map((line, index) => (
                            <div
                                key={index}
                                className="grid min-w-0 gap-3 rounded-md border p-3 sm:grid-cols-6"
                            >
                                <div className="sm:col-span-2">
                                    <Field
                                        id={`line-${index}-kind`}
                                        label="Tipo"
                                        error={errors[`lines.${index}.kind`]}
                                    >
                                        <select
                                            id={`line-${index}-kind`}
                                            className={selectClass}
                                            value={line.kind}
                                            onChange={(event) =>
                                                setLine(index, {
                                                    kind: event.target.value,
                                                })
                                            }
                                        >
                                            {Object.entries(kindLabels).map(
                                                ([value, label]) => (
                                                    <option
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {label}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </Field>
                                </div>
                                <div className="sm:col-span-4">
                                    <Field
                                        id={`line-${index}-name`}
                                        label="Nombre"
                                        error={errors[`lines.${index}.name`]}
                                    >
                                        <Input
                                            id={`line-${index}-name`}
                                            required
                                            maxLength={255}
                                            placeholder="Taladro percutor, escalera, bridas..."
                                            value={line.name}
                                            onChange={(event) =>
                                                setLine(index, {
                                                    name: event.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                </div>
                                {(
                                    [
                                        ['brand', 'Marca'],
                                        ['model', 'Modelo'],
                                        ['serial_number', 'Número de serie'],
                                    ] as const
                                ).map(([key, label]) => (
                                    <div key={key} className="sm:col-span-2">
                                        <Field
                                            id={`line-${index}-${key}`}
                                            label={label}
                                            error={
                                                errors[`lines.${index}.${key}`]
                                            }
                                        >
                                            <Input
                                                id={`line-${index}-${key}`}
                                                maxLength={120}
                                                value={line[key]}
                                                onChange={(event) =>
                                                    setLine(index, {
                                                        [key]: event.target
                                                            .value,
                                                    })
                                                }
                                            />
                                        </Field>
                                    </div>
                                ))}
                                <div className="sm:col-span-2">
                                    <Field
                                        id={`line-${index}-quantity`}
                                        label="Cantidad"
                                        error={
                                            errors[`lines.${index}.quantity`]
                                        }
                                    >
                                        <Input
                                            id={`line-${index}-quantity`}
                                            type="number"
                                            required
                                            min={
                                                line.kind === 'material'
                                                    ? '0.001'
                                                    : '1'
                                            }
                                            max={
                                                line.kind === 'material'
                                                    ? '99999'
                                                    : '50'
                                            }
                                            step={
                                                line.kind === 'material'
                                                    ? '0.001'
                                                    : '1'
                                            }
                                            value={line.quantity}
                                            onChange={(event) =>
                                                setLine(index, {
                                                    quantity:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                </div>
                                {options.finance && (
                                    <div className="sm:col-span-2">
                                        <Field
                                            id={`line-${index}-cost`}
                                            label="Precio por unidad sin IVA (€)"
                                            error={
                                                errors[
                                                    `lines.${index}.unit_cost`
                                                ]
                                            }
                                        >
                                            <Input
                                                id={`line-${index}-cost`}
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={line.unit_cost}
                                                onChange={(event) =>
                                                    setLine(index, {
                                                        unit_cost:
                                                            event.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                    </div>
                                )}
                                {form.data.lines.length > 1 && (
                                    <div className="flex items-end sm:col-span-2">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() =>
                                                form.setData(
                                                    'lines',
                                                    form.data.lines.filter(
                                                        (_, position) =>
                                                            position !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            Quitar línea
                                        </Button>
                                    </div>
                                )}
                            </div>
                        ))}
                        {errors.lines && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.lines}
                            </p>
                        )}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.data.lines.length >= 50}
                                onClick={() =>
                                    form.setData('lines', [
                                        ...form.data.lines,
                                        emptyLine,
                                    ])
                                }
                            >
                                <Plus className="size-4" />
                                Añadir línea
                            </Button>
                            {options.finance && (
                                <span className="text-sm">
                                    <span>Total sin IVA</span>{' '}
                                    <strong>{money(total)}</strong>
                                </span>
                            )}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Se crea una ficha por cada herramienta o equipo. El
                            material comparte una sola ficha con su cantidad.
                        </p>
                    </fieldset>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Registrar compra
                        </Button>
                    </DialogFooter>
                </form>
            </SupplyDialogContent>
        </Dialog>
    );
}

export function EditItemDialog({
    item,
    options,
}: {
    item: CompanyItem;
    options: ItemOptions;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: item.name,
        brand: item.brand ?? '',
        model: item.model ?? '',
        serial_number: item.serial_number ?? '',
        notes: item.notes ?? '',
        unit_cost: item.unit_cost ?? '',
        purchased_on: item.purchased_on,
        supplier_id: String(item.supplier_id ?? ''),
        vendor_name: item.vendor_name ?? '',
        invoice: item.invoice ?? '',
        warranty_until: item.warranty_until ?? '',
        location: item.location ?? '',
    });
    const errors = form.errors as Errors;
    form.transform(({ invoice, unit_cost, ...data }) =>
        options.finance ? { ...data, invoice, unit_cost } : data,
    );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">Editar</Button>
            </DialogTrigger>
            <SupplyDialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
                <form
                    className="grid min-w-0 gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put(`/company-items/${item.id}`, {
                            preserveScroll: true,
                            onSuccess: () => setOpen(false),
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Editar ficha</DialogTitle>
                        <DialogDescription>{item.code}</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {(
                            [
                                ['name', 'Nombre', 255],
                                ['brand', 'Marca', 120],
                                ['model', 'Modelo', 120],
                                ['serial_number', 'Número de serie', 120],
                            ] as const
                        ).map(([key, label, max]) => (
                            <Field
                                key={key}
                                id={`edit-${key}`}
                                label={label}
                                error={errors[key]}
                            >
                                <Input
                                    id={`edit-${key}`}
                                    required={key === 'name'}
                                    maxLength={max}
                                    value={form.data[key]}
                                    onChange={(event) =>
                                        form.setData(key, event.target.value)
                                    }
                                />
                            </Field>
                        ))}
                        {options.finance && (
                            <Field
                                id="edit-cost"
                                label="Precio por unidad sin IVA (€)"
                                error={errors.unit_cost}
                            >
                                <Input
                                    id="edit-cost"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={form.data.unit_cost}
                                    onChange={(event) =>
                                        form.setData(
                                            'unit_cost',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        )}
                    </div>
                    <PurchaseFields
                        prefix="edit"
                        data={form.data}
                        change={(values) =>
                            form.setData((current) => ({
                                ...current,
                                ...values,
                            }))
                        }
                        errors={errors}
                        options={options}
                    />
                    <Field id="edit-notes" label="Notas" error={errors.notes}>
                        <Textarea
                            id="edit-notes"
                            maxLength={2000}
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                    </Field>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </SupplyDialogContent>
        </Dialog>
    );
}

export function ItemEventDialog({
    item,
    type,
    options,
}: {
    item: CompanyItem;
    type: string;
    options: ItemOptions;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        type,
        occurred_on: options.today,
        holder_id: '',
        quantity: '',
        notes: '',
    });
    const errors = form.errors as Errors;
    const reason = ['lost', 'retired'].includes(type);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    {actionLabels[type]}
                </Button>
            </DialogTrigger>
            <SupplyDialogContent>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(`/company-items/${item.id}/events`, {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                setOpen(false);
                            },
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{actionLabels[type]}</DialogTitle>
                        <DialogDescription>
                            {item.code} · {item.name}
                        </DialogDescription>
                    </DialogHeader>
                    {type === 'assigned' && (
                        <Field
                            id="event-holder"
                            label="Persona"
                            error={errors.holder_id}
                        >
                            <select
                                id="event-holder"
                                className={selectClass}
                                required
                                value={form.data.holder_id}
                                onChange={(event) =>
                                    form.setData(
                                        'holder_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Elige una persona</option>
                                {options.users.map((user) => (
                                    <option key={user.id} value={user.id}>
                                        {user.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    {type === 'consumed' && (
                        <Field
                            id="event-quantity"
                            label="Cantidad gastada"
                            error={errors.quantity}
                        >
                            <Input
                                id="event-quantity"
                                type="number"
                                required
                                min="0.001"
                                step="0.001"
                                max={item.remaining_quantity}
                                value={form.data.quantity}
                                onChange={(event) =>
                                    form.setData('quantity', event.target.value)
                                }
                            />
                        </Field>
                    )}
                    <Field
                        id="event-date"
                        label="Fecha"
                        error={errors.occurred_on}
                    >
                        <Input
                            id="event-date"
                            type="date"
                            required
                            min={item.purchased_on}
                            max={options.today}
                            value={form.data.occurred_on}
                            onChange={(event) =>
                                form.setData('occurred_on', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="event-notes"
                        label={reason ? 'Motivo' : 'Notas'}
                        error={errors.notes}
                    >
                        <Textarea
                            id="event-notes"
                            required={reason}
                            maxLength={2000}
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                    </Field>
                    {errors.type && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.type}
                        </p>
                    )}
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Guardar movimiento
                        </Button>
                    </DialogFooter>
                </form>
            </SupplyDialogContent>
        </Dialog>
    );
}

export function DeleteItemDialog({ item }: { item: CompanyItem }) {
    const [open, setOpen] = useState(false);
    const form = useForm({});
    const error = (form.errors as Errors).item;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="ghost">
                    Borrar ficha
                </Button>
            </DialogTrigger>
            <SupplyDialogContent>
                <DialogHeader>
                    <DialogTitle>Borrar ficha</DialogTitle>
                    <DialogDescription>
                        Solo para altas hechas por error. La factura enlazada no
                        se toca, y no se puede deshacer.
                    </DialogDescription>
                </DialogHeader>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <DialogFooter>
                    <Button
                        variant="destructive"
                        disabled={form.processing}
                        onClick={() => form.delete(`/company-items/${item.id}`)}
                    >
                        Borrar definitivamente
                    </Button>
                </DialogFooter>
            </SupplyDialogContent>
        </Dialog>
    );
}
