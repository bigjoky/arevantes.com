import { router, useForm } from '@inertiajs/react';
import StoreFormatsForm from '@/components/supply/product-formats';
import type { StoreFormats } from '@/components/supply/product-formats';
import { money, Panel } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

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
    content?: {
        name: string;
        description: string;
        images: { id: number; url: string; primary: boolean }[];
    } | null;
    formats?: StoreFormats;
};

const statusLabels: Record<ProductStore['status'], string> = {
    not_published: 'No publicado',
    published: 'Publicado',
    withdrawn: 'Retirado',
};

/**
 * Estado del artículo en la tienda Suministros Arevantes: precios, colecciones,
 * textos e imágenes de la ficha web se gestionan aquí. La referencia, el IVA y el
 * stock siguen a este artículo.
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
                        <a href={store.panel_url}>
                            Ver en el panel de la tienda
                        </a>
                    </Button>
                )}
            </div>
            {store.status !== 'not_published' && (
                <StorePricesForm productId={productId} store={store} />
            )}
            {store.formats && (
                <StoreFormatsForm
                    // Al guardar packs nuevos, el formulario se rehace con sus identificadores.
                    key={store.formats.packs.map((pack) => pack.id).join('-')}
                    productId={productId}
                    formats={store.formats}
                    unitPrice={store.web_price}
                />
            )}
            {store.content && (
                <StoreContentForm
                    productId={productId}
                    content={store.content}
                />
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

function StoreContentForm({
    productId,
    content,
}: {
    productId: number;
    content: NonNullable<ProductStore['content']>;
}) {
    const form = useForm({
        name: content.name,
        description: content.description,
    });
    const upload = useForm<{ image: File | null }>({ image: null });
    const base = `/catalog/products/${productId}/store-images`;

    return (
        <div className="grid gap-4 border-t p-4">
            <form
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(`/catalog/products/${productId}/store-content`, {
                        preserveScroll: true,
                    });
                }}
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="store-web-name">Nombre en la web</Label>
                    <Input
                        id="store-web-name"
                        required
                        maxLength={255}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                    {form.errors.name && (
                        <p className="text-sm text-destructive">
                            {form.errors.name}
                        </p>
                    )}
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="store-web-description">
                        Descripción en la web
                    </Label>
                    <Textarea
                        id="store-web-description"
                        rows={4}
                        maxLength={5000}
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                    />
                    {form.errors.description && (
                        <p className="text-sm text-destructive">
                            {form.errors.description}
                        </p>
                    )}
                </div>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        Guardar textos web
                    </Button>
                </div>
            </form>
            <div className="grid gap-2">
                <p className="text-sm font-medium">Imágenes</p>
                {content.images.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Este artículo aún no tiene imágenes en la web.
                    </p>
                ) : (
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        {content.images.map((image) => (
                            <li
                                key={image.id}
                                className="grid gap-1.5 rounded-md border p-2"
                            >
                                <img
                                    src={image.url}
                                    alt=""
                                    className="aspect-square w-full rounded object-cover"
                                />
                                {image.primary ? (
                                    <span className="text-xs text-muted-foreground">
                                        Imagen principal
                                    </span>
                                ) : (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            router.post(
                                                `${base}/${image.id}/primary`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Hacer principal
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        router.delete(`${base}/${image.id}`, {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    Quitar
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
                <form
                    className="flex flex-wrap items-center gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        upload.post(base, {
                            preserveScroll: true,
                            forceFormData: true,
                            onSuccess: () => upload.reset(),
                        });
                    }}
                >
                    <Input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        aria-label="Imagen para la web"
                        className="max-w-xs"
                        onChange={(event) =>
                            upload.setData(
                                'image',
                                event.target.files?.[0] ?? null,
                            )
                        }
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={!upload.data.image || upload.processing}
                    >
                        Añadir imagen
                    </Button>
                    {upload.errors.image && (
                        <p className="w-full text-sm text-destructive">
                            {upload.errors.image}
                        </p>
                    )}
                </form>
            </div>
        </div>
    );
}
