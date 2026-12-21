import { Link, useForm } from '@inertiajs/react';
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

/** Campo numérico de una medida; `name` es el campo del formulario. */
export function DimensionInput({
    id,
    name,
    label,
    value,
    error,
    step = '0.01',
    onChange,
}: {
    id: string;
    name: string;
    label: string;
    value: string;
    error?: string;
    step?: string;
    onChange: (name: string, value: string) => void;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name={name}
                type="number"
                inputMode="decimal"
                step={step}
                min="0"
                value={value}
                onChange={(event) => onChange(name, event.target.value)}
            />
            {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
    );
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
    const text = (value: number | null) =>
        value === null ? '' : String(value);
    const form = useForm({
        brand: physical.brand ?? '',
        length_cm: text(physical.length_cm),
        width_cm: text(physical.width_cm),
        height_cm: text(physical.height_cm),
        weight_kg: text(physical.weight_kg),
        package_length_cm: text(physical.package_length_cm),
        package_width_cm: text(physical.package_width_cm),
        package_height_cm: text(physical.package_height_cm),
        package_weight_kg: text(physical.package_weight_kg),
    });
    const update = (name: string, value: string) =>
        form.setData(name as DimensionField, value);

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
                <p className="text-sm text-muted-foreground">
                    Déjala vacía para quitarla de este artículo.{' '}
                    <Link href="/catalog/brands" className="underline">
                        Gestionar marcas
                    </Link>
                </p>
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
                    <DimensionInput
                        id="physical-length_cm"
                        value={form.data.length_cm}
                        error={form.errors.length_cm}
                        onChange={update}
                        name="length_cm"
                        label="Largo (cm)"
                    />
                    <DimensionInput
                        id="physical-width_cm"
                        value={form.data.width_cm}
                        error={form.errors.width_cm}
                        onChange={update}
                        name="width_cm"
                        label="Ancho (cm)"
                    />
                    <DimensionInput
                        id="physical-height_cm"
                        value={form.data.height_cm}
                        error={form.errors.height_cm}
                        onChange={update}
                        name="height_cm"
                        label="Alto (cm)"
                    />
                    <DimensionInput
                        id="physical-weight_kg"
                        value={form.data.weight_kg}
                        error={form.errors.weight_kg}
                        onChange={update}
                        name="weight_kg"
                        label="Peso (kg)"
                        step="0.001"
                    />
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
                    <DimensionInput
                        id="physical-package_length_cm"
                        value={form.data.package_length_cm}
                        error={form.errors.package_length_cm}
                        onChange={update}
                        name="package_length_cm"
                        label="Largo (cm)"
                    />
                    <DimensionInput
                        id="physical-package_width_cm"
                        value={form.data.package_width_cm}
                        error={form.errors.package_width_cm}
                        onChange={update}
                        name="package_width_cm"
                        label="Ancho (cm)"
                    />
                    <DimensionInput
                        id="physical-package_height_cm"
                        value={form.data.package_height_cm}
                        error={form.errors.package_height_cm}
                        onChange={update}
                        name="package_height_cm"
                        label="Alto (cm)"
                    />
                    <DimensionInput
                        id="physical-package_weight_kg"
                        value={form.data.package_weight_kg}
                        error={form.errors.package_weight_kg}
                        onChange={update}
                        name="package_weight_kg"
                        label="Peso (kg)"
                        step="0.001"
                    />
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
