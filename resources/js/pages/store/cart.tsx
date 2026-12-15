import { Link, router, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { CartTotals } from '@/components/store/cart-totals';
import { money, taxNote } from '@/components/store/format';
import { ProductImage } from '@/components/store/product-image';
import { QuantityStepper } from '@/components/store/quantity-stepper';
import StoreLayout from '@/layouts/store-layout';
import type { StoreCart, StoreShared } from '@/types/store';

export default function StoreCartPage({
    store,
    cart,
}: {
    store: StoreShared;
    cart: StoreCart;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const update = (line: number, quantity: number) =>
        router.patch(
            `${store.base}/carrito/lineas/${line}`,
            { quantity },
            { preserveScroll: true },
        );
    const remove = (line: number) =>
        router.delete(`${store.base}/carrito/lineas/${line}`, {
            preserveScroll: true,
        });

    return (
        <StoreLayout store={store} title="Carrito">
            <div className="mx-auto flex max-w-[1200px] flex-col gap-6 px-6 pt-8 pb-14">
                <h1 className="m-0 text-[34px] font-bold tracking-tight text-[#003c32]">
                    Carrito
                </h1>

                {cart.lines.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-2xl border border-[#dde5e2] bg-white px-6 py-16 text-center">
                        <p className="m-0 text-lg font-semibold">
                            Tu carrito está vacío
                        </p>
                        <Link
                            href={store.base || '/'}
                            className="font-medium text-[#003c32]"
                        >
                            Ver el catálogo
                        </Link>
                    </div>
                ) : (
                    <div className="flex flex-wrap items-start gap-6">
                        <section className="flex min-w-0 flex-[999_1_560px] flex-col rounded-2xl border border-[#dde5e2] bg-white">
                            {errors.quantity && (
                                <p
                                    role="alert"
                                    className="m-0 border-b border-[#dde5e2] px-6 py-3 text-sm font-medium text-[#a3261b]"
                                >
                                    {errors.quantity}
                                </p>
                            )}
                            {cart.lines.map((line) => (
                                <div
                                    key={line.id}
                                    className="flex flex-wrap items-center gap-4 border-b border-[#dde5e2] px-6 py-5 last:border-b-0"
                                >
                                    <ProductImage
                                        src={line.image}
                                        alt={line.name}
                                        className="size-20 flex-none rounded-[10px]"
                                    />
                                    <div className="flex min-w-[180px] flex-1 flex-col gap-1">
                                        {line.product_id ? (
                                            <Link
                                                href={`${store.base}/productos/${line.product_id}`}
                                                className="font-semibold text-[#14201d]"
                                            >
                                                {line.name}
                                            </Link>
                                        ) : (
                                            <span className="font-semibold">
                                                {line.name}
                                            </span>
                                        )}
                                        <span className="text-sm text-[#52625d]">
                                            Ref. {line.sku} ·{' '}
                                            {money(line.unit_price)}{' '}
                                            {taxNote(store.customer_type)}
                                        </span>
                                        {!line.available && (
                                            <span className="text-sm font-medium text-[#a3261b]">
                                                Este artículo ya no está a la
                                                venta: quítalo para continuar.
                                            </span>
                                        )}
                                    </div>
                                    <QuantityStepper
                                        value={line.quantity}
                                        max={Math.max(
                                            line.stock,
                                            line.quantity,
                                        )}
                                        disabled={!line.available}
                                        onChange={(quantity) =>
                                            update(line.id, quantity)
                                        }
                                    />
                                    <span className="min-w-[90px] text-right text-lg font-semibold">
                                        {money(line.line_total)}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => remove(line.id)}
                                        aria-label={`Quitar ${line.name}`}
                                        className="flex size-11 items-center justify-center rounded-[10px] text-[#52625d] hover:bg-[#eef3f1] hover:text-[#a3261b]"
                                    >
                                        <Trash2
                                            aria-hidden="true"
                                            className="size-5"
                                        />
                                    </button>
                                </div>
                            ))}
                        </section>

                        <aside className="flex flex-[1_1_320px] flex-col gap-4 rounded-2xl border border-[#dde5e2] bg-white p-6">
                            <h2 className="m-0 text-[19px] font-semibold">
                                Resumen
                            </h2>
                            <CartTotals cart={cart} store={store} />
                            {cart.lines.every((line) => line.available) ? (
                                <Link
                                    href={`${store.base}/pedido`}
                                    className="flex h-[52px] items-center justify-center rounded-xl bg-[#003c32] text-[17px] font-semibold text-white no-underline hover:bg-[#2d5c50]"
                                >
                                    Finalizar pedido
                                </Link>
                            ) : (
                                <p className="m-0 text-sm text-[#a3261b]">
                                    Quita los artículos que ya no están a la
                                    venta para continuar.
                                </p>
                            )}
                            <Link
                                href={store.base || '/'}
                                className="text-center font-medium text-[#003c32]"
                            >
                                Seguir comprando
                            </Link>
                        </aside>
                    </div>
                )}
            </div>
        </StoreLayout>
    );
}
