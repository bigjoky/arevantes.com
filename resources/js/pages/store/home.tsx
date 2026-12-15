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
            <section className="mx-auto flex max-w-[1200px] flex-col gap-2.5 px-6 pt-10 pb-2">
                <h1 className="m-0 text-[40px] leading-tight font-bold tracking-tight text-[#003c32]">
                    Material para tus instalaciones, con el stock de nuestros
                    almacenes
                </h1>
                <p className="m-0 max-w-[720px] text-[17px] text-[#3f4f4a]">
                    {business
                        ? 'Precios sin IVA y factura a nombre de tu empresa. Disponibilidad actualizada desde nuestros almacenes.'
                        : 'Precios con IVA incluido. Disponibilidad actualizada desde nuestros almacenes.'}
                </p>
            </section>

            <div className="mx-auto flex max-w-[1200px] flex-wrap items-start gap-6 p-6">
                <aside className="flex max-w-[260px] min-w-[220px] flex-[1_1_220px] flex-col gap-5 rounded-[14px] border border-[#dde5e2] bg-white p-5 max-md:max-w-none">
                    {categories.length > 0 && (
                        <div className="flex flex-col gap-2">
                            <h2 className="m-0 text-sm tracking-wider text-[#52625d] uppercase">
                                Categorías
                            </h2>
                            <button
                                type="button"
                                onClick={() => apply({ category: null })}
                                className={`text-left ${filters.category === null ? 'font-semibold text-[#003c32]' : 'text-[#3f4f4a]'}`}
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
                                    className={`text-left ${filters.category === category.id ? 'font-semibold text-[#003c32]' : 'text-[#3f4f4a]'}`}
                                >
                                    {category.name}
                                </button>
                            ))}
                        </div>
                    )}
                    <div className="flex flex-col gap-2.5">
                        <h2 className="m-0 text-sm tracking-wider text-[#52625d] uppercase">
                            Disponibilidad
                        </h2>
                        <label className="flex items-center gap-2 text-[15px]">
                            <input
                                type="checkbox"
                                checked={filters.in_stock}
                                onChange={(event) =>
                                    apply({ in_stock: event.target.checked })
                                }
                                className="size-[18px] accent-[#003c32]"
                            />
                            Solo con stock
                        </label>
                    </div>
                    <div className="flex flex-col gap-2.5">
                        <label
                            htmlFor="store-sort"
                            className="m-0 text-sm tracking-wider text-[#52625d] uppercase"
                        >
                            Ordenar
                        </label>
                        <select
                            id="store-sort"
                            value={filters.sort}
                            onChange={(event) =>
                                apply({
                                    sort: event.target.value as Filters['sort'],
                                })
                            }
                            className="h-11 rounded-[10px] border border-[#c9d6d1] bg-white px-2.5 text-[15px]"
                        >
                            <option value="relevance">Nombre</option>
                            <option value="price_asc">Precio ascendente</option>
                            <option value="price_desc">
                                Precio descendente
                            </option>
                        </select>
                    </div>
                </aside>

                <div className="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
                    <div className="flex flex-wrap items-baseline justify-between gap-2 text-[15px] text-[#3f4f4a]">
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
                        <div className="flex flex-col items-center gap-3 rounded-[14px] border border-[#dde5e2] bg-white px-6 py-16 text-center">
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
                        <div className="grid grid-cols-[repeat(auto-fill,minmax(230px,1fr))] gap-4">
                            {products.data.map((product) => (
                                <Link
                                    key={product.id}
                                    href={`${store.base}/productos/${product.id}`}
                                    className="flex flex-col overflow-hidden rounded-[14px] border border-[#dde5e2] bg-white text-[#14201d] no-underline transition hover:border-[#003c32]"
                                >
                                    <ProductImage
                                        src={product.image}
                                        alt={product.name}
                                        className="aspect-[4/3] w-full"
                                    />
                                    <div className="flex flex-col gap-1.5 px-4 pt-3.5 pb-4">
                                        <span className="text-[13px] text-[#52625d]">
                                            Ref. {product.sku}
                                        </span>
                                        <span className="text-base leading-snug font-semibold">
                                            {product.name}
                                        </span>
                                        <span className="text-[22px] font-bold text-[#003c32]">
                                            {money(product.price ?? 0)}
                                        </span>
                                        <span className="text-[13px] text-[#3f4f4a]">
                                            {taxNote(store.customer_type)}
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
                                className="h-11 rounded-[10px] border border-[#c9d6d1] bg-white px-4 font-medium disabled:opacity-40"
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
                                className="h-11 rounded-[10px] border border-[#c9d6d1] bg-white px-4 font-medium disabled:opacity-40"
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
