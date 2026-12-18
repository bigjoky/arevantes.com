import { useForm } from '@inertiajs/react';
import {
    DimensionInput,
    formatVolume,
    volumeOf,
} from '@/components/supply/product-physical';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type StorePack = {
    id: number | null;
    type: string;
    units: number | string;
    length_cm: number | string | null;
    width_cm: number | string | null;
    height_cm: number | string | null;
    weight_kg: number | string | null;
    web_price: number | string | null;
    is_active: boolean;
};

export type StoreFormats = {
    sold_individually: boolean;
    types: Record<string, string>;
    packs: (StorePack & { label: string; volume_m3: number | null })[];
};

const text = (value: number | string | null) =>
    value === null ? '' : String(value);

/**
 * Formatos de venta en la tienda: la unidad suelta y los packs. El stock se
 * cuenta en unidades; la web ofrece los packs completos que caben en él.
 */
export default function StoreFormatsForm({
    productId,
    formats,
    unitPrice,
}: {
    productId: number;
    formats: StoreFormats;
    unitPrice: number | null;
}) {
    const form = useForm<{ sold_individually: boolean; packs: StorePack[] }>({
        sold_individually: formats.sold_individually,
        packs: formats.packs.map((pack) => ({
            id: pack.id,
            type: pack.type,
            units: text(pack.units),
            length_cm: text(pack.length_cm),
            width_cm: text(pack.width_cm),
            height_cm: text(pack.height_cm),
            weight_kg: text(pack.weight_kg),
            web_price: text(pack.web_price),
            is_active: pack.is_active,
        })),
    });
    const types = Object.entries(formats.types);
    const errors = form.errors as Record<string, string | undefined>;
    const setPack = (
        index: number,
        key: keyof StorePack,
        value: string | boolean,
    ) =>
        form.setData(
            'packs',
            form.data.packs.map((pack, position) =>
                position === index ? { ...pack, [key]: value } : pack,
            ),
        );
    const updatePack = (index: number) => (name: string, value: string) =>
        setPack(index, name as keyof StorePack, value);

    return (
        <form
            className="grid gap-4 border-t p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.put(`/catalog/products/${productId}/store-formats`, {
                    preserveScroll: true,
                });
            }}
        >
            <h3 className="text-sm font-medium">Formatos de venta</h3>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={form.data.sold_individually}
                    onCheckedChange={(checked) =>
                        form.setData('sold_individually', checked === true)
                    }
                />
                Se vende por unidad suelta
            </label>
            {form.data.packs.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    Sin packs: en la tienda solo se vende por unidad.
                </p>
            )}
            {form.data.packs.map((pack, index) => {
                const units = Number(pack.units);
                const automatic =
                    unitPrice !== null && Number.isFinite(units) && units > 0
                        ? (unitPrice * units).toLocaleString('es-ES', {
                              style: 'currency',
                              currency: 'EUR',
                          })
                        : null;

                return (
                    <fieldset
                        key={pack.id ?? `new-${index}`}
                        className="grid gap-3 rounded-md border p-3"
                    >
                        <legend className="px-1 text-sm font-medium">
                            Pack {index + 1}
                        </legend>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor={`pack-${index}-type`}>
                                    Tipo
                                </Label>
                                <select
                                    id={`pack-${index}-type`}
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                    value={pack.type}
                                    onChange={(event) =>
                                        setPack(
                                            index,
                                            'type',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {types.map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`pack-${index}-units`}>
                                    Unidades por pack
                                </Label>
                                <Input
                                    id={`pack-${index}-units`}
                                    type="number"
                                    inputMode="numeric"
                                    step="1"
                                    min="2"
                                    required
                                    value={text(pack.units)}
                                    onChange={(event) =>
                                        setPack(
                                            index,
                                            'units',
                                            event.target.value,
                                        )
                                    }
                                />
                                {errors[`packs.${index}.units`] && (
                                    <p className="text-sm text-destructive">
                                        {errors[`packs.${index}.units`]}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`pack-${index}-price`}>
                                    Precio web del pack sin IVA (€)
                                </Label>
                                <Input
                                    id={`pack-${index}-price`}
                                    type="number"
                                    inputMode="decimal"
                                    step="0.01"
                                    min="0.01"
                                    placeholder={
                                        automatic
                                            ? `${automatic} (unidades × precio)`
                                            : 'Unidades × precio unitario'
                                    }
                                    value={text(pack.web_price)}
                                    onChange={(event) =>
                                        setPack(
                                            index,
                                            'web_price',
                                            event.target.value,
                                        )
                                    }
                                />
                                {errors[`packs.${index}.web_price`] && (
                                    <p className="text-sm text-destructive">
                                        {errors[`packs.${index}.web_price`]}
                                    </p>
                                )}
                            </div>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-4">
                            <DimensionInput
                                id={`pack-${index}-length_cm`}
                                name="length_cm"
                                label="Largo (cm)"
                                value={text(pack.length_cm)}
                                error={errors[`packs.${index}.length_cm`]}
                                onChange={updatePack(index)}
                            />
                            <DimensionInput
                                id={`pack-${index}-width_cm`}
                                name="width_cm"
                                label="Ancho (cm)"
                                value={text(pack.width_cm)}
                                error={errors[`packs.${index}.width_cm`]}
                                onChange={updatePack(index)}
                            />
                            <DimensionInput
                                id={`pack-${index}-height_cm`}
                                name="height_cm"
                                label="Alto (cm)"
                                value={text(pack.height_cm)}
                                error={errors[`packs.${index}.height_cm`]}
                                onChange={updatePack(index)}
                            />
                            <DimensionInput
                                id={`pack-${index}-weight_kg`}
                                name="weight_kg"
                                label="Peso (kg)"
                                step="0.001"
                                value={text(pack.weight_kg)}
                                error={errors[`packs.${index}.weight_kg`]}
                                onChange={updatePack(index)}
                            />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Volumen del pack:{' '}
                            {formatVolume(
                                volumeOf(
                                    pack.length_cm,
                                    pack.width_cm,
                                    pack.height_cm,
                                ),
                            )}
                        </p>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={pack.is_active}
                                    onCheckedChange={(checked) =>
                                        setPack(
                                            index,
                                            'is_active',
                                            checked === true,
                                        )
                                    }
                                />
                                A la venta en la tienda
                            </label>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    form.setData(
                                        'packs',
                                        form.data.packs.filter(
                                            (_, position) => position !== index,
                                        ),
                                    )
                                }
                            >
                                Quitar pack
                            </Button>
                        </div>
                    </fieldset>
                );
            })}
            {errors.packs && (
                <p className="text-sm text-destructive">{errors.packs}</p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        form.setData('packs', [
                            ...form.data.packs,
                            {
                                id: null,
                                type: types[0]?.[0] ?? 'box',
                                units: '',
                                length_cm: '',
                                width_cm: '',
                                height_cm: '',
                                weight_kg: '',
                                web_price: '',
                                is_active: true,
                            },
                        ])
                    }
                >
                    Añadir pack
                </Button>
                <Button type="submit" disabled={form.processing}>
                    Guardar formatos
                </Button>
            </div>
        </form>
    );
}
