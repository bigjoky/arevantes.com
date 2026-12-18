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
            <div className="mx-auto flex max-w-[1200px] flex-col gap-6 px-4 pt-6 pb-12 sm:px-6 sm:pt-8 sm:pb-14">
                <h1 className="m-0 text-[26px] font-bold tracking-tight text-[#003c32] sm:text-[34px]">
                    Carrito
                </h1>

                {cart.lines.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-2xl border border-[#e6ebe8] bg-white px-4 py-12 text-center sm:px-6 sm:py-16">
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
                    <div className="grid items-start gap-4 sm:gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                        <section className="flex min-w-0 flex-col rounded-2xl border border-[#e6ebe8] bg-white">
                            {errors.quantity && (
                                <p
                                    role="alert"
                                    className="m-0 border-b border-[#e6ebe8] px-4 py-3 text-sm font-medium text-[#a3261b] sm:px-6"
                                >
                                    {errors.quantity}
                                </p>
                            )}
                            {cart.lines.map((line) => (
                                <div
                                    key={line.id}
                                    className="grid grid-cols-[64px_minmax(0,1fr)] items-center gap-x-3 gap-y-3 border-b border-[#e6ebe8] px-4 py-4 last:border-b-0 sm:grid-cols-[80px_minmax(0,1fr)_auto_auto_auto] sm:gap-x-4 sm:px-6 sm:py-5"
                                >
                                    <ProductImage
                                        src={line.image}
                                        alt={line.name}
                                        className="size-16 rounded-[10px] sm:size-20"
                                    />
                                    <div className="flex min-w-0 flex-col gap-1">
                                        {line.product_id ? (
                                            <Link
                                                href={`${store.base}/productos/${line.product_id}`}
                                                className="font-semibold text-[#092d30]"
                                            >
                                                {line.name}
                                            </Link>
                                        ) : (
                                            <span className="font-semibold">
                                                {line.name}
                                            </span>
                                        )}
                                        <span className="text-sm text-[#62778b]">
                                            {line.format
                                                ? `${line.format} · `
                                                : ''}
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
                                    <div className="col-span-2 flex items-center gap-3 sm:contents">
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
                                        <span className="ml-auto text-right text-lg font-semibold tabular-nums sm:ml-0 sm:min-w-[90px]">
                                            {money(line.line_total)}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() => remove(line.id)}
                                            aria-label={`Quitar ${line.name}`}
                                            className="flex size-11 items-center justify-center rounded-[10px] text-[#62778b] hover:bg-[#eef3f1] hover:text-[#a3261b]"
                                        >
                                            <Trash2
                                                aria-hidden="true"
                                                className="size-5"
                                            />
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </section>

                        <aside className="flex flex-col gap-4 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6 lg:sticky lg:top-28">
                            <h2 className="m-0 text-[19px] font-semibold">
                                Resumen
                            </h2>
                            <CartTotals cart={cart} store={store} />
                            {cart.lines.every((line) => line.available) ? (
                                <Link
                                    href={`${store.base}/pedido`}
                                    className="flex h-[52px] items-center justify-center rounded-xl bg-[#007e59] text-[17px] font-semibold text-white no-underline hover:bg-[#006a4b]"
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
