import { Link } from '@inertiajs/react';
import { money, orderStatus } from '@/components/store/format';
import StoreLayout from '@/layouts/store-layout';
import type { StoreShared } from '@/types/store';

type Document = { number: string; url: string } | null;
type Order = {
    reference: string;
    status: string;
    placed_at: string | null;
    lines: {
        description: string;
        option: string | null;
        quantity: number;
        total: number;
    }[];
    delivery: {
        description: string | null;
        pickup: boolean;
        address: string | null;
    };
    totals: { shipping: number; tax: number; total: number };
    invoice: Document;
    credit_note: Document;
    withdrawal: {
        available: boolean;
        submitted: { full: boolean; submitted_at: string }[];
    };
};

export default function StoreOrder({
    store,
    order,
}: {
    store: StoreShared;
    order: Order;
}) {
    const documents = [
        order.invoice && { ...order.invoice, label: 'Factura' },
        order.credit_note && {
            ...order.credit_note,
            label: 'Factura rectificativa',
        },
    ].filter(Boolean) as { number: string; url: string; label: string }[];

    return (
        <StoreLayout store={store} title={`Pedido ${order.reference}`}>
            <div className="mx-auto flex max-w-[900px] flex-col gap-6 px-6 pt-10 pb-14">
                <div className="flex flex-col gap-1">
                    <Link
                        href={`${store.base}/cuenta`}
                        className="text-sm text-[#00594a] underline"
                    >
                        Mi cuenta
                    </Link>
                    <h1 className="m-0 text-[26px] font-bold tracking-tight text-[#003c32] sm:text-[34px]">
                        Pedido {order.reference}
                    </h1>
                    <p className="m-0 text-[15px] text-[#3f4f4a]">
                        {order.placed_at} ·{' '}
                        {orderStatus[order.status] ?? 'En preparación'}
                    </p>
                </div>

                <section className="rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                    <h2 className="m-0 mb-3 text-[19px] font-semibold">
                        Artículos
                    </h2>
                    <ul className="m-0 flex list-none flex-col p-0 text-[15px]">
                        {order.lines.map((line, index) => (
                            <li
                                key={index}
                                className="flex justify-between gap-3 border-b border-[#e6ebe8] py-2.5"
                            >
                                <span>
                                    {line.quantity} × {line.description}
                                    {line.option && (
                                        <span className="ml-1 text-[13px] text-[#5d6f6b]">
                                            {line.option}
                                        </span>
                                    )}
                                </span>
                                <span className="font-medium">
                                    {money(line.total)}
                                </span>
                            </li>
                        ))}
                        <li className="flex justify-between gap-3 border-b border-[#e6ebe8] py-2.5">
                            <span>
                                {order.delivery.description ?? 'Entrega'}
                            </span>
                            <span className="font-medium">
                                {money(order.totals.shipping)}
                            </span>
                        </li>
                        <li className="flex justify-between gap-3 pt-3 text-[17px] font-semibold">
                            <span>Total</span>
                            <span>{money(order.totals.total)}</span>
                        </li>
                        <li className="text-right text-[13px] text-[#5d6f6b]">
                            {`IVA incluido: ${money(order.totals.tax)}`}
                        </li>
                    </ul>
                </section>

                <div className="grid gap-6 sm:grid-cols-2">
                    <section className="rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                        <h2 className="m-0 mb-3 text-[19px] font-semibold">
                            {order.delivery.pickup ? 'Recogida' : 'Envío'}
                        </h2>
                        <p className="m-0 text-[15px] text-[#3f4f4a]">
                            {order.delivery.address ??
                                order.delivery.description}
                        </p>
                    </section>
                    <section className="rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                        <h2 className="m-0 mb-3 text-[19px] font-semibold">
                            Documentos
                        </h2>
                        {documents.length === 0 ? (
                            <p className="m-0 text-[15px] text-[#3f4f4a]">
                                La factura aparecerá aquí en cuanto esté
                                emitida.
                            </p>
                        ) : (
                            <ul className="m-0 flex list-none flex-col gap-2 p-0 text-[15px]">
                                {documents.map((document) => (
                                    <li key={document.number}>
                                        <a
                                            href={document.url}
                                            className="font-medium text-[#00594a] underline"
                                        >
                                            {document.label} {document.number}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                {(order.withdrawal.available ||
                    order.withdrawal.submitted.length > 0) && (
                    <section className="flex flex-col items-start gap-3 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                        <h2 className="m-0 text-[19px] font-semibold">
                            Desistimiento
                        </h2>
                        {order.withdrawal.submitted.map((withdrawal) => (
                            <p
                                key={withdrawal.submitted_at}
                                className="m-0 text-[15px] text-[#3f4f4a]"
                            >
                                {withdrawal.full
                                    ? 'Desististe de todo el pedido el'
                                    : 'Desististe de parte del pedido el'}{' '}
                                {withdrawal.submitted_at}.
                            </p>
                        ))}
                        {order.withdrawal.available && (
                            <>
                                <p className="m-0 text-[15px] text-[#3f4f4a]">
                                    Tienes 14 días naturales desde que recibes
                                    el pedido, sin dar explicaciones.
                                </p>
                                <Link
                                    href={`${store.base}/desistir?pedido=${order.reference}`}
                                    className="flex h-12 items-center rounded-[10px] border border-[#003c32] bg-white px-6 font-semibold text-[#003c32] no-underline hover:bg-[#f1f8f5]"
                                >
                                    Desistir del contrato aquí
                                </Link>
                            </>
                        )}
                    </section>
                )}
            </div>
        </StoreLayout>
    );
}
