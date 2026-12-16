import { router, useForm } from '@inertiajs/react';
import { money, Panel } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type ProductStore = {
    status: 'not_published' | 'published' | 'withdrawn';
    blockers: string[];
    web_stock: number | null;
    stock_synced_at: string | null;
    web_price: number | null;
    business_price?: number | null;
    collections?: number[];
    available_collections?: {
        id: number;
        name: string;
        group: string | null;
    }[];
    below_cost: boolean;
    published_at: string | null;
    withdrawn_at: string | null;
    panel_url: string | null;
};

const statusLabels: Record<ProductStore['status'], string> = {
    not_published: 'No publicado',
    published: 'Publicado',
    withdrawn: 'Retirado',
};

/**
 * Estado del artículo en la tienda Suministros Arevantes. Precio web, precio de
 * empresa y colecciones se gestionan aquí; textos e imágenes de la ficha web, en
 * el panel de la tienda. La referencia, el IVA y el stock siguen a este artículo.
 */
export default function ProductStorePanel({
    productId,
    store,
}: {
    productId: number;
    store: ProductStore;
}) {
    const url = `/catalog/products/${productId}/store-publication`;
    const published = store.status === 'published';

    return (
        <Panel title="Tienda online">
            <dl>
                <div>
                    <dt>Estado</dt>
                    <dd>{statusLabels[store.status]}</dd>
                </div>
                {store.status !== 'not_published' && (
                    <>
                        <div>
                            <dt>Stock web</dt>
                            <dd>{store.web_stock ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>Precio web sin IVA</dt>
                            <dd>
                                {store.web_price === null
                                    ? '—'
                                    : money(store.web_price)}
                            </dd>
                        </div>
                    </>
                )}
            </dl>
            {store.below_cost && (
                <p className="supply-note p-4" role="alert">
                    El precio web está por debajo del precio de compra.
                </p>
            )}
            {!published && store.blockers.length > 0 && (
                <ul className="supply-note list-disc px-8 py-4">
                    {store.blockers.map((blocker) => (
                        <li key={blocker}>{blocker}</li>
                    ))}
                </ul>
            )}
            <div className="flex flex-wrap gap-2 p-4">
                {published ? (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            router.delete(url, { preserveScroll: true })
                        }
                    >
                        Retirar de la tienda
                    </Button>
                ) : (
                    <Button
                        type="button"
                        disabled={store.blockers.length > 0}
                        onClick={() =>
                            router.post(url, {}, { preserveScroll: true })
                        }
                    >
                        Publicar en la tienda
                    </Button>
                )}
                {store.panel_url && (
                    <Button asChild variant="ghost">
                        <a href={store.panel_url}>Textos e imágenes web</a>
                    </Button>
                )}
            </div>
            {store.status !== 'not_published' && (
                <StorePricesForm productId={productId} store={store} />
            )}
        </Panel>
    );
}

function StorePricesForm({
    productId,
    store,
}: {
    productId: number;
    store: ProductStore;
}) {
    const form = useForm({
        base: store.web_price?.toFixed(2) ?? '',
        business: store.business_price?.toFixed(2) ?? '',
        collections: store.collections ?? [],
    });
    const collections = store.available_collections ?? [];
    const toggle = (id: number, checked: boolean) =>
        form.setData(
            'collections',
            checked
                ? [...form.data.collections, id]
                : form.data.collections.filter((item) => item !== id),
        );

    return (
        <form
            className="grid gap-4 border-t p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.put(`/catalog/products/${productId}/store-prices`, {
                    preserveScroll: true,
                });
            }}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="store-base-price">
                        Precio web sin IVA (€)
                    </Label>
                    <Input
                        id="store-base-price"
                        type="number"
                        inputMode="decimal"
                        step="0.01"
                        min="0.01"
                        required
                        value={form.data.base}
                        onChange={(event) =>
                            form.setData('base', event.target.value)
                        }
                    />
                    {form.errors.base && (
                        <p className="text-sm text-destructive">
                            {form.errors.base}
                        </p>
                    )}
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="store-business-price">
                        Precio de empresa sin IVA (€)
                    </Label>
                    <Input
                        id="store-business-price"
                        type="number"
                        inputMode="decimal"
                        step="0.01"
                        min="0.01"
                        placeholder="Igual que el precio web"
                        value={form.data.business}
                        onChange={(event) =>
                            form.setData('business', event.target.value)
                        }
                    />
                    {form.errors.business && (
                        <p className="text-sm text-destructive">
                            {form.errors.business}
                        </p>
                    )}
                </div>
            </div>
            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">
                    Colecciones
                </legend>
                {collections.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aún no hay colecciones en la tienda.
                    </p>
                ) : (
                    <div className="grid gap-2 sm:grid-cols-2">
                        {collections.map((collection) => (
                            <label
                                key={collection.id}
                                className="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    checked={form.data.collections.includes(
                                        collection.id,
                                    )}
                                    onCheckedChange={(value) =>
                                        toggle(collection.id, value === true)
                                    }
                                />
                                {collection.name}
                                {collection.group && (
                                    <span className="text-muted-foreground">
                                        · {collection.group}
                                    </span>
                                )}
                            </label>
                        ))}
                    </div>
                )}
            </fieldset>
            <div>
                <Button type="submit" disabled={form.processing}>
                    Guardar precios y colecciones
                </Button>
            </div>
        </form>
    );
}
