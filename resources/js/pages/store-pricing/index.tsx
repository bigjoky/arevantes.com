import '@/../css/billing.css';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Percent } from 'lucide-react';
import { useState } from 'react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    euros,
    marginSources,
    percent,
    priceWithMargin,
} from '@/lib/store-margins';

type Margins = {
    margin_retail: number | null;
    margin_business: number | null;
};

type Brand = Margins & { id: number; name: string; products: number };

type PriceRow = {
    mode: 'manual' | 'margin';
    margin: number | null;
    source: string | null;
    price: number | null;
};

type PricedProduct = {
    product_id: number;
    name: string;
    sku: string | null;
    brand: string | null;
    published: boolean;
    cost: number | null;
    retail: PriceRow;
    business: PriceRow;
};

export default function StorePricing({
    general,
    brands,
    products,
}: {
    general: Margins;
    brands: Brand[];
    products: PricedProduct[];
}) {
    const [selected, setSelected] = useState<number[]>([]);
    const [applying, setApplying] = useState(false);
    const all = products.length > 0 && selected.length === products.length;

    const apply = () =>
        router.post(
            '/store/pricing/apply',
            { products: selected },
            {
                preserveScroll: true,
                onStart: () => setApplying(true),
                onFinish: () => setApplying(false),
                onSuccess: () => setSelected([]),
            },
        );

    return (
        <>
            <Head title="Precios y márgenes" />
            <PageShell>
                <PageHeader
                    title="Precios y márgenes"
                    description="El precio de venta es el precio de compra sin IVA más el margen. Manda el margen del artículo, después el de su marca y después el general."
                    secondaryNavigation={null}
                />
                <section className="grid gap-4 rounded-md border bg-card p-4">
                    <div>
                        <h2 className="text-base font-semibold">
                            Margen general
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Particular es el cliente general. Empresa son los
                            instaladores con cuenta de empresa. Al guardar se
                            recalculan los artículos que siguen un margen.
                        </p>
                    </div>
                    <MarginForm
                        id="general"
                        url="/store/pricing/general"
                        margins={general}
                    />
                    <p className="text-sm text-muted-foreground">
                        Ejemplo: con un margen del 25 %, un artículo que compras
                        a 100 € se vende a 125 € sin IVA.
                    </p>
                </section>

                <section className="grid gap-3">
                    <div>
                        <h2 className="text-base font-semibold">
                            Margen por marca
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Déjalo vacío para usar el margen general.
                        </p>
                    </div>
                    {brands.length === 0 ? (
                        <p className="rounded-md border bg-card p-4 text-sm text-muted-foreground">
                            Todavía no hay marcas.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-md border bg-card">
                            {brands.map((brand) => (
                                <li
                                    key={brand.id}
                                    className="grid items-end gap-3 p-4 lg:grid-cols-[14rem_1fr]"
                                >
                                    <div className="lg:pb-2">
                                        <p className="font-medium">
                                            {brand.name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {brand.products === 1
                                                ? '1 artículo en la tienda'
                                                : `${brand.products} artículos en la tienda`}
                                        </p>
                                    </div>
                                    <MarginForm
                                        id={`brand-${brand.id}`}
                                        url={`/store/pricing/brands/${brand.id}`}
                                        margins={brand}
                                        fallback={general}
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="grid gap-3">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="text-base font-semibold">
                                Artículos de la tienda
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Los precios a mano no cambian solos. Selecciona
                                artículos para que sigan su margen; los packs
                                con precio a mano no se tocan.
                            </p>
                        </div>
                        <Button
                            type="button"
                            disabled={selected.length === 0 || applying}
                            onClick={apply}
                        >
                            <Percent className="size-4" />
                            Calcular con margen ({selected.length})
                        </Button>
                    </div>
                    <div className="overflow-x-auto rounded-md border bg-card">
                        <table className="billing-table">
                            <thead>
                                <tr>
                                    <th>
                                        <Checkbox
                                            aria-label="Seleccionar todos"
                                            checked={all}
                                            onCheckedChange={(value) =>
                                                setSelected(
                                                    value === true
                                                        ? products.map(
                                                              (product) =>
                                                                  product.product_id,
                                                          )
                                                        : [],
                                                )
                                            }
                                        />
                                    </th>
                                    <th>Artículo</th>
                                    <th className="amount">Compra sin IVA</th>
                                    <th className="amount">
                                        Particular sin IVA
                                    </th>
                                    <th className="amount">Empresa sin IVA</th>
                                </tr>
                            </thead>
                            <tbody>
                                {products.map((product) => (
                                    <tr key={product.product_id}>
                                        <td>
                                            <Checkbox
                                                aria-label={`Seleccionar ${product.name}`}
                                                checked={selected.includes(
                                                    product.product_id,
                                                )}
                                                onCheckedChange={(value) =>
                                                    setSelected(
                                                        value === true
                                                            ? [
                                                                  ...selected,
                                                                  product.product_id,
                                                              ]
                                                            : selected.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      product.product_id,
                                                              ),
                                                    )
                                                }
                                            />
                                        </td>
                                        <td>
                                            <Link
                                                href={`/catalog/${product.product_id}`}
                                                className="hover:underline"
                                            >
                                                {product.name}
                                                <small>
                                                    {[
                                                        product.sku,
                                                        product.brand,
                                                        product.published
                                                            ? null
                                                            : 'Retirado',
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </small>
                                            </Link>
                                        </td>
                                        <td className="amount">
                                            {product.cost === null ? (
                                                <span className="text-destructive">
                                                    Sin precio de compra
                                                </span>
                                            ) : (
                                                euros(product.cost)
                                            )}
                                        </td>
                                        <PriceCell
                                            cost={product.cost}
                                            row={product.retail}
                                        />
                                        <PriceCell
                                            cost={product.cost}
                                            row={product.business}
                                            retail={product.retail.price}
                                        />
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {products.length === 0 && (
                            <p className="py-14 text-center text-sm text-muted-foreground">
                                Todavía no hay artículos en la tienda.
                            </p>
                        )}
                    </div>
                </section>
            </PageShell>
        </>
    );
}

/** `retail` solo llega en la columna de empresa: sin precio propio, paga el de particular. */
function PriceCell({
    cost,
    row,
    retail,
}: {
    cost: number | null;
    row: PriceRow;
    retail?: number | null;
}) {
    if (row.price === null) {
        return (
            <td className="amount">
                {retail === undefined ? 'Sin precio' : 'Igual que particular'}
            </td>
        );
    }

    let detail = 'A mano';

    if (row.mode === 'margin') {
        detail =
            row.margin === null
                ? 'Sin margen: precio anterior'
                : cost === null
                  ? 'Sin coste: precio anterior'
                  : `${percent(row.margin)} ${marginSources[row.source ?? ''] ?? ''}`;
    } else if (cost !== null) {
        detail = `A mano · ${percent((row.price / cost - 1) * 100)}`;
    }

    return (
        <td className="amount">
            {euros(row.price)}
            <small>{detail}</small>
            {cost !== null && row.price < cost && (
                <small className="!text-destructive">
                    Por debajo del coste
                </small>
            )}
            {retail != null && row.price > retail && (
                <small className="!text-destructive">
                    Más caro que particular
                </small>
            )}
        </td>
    );
}

function MarginForm({
    id,
    url,
    margins,
    fallback,
}: {
    id: string;
    url: string;
    margins: Margins;
    fallback?: Margins;
}) {
    const form = useForm({
        margin_retail: margins.margin_retail?.toString() ?? '',
        margin_business: margins.margin_business?.toString() ?? '',
    });
    const fields = [
        ['margin_retail', 'Particular (%)'],
        ['margin_business', 'Empresa (%)'],
    ] as const;

    return (
        <form
            className="flex flex-wrap items-start gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.put(url, {
                    preserveScroll: true,
                    onSuccess: () => form.setDefaults(),
                });
            }}
        >
            {fields.map(([name, label]) => {
                const inherited = fallback?.[name];
                const example = priceWithMargin(100, form.data[name]);

                return (
                    <div key={name} className="grid w-40 gap-1.5">
                        <Label htmlFor={`${id}-${name}`}>{label}</Label>
                        <Input
                            id={`${id}-${name}`}
                            type="number"
                            inputMode="decimal"
                            step="0.01"
                            min="0"
                            max="1000"
                            placeholder={
                                inherited == null
                                    ? 'Sin margen'
                                    : `General: ${percent(inherited)}`
                            }
                            value={form.data[name]}
                            onChange={(event) =>
                                form.setData(name, event.target.value)
                            }
                        />
                        {form.errors[name] ? (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {form.errors[name]}
                            </p>
                        ) : (
                            example !== null && (
                                <p className="text-xs text-muted-foreground">
                                    100 € → {euros(example)}
                                </p>
                            )
                        )}
                    </div>
                );
            })}
            <Button
                type="submit"
                variant="outline"
                className="mt-5"
                disabled={form.processing || !form.isDirty}
            >
                Guardar
            </Button>
        </form>
    );
}
