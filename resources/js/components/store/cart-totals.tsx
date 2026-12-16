import { money } from '@/components/store/format';
import type { StoreCart, StoreShared } from '@/types/store';

export function CartTotals({
    cart,
    store,
}: {
    cart: StoreCart;
    store: StoreShared;
}) {
    return (
        <dl className="m-0 grid grid-cols-2 gap-y-2 text-[15px]">
            {(cart.discount_total ?? 0) > 0 && (
                <>
                    <dt className="text-[#3f4f4a]">Descuento aplicado</dt>
                    <dd className="m-0 text-right">
                        −{money(cart.discount_total ?? 0)}
                    </dd>
                </>
            )}
            <dt className="text-[#3f4f4a]">Base imponible</dt>
            <dd className="m-0 text-right">{money(cart.sub_total)}</dd>
            <dt className="text-[#3f4f4a]">IVA</dt>
            <dd className="m-0 text-right">{money(cart.tax_total)}</dd>
            <dt className="text-[#3f4f4a]">Envío o recogida</dt>
            <dd className="m-0 text-right">
                {cart.shipping_total === null
                    ? 'Se elige en el pedido'
                    : money(cart.shipping_total)}
            </dd>
            <dt className="border-t border-[#e6ebe8] pt-3 text-[17px] font-semibold">
                Total
            </dt>
            <dd className="m-0 border-t border-[#e6ebe8] pt-3 text-right text-2xl font-bold text-[#003c32]">
                {money(cart.total)}
            </dd>
            {store.customer_type === 'business' && (
                <dd className="col-span-2 m-0 text-[13px] text-[#62778b]">
                    El total incluye el IVA de la factura.
                </dd>
            )}
        </dl>
    );
}
