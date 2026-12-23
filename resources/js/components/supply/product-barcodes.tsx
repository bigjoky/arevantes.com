import { router, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Empty, Panel } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type Barcode = { id: number; code: string; source: string };

const sources: Record<string, string> = {
    manufacturer: 'Fabricante',
    supplier: 'Proveedor',
    internal: 'Interno',
};

export default function ProductBarcodes({
    productId,
    barcodes,
    editable,
}: {
    productId: number;
    barcodes: Barcode[];
    editable: boolean;
}) {
    const form = useForm({ code: '', source: 'manufacturer' });
    const url = `/catalog/products/${productId}/barcodes`;

    return (
        <Panel title="Códigos de barras">
            {barcodes.length ? (
                <ul className="divide-y px-4">
                    {barcodes.map((barcode) => (
                        <li
                            key={barcode.id}
                            className="flex items-center justify-between gap-3 py-2 text-sm"
                        >
                            <span>
                                {barcode.code}{' '}
                                <span className="text-muted-foreground">
                                    {sources[barcode.source] ?? barcode.source}
                                </span>
                            </span>
                            {editable && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    aria-label={`Quitar el código ${barcode.code}`}
                                    onClick={() =>
                                        router.delete(`${url}/${barcode.id}`, {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    Quitar
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <Empty>Este producto no tiene códigos de barras.</Empty>
            )}
            {editable && (
                <form
                    className="grid gap-3 border-t p-4 text-sm"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(url, {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                        });
                    }}
                >
                    <label className="grid gap-1">
                        Código
                        <Input
                            required
                            maxLength={120}
                            value={form.data.code}
                            onChange={(event) =>
                                form.setData('code', event.target.value)
                            }
                        />
                    </label>
                    <label className="grid gap-1">
                        Origen
                        <select
                            className="h-9 rounded-md border bg-transparent px-3"
                            value={form.data.source}
                            onChange={(event) =>
                                form.setData('source', event.target.value)
                            }
                        >
                            {Object.entries(sources).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <InputError message={form.errors.code} />
                    <Button className="w-fit" disabled={form.processing}>
                        Añadir código
                    </Button>
                </form>
            )}
        </Panel>
    );
}
