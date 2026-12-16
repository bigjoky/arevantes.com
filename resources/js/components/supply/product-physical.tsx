import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Panel } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type ProductPhysical = {
    brand: string | null;
    brands: string[];
    length_cm: number | null;
    width_cm: number | null;
    height_cm: number | null;
    weight_kg: number | null;
    package_length_cm: number | null;
    package_width_cm: number | null;
    package_height_cm: number | null;
    package_weight_kg: number | null;
    volume_m3: number | null;
    package_volume_m3: number | null;
};

type DimensionField = Exclude<
    keyof ProductPhysical,
    'brand' | 'brands' | 'volume_m3' | 'package_volume_m3'
>;

const decimal = (value: number, digits: number) =>
    value.toLocaleString('es-ES', { maximumFractionDigits: digits });

/** Volumen en m³ y en litros, o «—» si falta alguna medida. */
export function formatVolume(m3: number | null): string {
    if (m3 === null) {
        return '—';
    }

    return `${decimal(m3, 4)} m³ · ${decimal(m3 * 1000, 1)} l`;
}

/** Volumen a partir de tres medidas en centímetros. */
export function volumeOf(
    length: string | number | null,
    width: string | number | null,
    height: string | number | null,
): number | null {
    const values = [length, width, height].map((value) =>
        value === null || value === '' ? NaN : Number(value),
    );

    if (values.some((value) => !Number.isFinite(value) || value <= 0)) {
        return null;
    }

    return (values[0] * values[1] * values[2]) / 1_000_000;
}

function measures(
    length: number | null,
    width: number | null,
    height: number | null,
): string {
    if (length === null || width === null || height === null) {
        return '—';
    }

    return `${decimal(length, 2)} × ${decimal(width, 2)} × ${decimal(height, 2)} cm`;
}

function weight(value: number | null): string {
    return value === null ? '—' : `${decimal(value, 3)} kg`;
}

/** Marca y medidas del artículo y de su embalaje, con el volumen calculado. */
export default function ProductPhysicalPanel({
    productId,
    physical,
    editable,
}: {
    productId: number;
    physical: ProductPhysical;
    editable: boolean;
}) {
    const [editing, setEditing] = useState(false);

    return (
        <Panel
            title="Marca y medidas"
            action={
                editable && !editing ? (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setEditing(true)}
                    >
                        Editar
                    </Button>
                ) : undefined
            }
        >
            {editing ? (
                <PhysicalForm
                    productId={productId}
                    physical={physical}
                    onDone={() => setEditing(false)}
                />
            ) : (
                <dl>
                    <div>
                        <dt>Marca</dt>
                        <dd>{physical.brand ?? '—'}</dd>
                    </div>
                    <div>
                        <dt>Medidas del artículo</dt>
                        <dd>
                            {measures(
                                physical.length_cm,
                                physical.width_cm,
                                physical.height_cm,
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt>Volumen del artículo</dt>
                        <dd>{formatVolume(physical.volume_m3)}</dd>
                    </div>
                    <div>
                        <dt>Peso del artículo</dt>
                        <dd>{weight(physical.weight_kg)}</dd>
                    </div>
                    <div>
                        <dt>Medidas del embalaje</dt>
                        <dd>
                            {measures(
                                physical.package_length_cm,
                                physical.package_width_cm,
                                physical.package_height_cm,
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt>Volumen del embalaje</dt>
                        <dd>{formatVolume(physical.package_volume_m3)}</dd>
                    </div>
                    <div>
                        <dt>Peso con embalaje</dt>
                        <dd>{weight(physical.package_weight_kg)}</dd>
                    </div>
                </dl>
            )}
        </Panel>
    );
}

function PhysicalForm({
    productId,
    physical,
    onDone,
}: {
    productId: number;
    physical: ProductPhysical;
    onDone: () => void;
}) {
    const initial = (field: DimensionField) =>
        physical[field] === null ? '' : String(physical[field]);
    const form = useForm({
        brand: physical.brand ?? '',
        length_cm: initial('length_cm'),
        width_cm: initial('width_cm'),
        height_cm: initial('height_cm'),
        weight_kg: initial('weight_kg'),
        package_length_cm: initial('package_length_cm'),
        package_width_cm: initial('package_width_cm'),
        package_height_cm: initial('package_height_cm'),
        package_weight_kg: initial('package_weight_kg'),
    });
    const field = (name: DimensionField, label: string, step = '0.01') => (
        <div className="grid gap-1.5">
            <Label htmlFor={`physical-${name}`}>{label}</Label>
            <Input
                id={`physical-${name}`}
                type="number"
                inputMode="decimal"
                step={step}
                min="0"
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
            />
            {form.errors[name] && (
                <p className="text-sm text-destructive">{form.errors[name]}</p>
            )}
        </div>
    );

    return (
        <form
            className="grid gap-5 p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch(`/catalog/products/${productId}/physical`, {
                    preserveScroll: true,
                    onSuccess: onDone,
                });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="physical-brand">Marca</Label>
                <Input
                    id="physical-brand"
                    list="physical-brands"
                    maxLength={120}
                    placeholder="Escribe una marca nueva o elige una existente"
                    value={form.data.brand}
                    onChange={(event) =>
                        form.setData('brand', event.target.value)
                    }
                />
                <datalist id="physical-brands">
                    {physical.brands.map((brand) => (
                        <option key={brand} value={brand} />
                    ))}
                </datalist>
                {form.errors.brand && (
                    <p className="text-sm text-destructive">
                        {form.errors.brand}
                    </p>
                )}
            </div>
            <fieldset className="grid gap-3">
                <legend className="mb-1 text-sm font-medium">
                    Artículo sin embalar
                </legend>
                <div className="grid gap-3 sm:grid-cols-4">
                    {field('length_cm', 'Largo (cm)')}
                    {field('width_cm', 'Ancho (cm)')}
                    {field('height_cm', 'Alto (cm)')}
                    {field('weight_kg', 'Peso (kg)', '0.001')}
                </div>
                <p className="text-sm text-muted-foreground">
                    Volumen:{' '}
                    {formatVolume(
                        volumeOf(
                            form.data.length_cm,
                            form.data.width_cm,
                            form.data.height_cm,
                        ),
                    )}
                </p>
            </fieldset>
            <fieldset className="grid gap-3">
                <legend className="mb-1 text-sm font-medium">
                    Embalaje de una unidad
                </legend>
                <div className="grid gap-3 sm:grid-cols-4">
                    {field('package_length_cm', 'Largo (cm)')}
                    {field('package_width_cm', 'Ancho (cm)')}
                    {field('package_height_cm', 'Alto (cm)')}
                    {field('package_weight_kg', 'Peso (kg)', '0.001')}
                </div>
                <p className="text-sm text-muted-foreground">
                    Volumen:{' '}
                    {formatVolume(
                        volumeOf(
                            form.data.package_length_cm,
                            form.data.package_width_cm,
                            form.data.package_height_cm,
                        ),
                    )}
                </p>
            </fieldset>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={form.processing}>
                    Guardar marca y medidas
                </Button>
                <Button type="button" variant="ghost" onClick={onDone}>
                    Cancelar
                </Button>
            </div>
        </form>
    );
}
