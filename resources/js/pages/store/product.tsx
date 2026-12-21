import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { money } from '@/components/store/format';
import { ProductImage } from '@/components/store/product-image';
import { QuantityStepper } from '@/components/store/quantity-stepper';
import { StockBadge } from '@/components/store/stock-badge';
import StoreLayout from '@/layouts/store-layout';
import type { StoreFormat, StoreProduct, StoreShared } from '@/types/store';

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
    const formats: StoreFormat[] = product.formats?.length
        ? product.formats
        : [
              {
                  variant_id: product.variant_id,
                  label: 'Unidad',
                  units: 1,
                  sku: product.sku,
                  price_excl: product.price_excl,
                  price_incl: product.price_incl,
                  price: product.price,
                  stock: product.stock,
              },
          ];
    const form = useForm({ variant_id: formats[0].variant_id, quantity: 1 });
    const format =
        formats.find((item) => item.variant_id === form.data.variant_id) ??
        formats[0];
    const choose = (item: StoreFormat) => {
        form.setData({ variant_id: item.variant_id, quantity: 1 });
        form.clearErrors();
    };
    const business = store.customer_type === 'business';
    const add = () =>
        form.post(`${store.base}/carrito/lineas`, { preserveScroll: true });

    return (
        <StoreLayout store={store} title={product.name}>
            <div className="mx-auto flex max-w-[1200px] flex-col gap-5 px-4 pt-4 pb-12 sm:px-6 sm:pt-5">
                <nav
                    aria-label="Ruta"
                    className="flex flex-wrap gap-2 text-sm text-[#62778b]"
                >
                    <Link href={store.base || '/'} className="text-[#003c32]">
                        Catálogo
                    </Link>
                    <span aria-hidden="true">/</span>
                    <span className="text-[#092d30]">{product.name}</span>
                </nav>

                <div className="grid items-start gap-5 md:grid-cols-2 md:gap-8">
                    <div className="flex min-w-0 flex-col gap-3 md:sticky md:top-28">
                        <ProductImage
                            src={images[current] ?? null}
                            alt={product.name}
                            className="aspect-[4/3] w-full rounded-2xl md:aspect-square"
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

                    <div className="flex min-w-0 flex-col gap-5">
                        <div className="flex flex-col gap-1.5">
                            {product.brand_logo && (
                                <img
                                    src={product.brand_logo}
                                    alt={product.brand ?? ''}
                                    className="mb-1 h-12 max-w-[160px] self-start object-contain object-left"
                                />
                            )}
                            <span className="text-sm text-[#62778b]">
                                {product.brand
                                    ? `${product.brand} · Ref. ${format.sku ?? product.sku}`
                                    : `Ref. ${format.sku ?? product.sku}`}
                            </span>
                            <h1 className="m-0 text-[26px] leading-tight font-bold tracking-tight text-[#003c32] sm:text-[34px]">
                                {product.name}
                            </h1>
                        </div>

                        <div className="flex flex-col gap-4 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-5">
                            {formats.length > 1 && (
                                <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
                                    <legend className="mb-2 text-sm font-semibold text-[#092d30]">
                                        Formato
                                    </legend>
                                    <div className="flex flex-wrap gap-2">
                                        {formats.map((item) => (
                                            <button
                                                key={item.variant_id}
                                                type="button"
                                                aria-pressed={
                                                    item.variant_id ===
                                                    format.variant_id
                                                }
                                                onClick={() => choose(item)}
                                                className={`flex flex-col rounded-[10px] border-2 px-3 py-2 text-left text-sm ${item.variant_id === format.variant_id ? 'border-[#007e59] bg-[#eef7f2]' : 'border-[#e6ebe8] bg-white'}`}
                                            >
                                                <span className="font-semibold text-[#092d30]">
                                                    {item.label}
                                                </span>
                                                <span className="text-[#3f4f4a]">
                                                    {money(item.price ?? 0)}
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                </fieldset>
                            )}
                            <div className="flex flex-wrap items-baseline gap-3">
                                <span className="text-4xl font-bold text-[#003c32]">
                                    {money(format.price ?? 0)}
                                </span>
                                <span className="text-[15px] text-[#3f4f4a]">
                                    {business
                                        ? `sin IVA · ${money(format.price_incl ?? 0)} con IVA`
                                        : `IVA incluido · ${money(format.price_excl ?? 0)} sin IVA`}
                                </span>
                            </div>
                            {format.units > 1 && format.price !== null && (
                                <p className="m-0 text-sm text-[#62778b]">
                                    {`Sale a ${money(format.price / format.units)} por unidad`}
                                </p>
                            )}
                            <StockBadge stock={format.stock} />
                            {format.stock > 0 ? (
                                <>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <QuantityStepper
                                            value={form.data.quantity}
                                            max={format.stock}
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
                                            className="h-12 flex-[1_1_200px] rounded-[10px] bg-[#007e59] text-base font-semibold text-white hover:bg-[#006a4b] disabled:opacity-60"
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
                                    <p className="m-0 text-[13px] text-[#62778b]">
                                        Puedes comprar hasta lo que hay en
                                        almacén ahora mismo.
                                    </p>
                                </>
                            ) : (
                                <p className="m-0 text-[15px] text-[#3f4f4a]">
                                    {format.units > 1
                                        ? 'Ahora mismo no hay unidades suficientes para este formato. Prueba con otro.'
                                        : 'Ahora mismo no hay unidades disponibles.'}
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

                        <dl className="m-0 grid grid-cols-2 border-t border-[#e6ebe8] text-[15px]">
                            <dt className="border-b border-[#e6ebe8] py-2.5 text-[#62778b]">
                                Referencia
                            </dt>
                            <dd className="m-0 border-b border-[#e6ebe8] py-2.5">
                                {format.sku ?? product.sku}
                            </dd>
                            {product.brand && (
                                <>
                                    <dt className="border-b border-[#e6ebe8] py-2.5 text-[#62778b]">
                                        Marca
                                    </dt>
                                    <dd className="m-0 border-b border-[#e6ebe8] py-2.5">
                                        {product.brand}
                                    </dd>
                                </>
                            )}
                            {product.dimensions && (
                                <>
                                    <dt className="border-b border-[#e6ebe8] py-2.5 text-[#62778b]">
                                        Medidas
                                    </dt>
                                    <dd className="m-0 border-b border-[#e6ebe8] py-2.5">
                                        {[
                                            product.dimensions.length_cm,
                                            product.dimensions.width_cm,
                                            product.dimensions.height_cm,
                                        ]
                                            .map((value) =>
                                                value.toLocaleString('es-ES'),
                                            )
                                            .join(' × ')}{' '}
                                        cm
                                    </dd>
                                </>
                            )}
                            {product.weight_kg != null && (
                                <>
                                    <dt className="border-b border-[#e6ebe8] py-2.5 text-[#62778b]">
                                        Peso
                                    </dt>
                                    <dd className="m-0 border-b border-[#e6ebe8] py-2.5">
                                        {product.weight_kg.toLocaleString(
                                            'es-ES',
                                        )}{' '}
                                        kg
                                    </dd>
                                </>
                            )}
                            {product.unit && (
                                <>
                                    <dt className="border-b border-[#e6ebe8] py-2.5 text-[#62778b]">
                                        Unidad
                                    </dt>
                                    <dd className="m-0 border-b border-[#e6ebe8] py-2.5">
                                        {product.unit}
                                    </dd>
                                </>
                            )}
                            <dt className="border-b border-[#e6ebe8] py-2.5 text-[#62778b]">
                                IVA
                            </dt>
                            <dd className="m-0 border-b border-[#e6ebe8] py-2.5">
                                {product.tax_rate.toLocaleString('es-ES')} %
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </StoreLayout>
    );
}
