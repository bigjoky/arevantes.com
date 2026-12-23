import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { useSupplyConfirmation } from '@/components/supply/confirm-operation';
import { Panel, qty } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';

type Line = {
    id: number;
    description: string;
    quantity: string;
    received_quantity: string;
    product: {
        track_stock: boolean;
        track_serials: boolean;
        unit: { symbol: string } | null;
    } | null;
};
type Warehouse = { id: number; name: string };

const reasons = [
    ['damaged', 'Dañado'],
    ['wrong_item', 'Artículo equivocado'],
    ['defective', 'Defectuoso'],
    ['incomplete', 'Incompleto'],
    ['documentation', 'Falta documentación'],
    ['other', 'Otro motivo'],
];
const severities = [
    ['minor', 'Leve'],
    ['major', 'Grave'],
    ['critical', 'Crítica'],
];

const pending = (line: Line) =>
    Math.round(
        (Number(line.quantity) - Number(line.received_quantity)) * 1000,
    ) / 1000;
const receivable = (lines: Line[]) =>
    lines.filter((line) => line.product?.track_stock && pending(line) > 0);
const countSerials = (value: string) =>
    value.split(/[\r\n,;]+/).filter((serial) => serial.trim()).length;

const blank = (lines: Line[], warehouseId: string) => {
    const each = (value: string) =>
        Object.fromEntries(lines.map((line) => [line.id, value]));

    return {
        operation_key: crypto.randomUUID() as string,
        warehouse_id: warehouseId,
        supplier_delivery_note: '',
        quantities: each('0'),
        serials: each(''),
        rejected_quantities: each('0'),
        rejection_reasons: each(''),
        rejection_severities: each(''),
        rejection_notes: each(''),
        photos: [] as File[],
    };
};

/** El borrador vive en la página: cambiar de pestaña no lo pierde. */
export function useReceiveForm(
    orderId: number,
    lines: Line[],
    warehouseId: string,
) {
    const form = useForm(blank(lines, warehouseId));
    const protection = useOperationsFormProtection(() => form);
    const confirmation = useSupplyConfirmation();
    const submit = () =>
        confirmation.confirm(() => {
            if (!protection.beginSubmit()) {
                return;
            }

            form.post(`/purchases/${orderId}/receive`, {
                onSuccess: () => {
                    const clean = blank(lines, form.data.warehouse_id);
                    form.setDefaults(clean);
                    protection.saved();
                    form.setData(clean);
                },
                onFinish: protection.finishSubmit,
            });
        });

    return {
        form,
        submit,
        dialogs: (
            <>
                {protection.confirmation}
                {confirmation.dialog}
            </>
        ),
    };
}

