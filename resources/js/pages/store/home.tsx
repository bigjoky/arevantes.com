import { Link, router } from '@inertiajs/react';
import { money, taxNote } from '@/components/store/format';
import { ProductImage } from '@/components/store/product-image';
import { StockBadge } from '@/components/store/stock-badge';
import StoreLayout from '@/layouts/store-layout';
import type { StoreProduct, StoreShared } from '@/types/store';

type Filters = {
    q: string;
    category: number | null;
    in_stock: boolean;
    sort: 'relevance' | 'price_asc' | 'price_desc';
};

export default function StoreHome({
    store,
    products,
    categories,
    filters,
}: {
    store: StoreShared;
    products: {
        data: StoreProduct[];
        current_page: number;
        last_page: number;
        total: number;
    };
    categories: { id: number; name: string }[];
    filters: Filters;
}) {
    const home = store.base || '/';
    const business = store.customer_type === 'business';
    const apply = (changes: Partial<Filters> & { page?: number }) => {
        const next = { ...filters, page: 1, ...changes };
        router.get(
            home,
            {
                q: next.q || undefined,
                category: next.category ?? undefined,
                in_stock: next.in_stock ? 1 : undefined,
                sort: next.sort === 'relevance' ? undefined : next.sort,
                page: next.page > 1 ? next.page : undefined,
            },
            { preserveScroll: true },
        );
    };
    const filtered = Boolean(filters.q || filters.category || filters.in_stock);

    return (
        <StoreLayout store={store} title="Catálogo" query={filters.q}>
            <section className="mx-auto flex max-w-[1200px] flex-col gap-2 px-4 pt-6 pb-1 sm:px-6 sm:pt-10 sm:pb-2">
                <h1 className="m-0 text-[26px] leading-tight font-bold tracking-tight text-balance text-[#003c32] sm:text-[34px] lg:text-[40px]">
                    Material para tus instalaciones, con el stock de nuestros
                    almacenes
                </h1>
                <p className="m-0 max-w-[720px] text-[15px] text-[#3f4f4a] sm:text-[17px]">
                    {business
                        ? 'Precios sin IVA y factura a nombre de tu empresa. Disponibilidad actualizada desde nuestros almacenes.'
                        : 'Precios con IVA incluido. Disponibilidad actualizada desde nuestros almacenes.'}
                </p>
            </section>

            <div className="mx-auto grid max-w-[1200px] items-start gap-4 px-4 py-4 sm:px-6 sm:py-6 lg:grid-cols-[240px_minmax(0,1fr)] lg:gap-6">
                <aside className="flex min-w-0 flex-col gap-3 lg:sticky lg:top-28 lg:gap-5 lg:rounded-[14px] lg:border lg:border-[#e6ebe8] lg:bg-white lg:p-5">
                    {categories.length > 0 && (
                        <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:-mx-6 sm:px-6 lg:mx-0 lg:flex-col lg:overflow-visible lg:px-0 lg:pb-0">
                            <h2 className="sr-only m-0 text-sm tracking-wider text-[#62778b] uppercase lg:not-sr-only">
                                Categorías
                            </h2>
                            <button
                                type="button"
                                onClick={() => apply({ category: null })}
                                className={`flex-none rounded-full border px-3.5 py-1.5 text-left text-sm whitespace-nowrap lg:rounded-none lg:border-0 lg:p-0 lg:text-[15px] lg:whitespace-normal ${filters.category === null ? 'border-[#007e59] bg-[#e0f2e6] font-semibold text-[#003c32] lg:bg-transparent' : 'border-[#d5ddd9] bg-white text-[#3f4f4a] lg:bg-transparent'}`}
                            >
                                Todo el catálogo
                            </button>
                            {categories.map((category) => (
                                <button
                                    key={category.id}
                                    type="button"
                                    onClick={() =>
                                        apply({ category: category.id })
                                    }
                                    className={`flex-none rounded-full border px-3.5 py-1.5 text-left text-sm whitespace-nowrap lg:rounded-none lg:border-0 lg:p-0 lg:text-[15px] lg:whitespace-normal ${filters.category === category.id ? 'border-[#007e59] bg-[#e0f2e6] font-semibold text-[#003c32] lg:bg-transparent' : 'border-[#d5ddd9] bg-white text-[#3f4f4a] lg:bg-transparent'}`}
                                >
                                    {category.name}
                                </button>
                            ))}
                        </div>
                    )}
                    <div className="flex items-center justify-between gap-3 lg:flex-col lg:items-stretch lg:gap-5">
                        <div className="flex flex-col gap-2.5">
                            <h2 className="sr-only m-0 text-sm tracking-wider text-[#62778b] uppercase lg:not-sr-only">
                                Disponibilidad
                            </h2>
                            <label className="flex items-center gap-2 text-[15px] whitespace-nowrap">
                                <input
                                    type="checkbox"
                                    checked={filters.in_stock}
                                    onChange={(event) =>
                                        apply({
                                            in_stock: event.target.checked,
                                        })
                                    }
                                    className="size-[18px] accent-[#007e59]"
                                />
                                Solo con stock
                            </label>
                        </div>
                        <div className="flex items-center gap-2 lg:flex-col lg:items-stretch lg:gap-2.5">
                            <label
                                htmlFor="store-sort"
                                className="sr-only m-0 text-sm text-[#62778b] sm:not-sr-only lg:tracking-wider lg:uppercase"
                            >
                                Ordenar
                            </label>
                            <select
                                id="store-sort"
                                value={filters.sort}
                                onChange={(event) =>
                                    apply({
                                        sort: event.target
                                            .value as Filters['sort'],
                                    })
                                }
                                className="h-11 rounded-[10px] border border-[#d5ddd9] bg-white px-2.5 text-[15px]"
                            >
                                <option value="relevance">Nombre</option>
                                <option value="price_asc">
                                    Precio ascendente
                                </option>
                                <option value="price_desc">
                                    Precio descendente
                                </option>
                            </select>
                        </div>
                    </div>
                </aside>

                <div className="flex min-w-0 flex-col gap-4">
                    <div className="flex flex-wrap items-baseline justify-between gap-2 text-sm text-[#3f4f4a] sm:text-[15px]">
                        <p className="m-0">
                            {products.total === 1
                                ? '1 artículo'
                                : `${products.total} artículos`}
                        </p>
                        <p className="m-0">
                            {business
                                ? 'Precios sin IVA (se añade en el pedido)'
                                : 'Precios con IVA incluido'}
                        </p>
                    </div>

                    {products.data.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 rounded-[14px] border border-[#e6ebe8] bg-white px-6 py-16 text-center">
                            <p className="m-0 text-lg font-semibold">
                                {filtered
                                    ? 'Ningún artículo coincide con la búsqueda'
                                    : 'Todavía no hay artículos publicados'}
                            </p>
                            {filtered && (
                                <Link
                                    href={home}
                                    className="font-medium text-[#003c32]"
                                >
                                    Ver todo el catálogo
                                </Link>
                            )}
                        </div>
                    ) : (
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fill,minmax(220px,1fr))] sm:gap-4">
                            {products.data.map((product) => (
                                <Link
                                    key={product.id}
                                    href={`${store.base}/productos/${product.id}`}
                                    className="flex flex-col overflow-hidden rounded-[14px] border border-[#e6ebe8] bg-white text-[#092d30] no-underline transition hover:border-[#003c32]"
                                >
                                    <ProductImage
                                        src={product.image}
                                        alt={product.name}
                                        className="aspect-square w-full"
                                    />
                                    <div className="flex flex-1 flex-col gap-1 px-3 pt-3 pb-3.5 sm:gap-1.5 sm:px-4 sm:pt-3.5 sm:pb-4">
                                        <span className="truncate text-xs text-[#62778b] sm:text-[13px]">
                                            {product.brand
                                                ? `${product.brand} · Ref. ${product.sku}`
                                                : `Ref. ${product.sku}`}
                                        </span>
                                        <span className="line-clamp-3 text-[15px] leading-snug font-semibold sm:text-base">
                                            {product.name}
                                        </span>
                                        <span className="mt-auto pt-1 text-lg font-bold text-[#003c32] sm:text-[22px]">
                                            {money(product.price ?? 0)}
                                        </span>
                                        <span className="text-[13px] text-[#3f4f4a]">
                                            {product.format &&
                                            product.format !== 'Unidad'
                                                ? `${product.format} · `
                                                : ''}
                                            {taxNote(store.customer_type)}
                                            {(product.formats?.length ?? 0) > 1
                                                ? ' · más formatos'
                                                : ''}
                                        </span>
                                        <StockBadge stock={product.stock} />
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}

                    {products.last_page > 1 && (
                        <nav
                            aria-label="Páginas"
                            className="flex items-center justify-center gap-3 pt-2"
                        >
                            <button
                                type="button"
                                disabled={products.current_page <= 1}
                                onClick={() =>
                                    apply({ page: products.current_page - 1 })
                                }
                                className="h-11 rounded-[10px] border border-[#d5ddd9] bg-white px-4 font-medium disabled:opacity-40"
                            >
                                Anterior
                            </button>
                            <span className="text-[15px] text-[#3f4f4a]">
                                Página {products.current_page} de{' '}
                                {products.last_page}
                            </span>
                            <button
                                type="button"
                                disabled={
                                    products.current_page >= products.last_page
                                }
                                onClick={() =>
                                    apply({ page: products.current_page + 1 })
                                }
                                className="h-11 rounded-[10px] border border-[#d5ddd9] bg-white px-4 font-medium disabled:opacity-40"
                            >
                                Siguiente
                            </button>
                        </nav>
                    )}
                </div>
            </div>
        </StoreLayout>
    );
}
