import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { money } from '@/components/store/format';
import { ProductImage } from '@/components/store/product-image';
import { QuantityStepper } from '@/components/store/quantity-stepper';
import { StockBadge } from '@/components/store/stock-badge';
import StoreLayout from '@/layouts/store-layout';
import type { StoreProduct, StoreShared } from '@/types/store';

export default function StoreProductPage({
    store,
    product,
}: {
    store: StoreShared;
    product: StoreProduct;
}) {
    const images = product.images?.length
        ? product.images
        : [product.image].filter((image): image is string => Boolean(image));
    const [current, setCurrent] = useState(0);
    const form = useForm({ variant_id: product.variant_id, quantity: 1 });
    const business = store.customer_type === 'business';
    const add = () =>
        form.post(`${store.base}/carrito/lineas`, { preserveScroll: true });

    return (
        <StoreLayout store={store} title={product.name}>
            <div className="mx-auto flex max-w-[1200px] flex-col gap-5 px-6 pt-5 pb-12">
                <nav
                    aria-label="Ruta"
                    className="flex flex-wrap gap-2 text-sm text-[#52625d]"
                >
                    <Link href={store.base || '/'} className="text-[#003c32]">
                        Catálogo
                    </Link>
                    <span aria-hidden="true">/</span>
                    <span className="text-[#14201d]">{product.name}</span>
                </nav>

                <div className="flex flex-wrap items-start gap-8">
                    <div className="flex min-w-0 flex-[1_1_420px] flex-col gap-3">
                        <ProductImage
                            src={images[current] ?? null}
                            alt={product.name}
                            className="aspect-square w-full rounded-2xl"
                        />
                        {images.length > 1 && (
                            <div className="flex flex-wrap gap-2">
                                {images.map((image, index) => (
                                    <button
                                        key={image}
                                        type="button"
                                        onClick={() => setCurrent(index)}
                                        aria-label={`Foto ${index + 1}`}
                                        aria-pressed={index === current}
                                        className={`size-16 overflow-hidden rounded-lg border-2 ${index === current ? 'border-[#003c32]' : 'border-transparent'}`}
                                    >
                                        <img
                                            src={image}
                                            alt=""
                                            className="size-full object-cover"
                                        />
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="flex min-w-0 flex-[1_1_420px] flex-col gap-5">
                        <div className="flex flex-col gap-1.5">
                            <span className="text-sm text-[#52625d]">
                                Ref. {product.sku}
                            </span>
                            <h1 className="m-0 text-[34px] leading-tight font-bold tracking-tight text-[#003c32]">
                                {product.name}
                            </h1>
                        </div>

                        <div className="flex flex-col gap-4 rounded-2xl border border-[#dde5e2] bg-white p-5">
                            <div className="flex flex-wrap items-baseline gap-3">
                                <span className="text-4xl font-bold text-[#003c32]">
                                    {money(product.price ?? 0)}
                                </span>
                                <span className="text-[15px] text-[#3f4f4a]">
                                    {business
                                        ? `sin IVA · ${money(product.price_incl ?? 0)} con IVA`
                                        : `IVA incluido · ${money(product.price_excl ?? 0)} sin IVA`}
                                </span>
                            </div>
                            <StockBadge stock={product.stock} />
                            {product.stock > 0 ? (
                                <>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <QuantityStepper
                                            value={form.data.quantity}
                                            max={product.stock}
                                            onChange={(quantity) =>
                                                form.setData(
                                                    'quantity',
                                                    quantity,
                                                )
                                            }
                                        />
                                        <button
                                            type="button"
                                            onClick={add}
                                            disabled={form.processing}
                                            className="h-12 flex-[1_1_200px] rounded-[10px] bg-[#003c32] text-base font-semibold text-white hover:bg-[#2d5c50] disabled:opacity-60"
                                        >
                                            Añadir al carrito
                                        </button>
                                    </div>
                                    {form.errors.quantity && (
                                        <p
                                            role="alert"
                                            className="m-0 text-sm font-medium text-[#a3261b]"
                                        >
                                            {form.errors.quantity}
                                        </p>
                                    )}
                                    <p className="m-0 text-[13px] text-[#52625d]">
                                        Puedes comprar hasta lo que hay en
                                        almacén ahora mismo.
                                    </p>
                                </>
                            ) : (
                                <p className="m-0 text-[15px] text-[#3f4f4a]">
                                    Ahora mismo no hay unidades disponibles.
                                </p>
                            )}
                        </div>

                        {product.description && (
                            <div className="flex flex-col gap-2.5">
                                <h2 className="m-0 text-lg font-semibold">
                                    Descripción
                                </h2>
                                <p className="m-0 text-base leading-relaxed whitespace-pre-line text-[#3f4f4a]">
                                    {product.description}
                                </p>
                            </div>
                        )}

                        <dl className="m-0 grid grid-cols-2 border-t border-[#dde5e2] text-[15px]">
                            <dt className="border-b border-[#dde5e2] py-2.5 text-[#52625d]">
                                Referencia
                            </dt>
                            <dd className="m-0 border-b border-[#dde5e2] py-2.5">
                                {product.sku}
                            </dd>
                            {product.unit && (
                                <>
                                    <dt className="border-b border-[#dde5e2] py-2.5 text-[#52625d]">
                                        Unidad
                                    </dt>
                                    <dd className="m-0 border-b border-[#dde5e2] py-2.5">
                                        {product.unit}
                                    </dd>
                                </>
                            )}
                            <dt className="border-b border-[#dde5e2] py-2.5 text-[#52625d]">
                                IVA
                            </dt>
                            <dd className="m-0 border-b border-[#dde5e2] py-2.5">
                                {product.tax_rate.toLocaleString('es-ES')} %
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </StoreLayout>
    );
}
