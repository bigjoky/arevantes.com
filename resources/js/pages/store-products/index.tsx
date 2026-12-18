import '@/../css/billing.css';
import { Head, Link, router } from '@inertiajs/react';
import { Package, Search } from 'lucide-react';
import { useState } from 'react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Input } from '@/components/ui/input';

type StoreProduct = {
    product_id: number;
    name: string;
    sku: string | null;
    image: string | null;
    published: boolean;
    stock: number | null;
    price: number | null;
    business_price: number | null;
    collections: number;
};

const filters: Record<string, string> = {
    published: 'Publicados',
    withdrawn: 'Retirados',
    all: 'Todos',
};
const money = (value: number | null) =>
    value === null
        ? '—'
        : value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });

export default function StoreProducts({
    products,
    counts,
    filter,
    search,
}: {
    products: StoreProduct[];
    counts: Record<string, number>;
    filter: string;
    search: string;
}) {
    const [query, setQuery] = useState(search);

    return (
        <>
            <Head title="Artículos de la tienda" />
            <PageShell>
                <PageHeader
                    title="Artículos de la tienda"
                    description="Artículos de Arevantes enlazados con Suministros Arevantes. Precios, colecciones, textos e imágenes se cambian en la ficha de cada artículo; para publicar uno nuevo, ábrelo en Productos."
                    secondaryNavigation={null}
                />
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <nav className="billing-tabs flex-1 !px-0">
                        {Object.entries(filters).map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/store/products?filter=${key}${search ? `&search=${encodeURIComponent(search)}` : ''}`}
                                aria-current={
                                    filter === key ? 'page' : undefined
                                }
                                preserveScroll
                            >
                                {label} ({counts[key] ?? 0})
                            </Link>
                        ))}
                    </nav>
                    <form
                        className="relative w-full sm:w-72"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get(
                                '/store/products',
                                { filter, search: query },
                                { preserveState: true, replace: true },
                            );
                        }}
                    >
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            aria-label="Buscar artículos"
                            placeholder="Nombre o referencia"
                            className="pl-9"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                        />
                    </form>
                </div>
                <div className="overflow-x-auto rounded-md border bg-card">
                    <table className="billing-table">
                        <thead>
                            <tr>
                                <th>Artículo</th>
                                <th>Estado</th>
                                <th className="amount">Stock web</th>
                                <th className="amount">Precio web</th>
                                <th className="amount">Precio empresa</th>
                                <th className="amount">Colecciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {products.map((product) => (
                                <tr key={product.product_id}>
                                    <td>
                                        <Link
                                            href={`/catalog/${product.product_id}`}
                                            className="flex items-center gap-3 hover:underline"
                                        >
                                            {product.image ? (
                                                <img
                                                    src={product.image}
                                                    alt=""
                                                    className="size-9 rounded object-cover"
                                                />
                                            ) : (
                                                <span className="flex size-9 items-center justify-center rounded bg-muted">
                                                    <Package className="size-4 text-muted-foreground" />
                                                </span>
                                            )}
                                            <span>
                                                {product.name}
                                                {product.sku && (
                                                    <small>{product.sku}</small>
                                                )}
                                            </span>
                                        </Link>
                                    </td>
                                    <td>
                                        <span
                                            className={`billing-state ${product.published ? 'billing-state-paid' : ''}`}
                                        >
                                            {product.published
                                                ? 'Publicado'
                                                : 'Retirado'}
                                        </span>
                                    </td>
                                    <td className="amount">
                                        {product.stock ?? '—'}
                                    </td>
                                    <td className="amount">
                                        {money(product.price)}
                                    </td>
                                    <td className="amount">
                                        {product.business_price === null
                                            ? 'Igual que el precio web'
                                            : money(product.business_price)}
                                    </td>
                                    <td className="amount">
                                        {product.collections}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {products.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <Package className="size-6" />
                            No hay artículos en esta vista.
                        </div>
                    )}
                </div>
            </PageShell>
        </>
    );
}
