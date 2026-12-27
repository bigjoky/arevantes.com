import { Head, Link, router } from '@inertiajs/react';
import { Search, ShoppingCart, User } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import BrandLogo from '@/components/brand-logo';
import { PublicSiteFooter } from '@/components/public/site-footer';
import type { StoreShared } from '@/types/store';
import '../../css/public-site.css';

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

    const account = `${store.base}/${store.buyer ? 'cuenta' : 'entrar'}`;
    const accountLabel = store.buyer ? 'Mi cuenta' : 'Entrar';

    return (
        <div className="flex min-h-dvh flex-col bg-[#fafaf7] font-sans text-[#092d30] scheme-light">
            <Head title={`${title} · ${store.name}`} />
            {band && (
                <div className="bg-[#003c32] px-4 py-2 text-center text-[13px] text-[#e4f0eb] sm:px-6 sm:text-sm">
                    {band}
                </div>
            )}
            <header className="sticky top-0 z-30 border-b border-[#e6ebe8] bg-white/95 backdrop-blur supports-[backdrop-filter]:bg-white/85">
                <div className="mx-auto grid max-w-[1200px] grid-cols-[1fr_auto] items-center gap-x-4 gap-y-3 px-4 py-3 sm:px-6 lg:grid-cols-[auto_1fr_auto] lg:gap-x-6 lg:py-4">
                    <Link
                        href={home}
                        aria-label={`${store.name}: catálogo`}
                        className="flex min-w-0 flex-col items-start gap-1 no-underline sm:flex-row sm:items-center sm:gap-3"
                    >
                        <BrandLogo
                            surface="light"
                            className="h-5 w-auto sm:h-7"
                        />
                        <span className="text-[11px] leading-none font-semibold tracking-[0.12em] text-[#007e59] uppercase sm:border-l sm:border-[#e6ebe8] sm:py-1 sm:pl-3 sm:text-sm sm:tracking-[0.08em]">
                            Suministros
                        </span>
                    </Link>
                    <nav className="flex items-center gap-2 justify-self-end text-[15px] font-medium sm:gap-3 lg:order-last lg:gap-4">
                        {store.customer_type === 'business' && (
                            <span className="hidden rounded-full bg-[#e0f2e6] px-3 py-1 text-sm font-semibold text-[#003c32] lg:inline">
                                Cuenta de empresa · precios sin IVA
                            </span>
                        )}
                        <Link
                            href={account}
                            aria-label={accountLabel}
                            className="flex size-11 items-center justify-center gap-1.5 rounded-[10px] text-[#003c32] no-underline hover:bg-[#f1f8f5] sm:w-auto sm:px-3"
                        >
                            <User aria-hidden="true" className="size-5" />
                            <span className="hidden sm:inline">
                                {accountLabel}
                            </span>
                        </Link>
                        <Link
                            href={`${store.base}/carrito`}
                            aria-label={`Carrito, ${store.cart_count} artículos`}
                            className="relative flex h-11 items-center gap-2 rounded-[10px] bg-[#007e59] px-3 text-white no-underline hover:bg-[#006a4b] sm:px-4"
                        >
                            <ShoppingCart
                                aria-hidden="true"
                                className="size-5"
                            />
                            <span className="hidden sm:inline">Carrito</span>
                            <span className="min-w-5 rounded-full bg-white/20 px-1.5 text-center text-sm tabular-nums">
                                {store.cart_count}
                            </span>
                        </Link>
                    </nav>
                    <form
                        role="search"
                        onSubmit={submitSearch}
                        className="col-span-2 flex h-11 items-center gap-2 rounded-[10px] border border-[#d5ddd9] bg-white px-3 focus-within:border-[#007e59] focus-within:ring-2 focus-within:ring-[#007e59]/15 lg:col-span-1"
                    >
                        <Search
                            aria-hidden="true"
                            className="size-[18px] flex-none text-[#62778b]"
                        />
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Busca por nombre o referencia"
                            aria-label="Buscar artículos"
                            className="h-full min-w-0 flex-1 bg-transparent text-base outline-none sm:text-[15px]"
                        />
                    </form>
                    {store.customer_type === 'business' && (
                        <span className="col-span-2 justify-self-start rounded-full bg-[#e0f2e6] px-3 py-1 text-[13px] font-semibold text-[#003c32] lg:hidden">
                            Cuenta de empresa · precios sin IVA
                        </span>
                    )}
                </div>
            </header>
            <main className="flex-1">{children}</main>
            <div className="av-site av-footer-host">
                <PublicSiteFooter
                    lightOnly
                    siteUrl={store.site_url}
                    extraLegalLinks={[
                        ...(store.legal.terms
                            ? [
                                  {
                                      href: `${store.base}/condiciones`,
                                      label: 'Condiciones de venta',
                                  },
                              ]
                            : []),
                        ...(store.legal.withdrawal
                            ? [
                                  {
                                      href: `${store.base}/desistimiento`,
                                      label: 'Desistimiento',
                                  },
                              ]
                            : []),
                        {
                            href: `${store.base}/desistir`,
                            label: 'Desistir del contrato aquí',
                        },
                    ]}
                />
            </div>
        </div>
    );
}
