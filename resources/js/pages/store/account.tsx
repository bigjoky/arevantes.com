import { Link, router } from '@inertiajs/react';
import { money, orderStatus } from '@/components/store/format';
import StoreLayout from '@/layouts/store-layout';
import type { CustomerType, StoreShared } from '@/types/store';

type Buyer = {
    customer_type: CustomerType;
    business_pending: boolean;
    name: string;
    company_name: string | null;
    tax_identifier: string | null;
    email: string;
    phone: string | null;
};

type Order = {
    reference: string | null;
    status: string;
    placed_at: string | null;
    total: number | null;
    invoice: { number: string; url: string } | null;
    credit_note: { number: string; url: string } | null;
};

export default function StoreAccount({
    store,
    buyer,
    orders,
}: {
    store: StoreShared;
    buyer: Buyer;
    orders: Order[];
}) {
    const rows: [string, string | null][] = [
        [
            'Tipo de cliente',
            buyer.customer_type === 'business'
                ? 'Empresa'
                : buyer.business_pending
                  ? 'Particular (cuenta de empresa en revisión)'
                  : 'Particular',
        ],
        ['Razón social', buyer.company_name],
        [
            buyer.customer_type === 'business'
                ? 'Persona de contacto'
                : 'Nombre',
            buyer.name,
        ],
        ['NIF', buyer.tax_identifier],
        ['Correo electrónico', buyer.email],
        ['Teléfono', buyer.phone],
    ];

    return (
        <StoreLayout store={store} title="Mi cuenta">
            <div className="mx-auto flex max-w-[900px] flex-col gap-6 px-6 pt-10 pb-14">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="m-0 text-[26px] font-bold tracking-tight text-[#003c32] sm:text-[34px]">
                        Mi cuenta
                    </h1>
                    <button
                        type="button"
                        onClick={() => router.post(`${store.base}/salir`)}
                        className="h-11 rounded-[10px] border border-[#d5ddd9] bg-white px-4 font-medium text-[#003c32] hover:border-[#003c32]"
                    >
                        Cerrar sesión
                    </button>
                </div>
                <section className="rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                    <h2 className="m-0 mb-3 text-[19px] font-semibold">
                        Tus datos
                    </h2>
                    <dl className="m-0 grid grid-cols-[minmax(0,1fr)_minmax(0,2fr)] text-[15px]">
                        {rows
                            .filter(([, value]) => value)
                            .map(([label, value]) => (
                                <div key={label} className="contents">
                                    <dt className="border-b border-[#e6ebe8] py-2.5 text-[#62778b]">
                                        {label}
                                    </dt>
                                    <dd className="m-0 border-b border-[#e6ebe8] py-2.5">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                    </dl>
                </section>
                <section className="rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                    <h2 className="m-0 mb-3 text-[19px] font-semibold">
                        Pedidos
                    </h2>
                    {orders.length === 0 ? (
                        <p className="m-0 text-[15px] text-[#3f4f4a]">
                            Todavía no tienes pedidos.
                        </p>
                    ) : (
                        <ul className="m-0 flex list-none flex-col p-0 text-[15px]">
                            {orders.map((order) => (
                                <li
                                    key={order.reference ?? order.placed_at}
                                    className="flex justify-between gap-3 border-b border-[#e6ebe8] py-2.5 last:border-b-0"
                                >
                                    <span>
                                        <Link
                                            href={`${store.base}/cuenta/pedidos/${order.reference}`}
                                            className="font-medium text-[#00594a] underline"
                                        >
                                            {order.reference}
                                        </Link>{' '}
                                        · {order.placed_at}
                                        <span className="ml-2 text-[13px] text-[#5d6f6b]">
                                            {orderStatus[order.status] ??
                                                'En preparación'}
                                        </span>
                                    </span>
                                    <span className="flex items-baseline gap-3">
                                        {order.invoice && (
                                            <a
                                                href={order.invoice.url}
                                                className="text-[13px] font-medium text-[#00594a] underline"
                                            >
                                                Factura {order.invoice.number}
                                            </a>
                                        )}
                                        {order.credit_note && (
                                            <a
                                                href={order.credit_note.url}
                                                className="text-[13px] font-medium text-[#00594a] underline"
                                            >
                                                Rectificativa{' '}
                                                {order.credit_note.number}
                                            </a>
                                        )}
                                        <span className="font-medium">
                                            {order.total === null
                                                ? ''
                                                : money(order.total)}
                                        </span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </StoreLayout>
    );
}
