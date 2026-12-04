import { Head, Link, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Panel, money } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    writeOffPartyLabels,
    writeOffReasonLabels,
} from '@/lib/supply/write-offs';
import type { WriteOffOptions } from '@/lib/supply/write-offs';

type Product = {
    id: number;
    sku: string | null;
    name: string;
    cost_price: string | null;
    track_serials: boolean;
};
type Warehouse = { id: number; code: string; name: string; is_usable: boolean };

export default function WriteOffCreate({
    products,
    warehouses,
    installations,
    options,
}: {
    products: Product[];
    warehouses: Warehouse[];
    installations: {
        id: number;
        project_reference: string | null;
        site_name: string | null;
    }[];
    options: WriteOffOptions;
}) {
    const form = useForm<{
        product_id: string;
        origin_warehouse_id: string;
        quarantine_warehouse_id: string;
        installation_id: string;
        quantity: string;
        serials: string;
        reason: string;
        responsible_party: string;
        description: string;
        occurred_on: string;
        attachments: File[];
    }>({
        product_id: '',
        origin_warehouse_id: '',
        quarantine_warehouse_id: '',
        installation_id: '',
        quantity: '1',
        serials: '',
        reason: 'breakage',
        responsible_party: 'internal',
        description: '',
        occurred_on: new Date().toISOString().slice(0, 10),
        attachments: [],
    });
    const product = products.find((p) => String(p.id) === form.data.product_id);
    const origin = warehouses.find(
        (w) => String(w.id) === form.data.origin_warehouse_id,
    );
    const quarantines = warehouses.filter((w) => !w.is_usable);
    const estimated =
        product?.cost_price != null
            ? Number(product.cost_price) * Number(form.data.quantity || 0)
            : null;
    const errors = form.errors as Record<string, string>;

    return (
        <>
            <Head title="Registrar merma" />
            <PageShell className="supply-workspace">
                <PageHeader
                    title="Registrar merma"
                    description="Aparta el material dañado en cuarentena y documenta qué ha pasado. La baja definitiva se decide después."
                    secondaryActions={
                        <Button variant="outline" asChild>
                            <Link href="/inventory/write-offs">
                                Volver a mermas
                            </Link>
                        </Button>
                    }
                />
                {quarantines.length === 0 && (
                    <p className="supply-note">
                        No hay ningún almacén de cuarentena (no utilizable).
                        Crea uno en{' '}
                        <Link href="/inventory/warehouses">Almacenes</Link>{' '}
                        antes de registrar la merma.
                    </p>
                )}
                <Panel title="Qué se ha dañado">
                    <form
                        className="supply-filters"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post('/inventory/write-offs', {
                                forceFormData: true,
                            });
                        }}
                    >
                        <label>
                            Producto
                            <select
                                required
                                value={form.data.product_id}
                                onChange={(e) =>
                                    form.setData('product_id', e.target.value)
                                }
                            >
                                <option value="">Seleccionar</option>
                                {products.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                        {p.sku ? ` (${p.sku})` : ''}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.product_id} />
                        </label>
                        <label>
                            Almacén donde está
                            <select
                                required
                                value={form.data.origin_warehouse_id}
                                onChange={(e) =>
                                    form.setData(
                                        'origin_warehouse_id',
                                        e.target.value,
                                    )
                                }
                            >
                                <option value="">Seleccionar</option>
                                {warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {w.name}
                                        {w.is_usable ? '' : ' (cuarentena)'}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                message={form.errors.origin_warehouse_id}
                            />
                        </label>
                        {origin?.is_usable && (
                            <label>
                                Almacén de cuarentena
                                <select
                                    required
                                    value={form.data.quarantine_warehouse_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'quarantine_warehouse_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">Seleccionar</option>
                                    {quarantines.map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={
                                        form.errors.quarantine_warehouse_id
                                    }
                                />
                            </label>
                        )}
                        <label>
                            Cantidad
                            <Input
                                required
                                type="number"
                                step={product?.track_serials ? '1' : '0.001'}
                                min={product?.track_serials ? '1' : '0.001'}
                                value={form.data.quantity}
                                onChange={(e) =>
                                    form.setData('quantity', e.target.value)
                                }
                            />
                            <InputError message={form.errors.quantity} />
                        </label>
                        {product?.track_serials && (
                            <label>
                                Números de serie
                                <Input
                                    required
                                    value={form.data.serials}
                                    placeholder="Uno por unidad, separados por comas"
                                    onChange={(e) =>
                                        form.setData('serials', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.serials} />
                            </label>
                        )}
                        <label>
                            Fecha del suceso
                            <Input
                                required
                                type="date"
                                value={form.data.occurred_on}
                                onChange={(e) =>
                                    form.setData('occurred_on', e.target.value)
                                }
                            />
                            <InputError message={form.errors.occurred_on} />
                        </label>
                        <label>
                            Motivo
                            <select
                                value={form.data.reason}
                                onChange={(e) =>
                                    form.setData('reason', e.target.value)
                                }
                            >
                                {options.reasons.map((value) => (
                                    <option key={value} value={value}>
                                        {writeOffReasonLabels[value] ?? value}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.reason} />
                        </label>
                        <label>
                            Responsable
                            <select
                                value={form.data.responsible_party}
                                onChange={(e) =>
                                    form.setData(
                                        'responsible_party',
                                        e.target.value,
                                    )
                                }
                            >
                                {options.parties.map((value) => (
                                    <option key={value} value={value}>
                                        {writeOffPartyLabels[value] ?? value}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                message={form.errors.responsible_party}
                            />
                        </label>
                        <label>
                            Instalación (opcional)
                            <select
                                value={form.data.installation_id}
                                onChange={(e) =>
                                    form.setData(
                                        'installation_id',
                                        e.target.value,
                                    )
                                }
                            >
                                <option value="">Ninguna</option>
                                {installations.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.project_reference ??
                                            r.site_name ??
                                            r.id}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="w-full">
                            Qué ha pasado
                            <textarea
                                required
                                minLength={5}
                                rows={3}
                                className="rounded-md border bg-white p-2 text-sm text-foreground"
                                value={form.data.description}
                                placeholder="Ej.: placa caída al descargar la furgoneta; cristal roto."
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                            />
                            <InputError message={form.errors.description} />
                        </label>
                        <label className="w-full">
                            Fotos o parte del incidente
                            <Input
                                type="file"
                                multiple
                                accept="image/jpeg,image/png,image/webp,application/pdf"
                                onChange={(e) =>
                                    form.setData(
                                        'attachments',
                                        Array.from(e.target.files ?? []),
                                    )
                                }
                            />
                            <InputError
                                message={
                                    errors.attachments ??
                                    Object.entries(errors).find(([key]) =>
                                        key.startsWith('attachments.'),
                                    )?.[1]
                                }
                            />
                        </label>
                        <div className="w-full">
                            <InputError message={errors.lines} />
                            <p className="supply-note mb-4">
                                {estimated !== null
                                    ? `Valor estimado al coste del producto: ${money(estimated)}. `
                                    : 'El producto no tiene coste registrado; la merma quedará sin valorar. '}
                                Para dar de baja hará falta al menos una
                                evidencia.
                            </p>
                            <Button disabled={form.processing} type="submit">
                                Registrar y enviar a cuarentena
                            </Button>
                        </div>
                    </form>
                </Panel>
            </PageShell>
        </>
    );
}
