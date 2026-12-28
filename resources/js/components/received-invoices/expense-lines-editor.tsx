import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { lineSubtotal, newExpenseLine, withoutVat } from '@/lib/expense-lines';
import type { ExpenseLineInput } from '@/lib/expense-lines';

const fields = [
    ['quantity', 'Cantidad', { min: '0.001', step: '0.001' }],
    ['unit_price', 'Precio sin IVA', { step: '0.0001' }],
    ['discount_percent', 'Dto. (%)', { min: '0', max: '100', step: '0.01' }],
    ['tax_rate', 'IVA (%)', { min: '0', max: '100', step: '0.001' }],
] as const;

/** Its inputs are named as lines[n][field], so any form around it sends them. */
export function ExpenseLinesEditor({
    lines,
    onChange,
    errors,
    currency = 'EUR',
}: {
    lines: ExpenseLineInput[];
    onChange: (lines: ExpenseLineInput[]) => void;
    errors: Record<string, string | undefined>;
    currency?: string;
}) {
    const amount = new Intl.NumberFormat('es-ES', {
        style: 'currency',
        // An unfinished code is not a valid currency yet.
        currency: /^[A-Z]{3}$/.test(currency) ? currency : 'EUR',
    });
    const set = (key: string, field: keyof ExpenseLineInput, value: string) =>
        onChange(
            lines.map((line) =>
                line.key === key ? { ...line, [field]: value } : line,
            ),
        );

    return (
        <div className="grid gap-3">
            {lines.map((line, index) => (
                <fieldset
                    key={line.key}
                    className="grid min-w-0 gap-3 border-t pt-3 sm:grid-cols-12 sm:items-end"
                >
                    <legend className="sr-only">Concepto {index + 1}</legend>
                    <label className="grid gap-1 text-sm sm:col-span-9">
                        Descripción
                        <Input
                            name={`lines[${index}][description]`}
                            value={line.description}
                            required
                            maxLength={2000}
                            onChange={(event) =>
                                set(line.key, 'description', event.target.value)
                            }
                        />
                    </label>
                    <label className="grid gap-1 text-sm sm:col-span-3">
                        Referencia (opcional)
                        <Input
                            name={`lines[${index}][reference]`}
                            value={line.reference}
                            maxLength={100}
                            onChange={(event) =>
                                set(line.key, 'reference', event.target.value)
                            }
                        />
                    </label>
                    <div className="grid grid-cols-2 gap-3 sm:col-span-9 sm:grid-cols-4">
                        {fields.map(([field, label, limits]) => (
                            <label key={field} className="grid gap-1 text-sm">
                                {label}
                                <Input
                                    name={`lines[${index}][${field}]`}
                                    type="number"
                                    required={field !== 'discount_percent'}
                                    value={line[field]}
                                    onChange={(event) =>
                                        set(line.key, field, event.target.value)
                                    }
                                    {...limits}
                                />
                            </label>
                        ))}
                    </div>
                    <div className="flex items-center justify-between gap-2 sm:col-span-3">
                        <span className="text-sm">
                            <span className="block text-muted-foreground">
                                Importe
                            </span>
                            <strong>{amount.format(lineSubtotal(line))}</strong>
                        </span>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label={`Quitar el concepto ${index + 1}`}
                            onClick={() =>
                                onChange(
                                    lines.filter(({ key }) => key !== line.key),
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                    </div>
                    {Object.entries(errors)
                        .filter(([name]) => name.startsWith(`lines.${index}.`))
                        .map(([name, message]) => (
                            <p
                                key={name}
                                role="alert"
                                className="text-sm text-destructive sm:col-span-12"
                            >
                                {message}
                            </p>
                        ))}
                </fieldset>
            ))}
            {errors.lines && (
                <p role="alert" className="text-sm text-destructive">
                    {errors.lines}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="w-fit"
                    onClick={() =>
                        onChange([
                            ...lines,
                            newExpenseLine(
                                crypto.randomUUID(),
                                lines.at(-1)?.tax_rate,
                            ),
                        ])
                    }
                >
                    <Plus />
                    Añadir concepto
                </Button>
                {lines.some((line) => Number(line.unit_price) !== 0) && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        title="Si has copiado los precios con IVA incluido, los pasa a precio sin IVA"
                        onClick={() => onChange(withoutVat(lines))}
                    >
                        Descontar el IVA de los precios
                    </Button>
                )}
            </div>
        </div>
    );
}
