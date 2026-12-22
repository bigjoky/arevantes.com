import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import StoreFormatsForm from '@/components/supply/product-formats';
import type { StoreFormats } from '@/components/supply/product-formats';
import { money, Panel } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { shrinkPhoto } from '@/lib/shrink-photo';
import {
    euros,
    marginSources,
    percent,
    priceWithMargin,
} from '@/lib/store-margins';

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
    pricing?: {
        margins_visible: boolean;
        cost: number | null;
        retail: PriceRule;
        business: PriceRule;
    } | null;
};

type PriceMode = 'manual' | 'margin';

type PriceRule = {
    mode: PriceMode;
    margin: number | null;
    inherited: { margin: number; source: string } | null;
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
                <StorePricesForm
                    // Tras recalcular, el formulario parte de los precios nuevos.
                    key={`${store.web_price}-${store.business_price}`}
                    productId={productId}
                    store={store}
                />
            )}
            {store.formats && (
                <StoreFormatsForm
                    // Al guardar packs nuevos, el formulario se rehace con sus identificadores.
                    key={store.formats.packs.map((pack) => pack.id).join('-')}
                    productId={productId}
                    formats={store.formats}
                    unitPrice={store.web_price}
                    businessPrice={store.business_price ?? null}
                    cost={store.pricing?.cost ?? null}
                    marginsVisible={store.pricing?.margins_visible ?? false}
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
    const pricing = store.pricing;
    const form = useForm({
        base: store.web_price?.toFixed(2) ?? '',
        business: store.business_price?.toFixed(2) ?? '',
        retail_mode: pricing?.retail.mode ?? 'manual',
        business_mode: pricing?.business.mode ?? 'manual',
        margin_retail: pricing?.retail.margin?.toString() ?? '',
        margin_business: pricing?.business.margin?.toString() ?? '',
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
                <PriceField
                    id="retail"
                    title="Particular"
                    cost={pricing?.cost ?? null}
                    rule={pricing?.retail}
                    marginsVisible={pricing?.margins_visible ?? false}
                    current={store.web_price}
                    mode={form.data.retail_mode}
                    margin={form.data.margin_retail}
                    price={form.data.base}
                    required
                    errors={[
                        form.errors.base,
                        form.errors.retail_mode,
                        form.errors.margin_retail,
                    ]}
                    onMode={(value) => form.setData('retail_mode', value)}
                    onMargin={(value) => form.setData('margin_retail', value)}
                    onPrice={(value) => form.setData('base', value)}
                />
                <PriceField
                    id="business"
                    title="Empresa (instaladores)"
                    cost={pricing?.cost ?? null}
                    rule={pricing?.business}
                    marginsVisible={pricing?.margins_visible ?? false}
                    current={store.business_price ?? null}
                    mode={form.data.business_mode}
                    margin={form.data.margin_business}
                    price={form.data.business}
                    errors={[
                        form.errors.business,
                        form.errors.business_mode,
                        form.errors.margin_business,
                    ]}
                    onMode={(value) => form.setData('business_mode', value)}
                    onMargin={(value) => form.setData('margin_business', value)}
                    onPrice={(value) => form.setData('business', value)}
                />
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

/** Un precio de venta sin IVA: con margen sobre el precio de compra o puesto a mano. */
function PriceField({
    id,
    title,
    cost,
    rule,
    marginsVisible,
    current,
    mode,
    margin,
    price,
    required = false,
    errors,
    onMode,
    onMargin,
    onPrice,
}: {
    id: string;
    title: string;
    cost: number | null;
    rule?: PriceRule;
    marginsVisible: boolean;
    current: number | null;
    mode: PriceMode;
    margin: string;
    price: string;
    required?: boolean;
    errors: (string | undefined)[];
    onMode: (value: PriceMode) => void;
    onMargin: (value: string) => void;
    onPrice: (value: string) => void;
}) {
    const inherited = rule?.inherited ?? null;
    const applied = margin === '' ? (inherited?.margin ?? null) : margin;
    const result = priceWithMargin(cost, applied);
    const error = errors.find(Boolean);

    return (
        <fieldset className="grid content-start gap-3 rounded-md border p-3">
            <legend className="px-1 text-sm font-medium">{title}</legend>
            <div className="grid gap-1.5">
                <Label htmlFor={`store-${id}-mode`}>Cómo se calcula</Label>
                <select
                    id={`store-${id}-mode`}
                    className="h-9 rounded-md border bg-background px-3 text-sm"
                    value={mode}
                    onChange={(event) =>
                        onMode(event.target.value as PriceMode)
                    }
                >
                    <option value="margin">Margen sobre la compra</option>
                    <option value="manual">Precio a mano</option>
                </select>
            </div>
            {mode === 'manual' ? (
                <div className="grid gap-1.5">
                    <Label htmlFor={`store-${id}-price`}>
                        Precio sin IVA (€)
                    </Label>
                    <Input
                        id={`store-${id}-price`}
                        type="number"
                        inputMode="decimal"
                        step="0.01"
                        min="0.01"
                        required={required}
                        placeholder={
                            required ? undefined : 'Igual que particular'
                        }
                        value={price}
                        onChange={(event) => onPrice(event.target.value)}
                    />
                </div>
            ) : marginsVisible ? (
                <div className="grid gap-1.5">
                    <Label htmlFor={`store-${id}-margin`}>
                        Margen propio (%)
                    </Label>
                    <Input
                        id={`store-${id}-margin`}
                        type="number"
                        inputMode="decimal"
                        step="0.01"
                        min="0"
                        max="1000"
                        placeholder={
                            inherited
                                ? `${percent(inherited.margin)} ${marginSources[inherited.source] ?? ''}`
                                : 'Sin margen general ni de marca'
                        }
                        value={margin}
                        onChange={(event) => onMargin(event.target.value)}
                    />
                    <p className="text-sm text-muted-foreground">
                        {cost === null
                            ? 'El artículo no tiene precio de compra.'
                            : result === null
                              ? 'Escribe un margen para calcular el precio.'
                              : `${euros(cost)} de compra → ${euros(result)} sin IVA`}
                    </p>
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Se calcula con su margen: {euros(current)} sin IVA.
                </p>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </fieldset>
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
    const [preparing, setPreparing] = useState(false);
    const base = `/catalog/products/${productId}/store-images`;

    async function choosePhoto(file: File | null) {
        upload.clearErrors();
        upload.setData('image', null);

        if (!file) {
            return;
        }

        setPreparing(true);

        try {
            upload.setData('image', await shrinkPhoto(file));
        } catch {
            upload.setError(
                'image',
                'No se puede abrir esta foto. Usa un JPG, PNG o WebP.',
            );
        } finally {
            setPreparing(false);
        }
    }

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
                                    className="aspect-square w-full rounded bg-white object-contain"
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
                <p className="text-sm text-muted-foreground">
                    JPG, PNG o WebP. Al añadirla se comprime y se ajusta sola:
                    cuadrada, con el artículo entero y centrado sobre blanco.
                    Las fotos con fondo blanco quedan todas iguales.
                </p>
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
                        disabled={preparing}
                        className="max-w-xs"
                        onChange={(event) =>
                            choosePhoto(event.target.files?.[0] ?? null)
                        }
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={
                            !upload.data.image || preparing || upload.processing
                        }
                    >
                        {preparing || upload.processing
                            ? 'Preparando imagen…'
                            : 'Añadir imagen'}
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
