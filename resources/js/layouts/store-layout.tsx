import { Head, Link, router } from '@inertiajs/react';
import { Search, ShoppingCart, User } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import type { StoreShared } from '@/types/store';

function deliveryBand(store: StoreShared): string | null {
    const parts: string[] = [];
    const { zones, pickups } = store.delivery;

    if (zones.includes('peninsula') && zones.includes('baleares')) {
        parts.push('Envíos a península y Baleares');
    } else if (zones.includes('peninsula')) {
        parts.push('Envíos a la península');
    } else if (zones.includes('baleares')) {
        parts.push('Envíos a Baleares');
    }

    if (pickups.length) {
        parts.push(`Recogida en almacén: ${pickups.join(', ')}`);
    }

    return parts.length ? parts.join(' · ') : null;
}

export default function StoreLayout({
    store,
    title,
    query = '',
    children,
}: {
    store: StoreShared;
    title: string;
    query?: string;
    children: ReactNode;
}) {
    const [search, setSearch] = useState(query);
    const band = deliveryBand(store);
    const home = store.base || '/';

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        router.get(home, search.trim() ? { q: search.trim() } : {});
    };

    return (
        <div className="min-h-screen bg-[#f5f7f6] font-sans text-[#14201d]">
            <Head title={`${title} · ${store.name}`} />
            {band && (
                <div className="bg-[#003c32] px-6 py-2.5 text-center text-sm text-[#e4f0eb]">
                    {band}
                </div>
            )}
            <header className="border-b border-[#dde5e2] bg-white">
                <div className="mx-auto flex max-w-[1200px] flex-wrap items-center gap-x-6 gap-y-4 px-6 py-4">
                    <Link
                        href={home}
                        className="flex items-center gap-2.5 text-[#003c32] no-underline"
                    >
                        <span
                            aria-hidden="true"
                            className="flex size-10 items-center justify-center rounded-[10px] bg-[#003c32] text-base font-bold text-[#d6f0e3]"
                        >
                            SA
                        </span>
                        <span className="flex flex-col leading-tight">
                            <span className="text-lg font-bold">
                                Suministros
                            </span>
                            <span className="text-sm text-[#2d5c50]">
                                Arevantes
                            </span>
                        </span>
                    </Link>
                    <form
                        role="search"
                        onSubmit={submitSearch}
                        className="flex h-11 min-w-[240px] flex-[1_1_280px] items-center gap-2 rounded-[10px] border border-[#c9d6d1] bg-white px-3 focus-within:border-[#003c32]"
                    >
                        <Search
                            aria-hidden="true"
                            className="size-[18px] text-[#52625d]"
                        />
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Busca por nombre o referencia"
                            aria-label="Buscar artículos"
                            className="h-full flex-1 bg-transparent text-[15px] outline-none"
                        />
                    </form>
                    {store.customer_type === 'business' && (
                        <span className="rounded-full bg-[#d6f0e3] px-3 py-1 text-sm font-semibold text-[#003c32]">
                            Cuenta de empresa · precios sin IVA
                        </span>
                    )}
                    <nav className="flex items-center gap-5 text-[15px] font-medium">
                        <Link
                            href={`${store.base}/${store.buyer ? 'cuenta' : 'entrar'}`}
                            className="flex items-center gap-1.5 text-[#003c32] no-underline hover:text-[#2d5c50]"
                        >
                            <User aria-hidden="true" className="size-[18px]" />
                            {store.buyer ? 'Mi cuenta' : 'Entrar'}
                        </Link>
                        <Link
                            href={`${store.base}/carrito`}
                            className="flex h-11 items-center gap-2 rounded-[10px] bg-[#003c32] px-4 text-white no-underline hover:bg-[#2d5c50]"
                        >
                            <ShoppingCart
                                aria-hidden="true"
                                className="size-[18px]"
                            />
                            Carrito · {store.cart_count}
                        </Link>
                    </nav>
                </div>
            </header>
            <main>{children}</main>
            <footer className="mt-6 border-t border-[#dde5e2] bg-white">
                <div className="mx-auto flex max-w-[1200px] flex-wrap gap-x-8 gap-y-3 px-6 py-6 text-sm text-[#3f4f4a]">
                    <span>Suministros Arevantes · AREVANTES, S.L.</span>
                    <a href="/aviso-legal" className="text-[#003c32]">
                        Aviso legal
                    </a>
                    <a href="/privacidad" className="text-[#003c32]">
                        Privacidad
                    </a>
                    <a href="/cookies" className="text-[#003c32]">
                        Cookies
                    </a>
                </div>
            </footer>
        </div>
    );
}