export function ReceiveForm({
    receive: { form, submit },
    lines,
    warehouses,
}: {
    receive: ReturnType<typeof useReceiveForm>;
    lines: Line[];
    warehouses: Warehouse[];
}) {
    const { data } = form;
    const open = receivable(lines);
    const setLine = (
        field:
            | 'quantities'
            | 'serials'
            | 'rejected_quantities'
            | 'rejection_reasons'
            | 'rejection_severities'
            | 'rejection_notes',
        id: number,
        value: string,
    ) => form.setData(field, { ...data[field], [id]: value });

    return (
        <Panel title="Registrar recepción">
            <form
                className="grid gap-4 p-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <div className="supply-filters">
                    <label>
                        Almacén
                        <select
                            required
                            value={data.warehouse_id}
                            onChange={(event) =>
                                form.setData('warehouse_id', event.target.value)
                            }
                        >
                            <option value="">Seleccionar</option>
                            {warehouses.map((warehouse) => (
                                <option key={warehouse.id} value={warehouse.id}>
                                    {warehouse.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Albarán proveedor
                        <Input
                            value={data.supplier_delivery_note}
                            onChange={(event) =>
                                form.setData(
                                    'supplier_delivery_note',
                                    event.target.value,
                                )
                            }
                        />
                    </label>
                    <label>
                        Fotos (hasta 5)
                        <Input
                            key={data.operation_key}
                            type="file"
                            multiple
                            accept="image/jpeg,image/png"
                            onChange={(event) =>
                                form.setData(
                                    'photos',
                                    Array.from(event.target.files ?? []),
                                )
                            }
                        />
                    </label>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    className="w-fit"
                    onClick={() =>
                        form.setData('quantities', {
                            ...data.quantities,
                            ...Object.fromEntries(
                                open.map((line) => [
                                    line.id,
                                    String(
                                        Math.max(
                                            0,
                                            Math.round(
                                                (pending(line) -
                                                    Number(
                                                        data
                                                            .rejected_quantities[
                                                            line.id
                                                        ],
                                                    )) *
                                                    1000,
                                            ) / 1000,
                                        ),
                                    ),
                                ]),
                            ),
                        })
                    }
                >
                    Recibir todo lo pendiente
                </Button>
                {open.map((line) => {
                    const step = line.product?.track_serials ? '1' : '0.001';
                    const serials = countSerials(data.serials[line.id]);

                    return (
                        <fieldset
                            key={line.id}
                            className="grid gap-3 border-t pt-4"
                        >
                            <legend className="sr-only">
                                {line.description}
                            </legend>
                            <p className="text-sm font-medium">
                                {line.description}{' '}
                                <span className="font-normal text-muted-foreground">
                                    Pendiente: {qty(pending(line))}{' '}
                                    {line.product?.unit?.symbol}
                                </span>
                            </p>
                            <div className="supply-filters">
                                <label>
                                    Recibido correcto
                                    <Input
                                        type="number"
                                        min="0"
                                        step={step}
                                        max={pending(line)}
                                        value={data.quantities[line.id]}
                                        onChange={(event) =>
                                            setLine(
                                                'quantities',
                                                line.id,
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label>
                                    Rechazado
                                    <Input
                                        type="number"
                                        min="0"
                                        step={step}
                                        max={pending(line)}
                                        value={
                                            data.rejected_quantities[line.id]
                                        }
                                        onChange={(event) =>
                                            setLine(
                                                'rejected_quantities',
                                                line.id,
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                {Number(data.rejected_quantities[line.id]) >
                                    0 && (
                                    <>
                                        <RejectionSelect
                                            label="Motivo del rechazo"
                                            options={reasons}
                                            value={
                                                data.rejection_reasons[line.id]
                                            }
                                            onChange={(value) =>
                                                setLine(
                                                    'rejection_reasons',
                                                    line.id,
                                                    value,
                                                )
                                            }
                                        />
                                        <RejectionSelect
                                            label="Gravedad"
                                            options={severities}
                                            value={
                                                data.rejection_severities[
                                                    line.id
                                                ]
                                            }
                                            onChange={(value) =>
                                                setLine(
                                                    'rejection_severities',
                                                    line.id,
                                                    value,
                                                )
                                            }
                                        />
                                        <label>
                                            Qué ha pasado
                                            <Input
                                                required
                                                maxLength={2000}
                                                value={
                                                    data.rejection_notes[
                                                        line.id
                                                    ]
                                                }
                                                onChange={(event) =>
                                                    setLine(
                                                        'rejection_notes',
                                                        line.id,
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    </>
                                )}
                            </div>
                            {line.product?.track_serials &&
                                Number(data.quantities[line.id]) > 0 && (
                                    <label className="grid gap-1 text-sm">
                                        Números de serie, uno por línea (
                                        {serials} de{' '}
                                        {qty(data.quantities[line.id])})
                                        <textarea
                                            required
                                            rows={4}
                                            className="rounded-md border bg-transparent px-3 py-2"
                                            value={data.serials[line.id]}
                                            onChange={(event) =>
                                                setLine(
                                                    'serials',
                                                    line.id,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                )}
                        </fieldset>
                    );
                })}
                {Object.entries(form.errors).map(([key, message]) => (
                    <InputError key={key} message={message} />
                ))}
                <Button
                    type="submit"
                    className="w-fit"
                    disabled={form.processing}
                >
                    Registrar recepción
                </Button>
            </form>
        </Panel>
    );
}

function RejectionSelect({
    label,
    options,
    value,
    onChange,
}: {
    label: string;
    options: string[][];
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <label>
            {label}
            <select
                required
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">Seleccionar</option>
                {options.map(([key, text]) => (
                    <option key={key} value={key}>
                        {text}
                    </option>
                ))}
            </select>
        </label>
    );
}
