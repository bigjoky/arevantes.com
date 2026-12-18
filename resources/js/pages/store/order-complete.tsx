import { Link } from '@inertiajs/react';
import { CheckCircle2, Clock, XCircle } from 'lucide-react';
import { money } from '@/components/store/format';
import StoreLayout from '@/layouts/store-layout';
import type { StoreShared } from '@/types/store';

type CompletedOrder = {
    reference: string | null;
    status: 'paid' | 'pending' | 'failed';
    email: string | null;
    total: number;
    delivery: string | null;
    lines: { description: string; quantity: number; total: number }[];
};

export default function StoreOrderComplete({
    store,
    order,
}: {
    store: StoreShared;
    order: CompletedOrder;
}) {
    return (
        <StoreLayout store={store} title="Pedido">
            <div className="mx-auto flex max-w-[680px] flex-col gap-6 px-6 pt-10 pb-14">
                <section className="flex flex-col items-start gap-3 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                    {order.status === 'paid' && (
                        <>
                            <CheckCircle2
                                aria-hidden="true"
                                className="size-9 text-[#1d5a2e]"
                            />
                            <h1 className="m-0 text-[28px] font-bold tracking-tight text-[#003c32]">
                                Pedido confirmado
                            </h1>
                            <p className="m-0 text-[15px] text-[#3f4f4a]">
                                Hemos recibido el pago del pedido{' '}
                                <strong>{order.reference}</strong>. Prepararemos
                                el envío o la recogida y te avisaremos
                                {order.email ? ` en ${order.email}` : ''}.
                            </p>
                        </>
                    )}
                    {order.status === 'pending' && (
                        <>
                            <Clock
                                aria-hidden="true"
                                className="size-9 text-[#7a4a00]"
                            />
                            <h1 className="m-0 text-[28px] font-bold tracking-tight text-[#003c32]">
                                Estamos comprobando el pago
                            </h1>
                            <p className="m-0 text-[15px] text-[#3f4f4a]">
                                El banco todavía no nos ha confirmado el pago
                                del pedido <strong>{order.reference}</strong>.
                                Recarga esta página en un momento.
                            </p>
                        </>
                    )}
                    {order.status === 'failed' && (
                        <>
                            <XCircle
                                aria-hidden="true"
                                className="size-9 text-[#a3261b]"
                            />
                            <h1 className="m-0 text-[28px] font-bold tracking-tight text-[#003c32]">
                                El pago no se ha completado
                            </h1>
                            <p className="m-0 text-[15px] text-[#3f4f4a]">
                                No se ha cobrado nada. Puedes volver al pedido e
                                intentarlo de nuevo.
                            </p>
                            <Link
                                href={`${store.base}/pedido`}
                                className="font-medium text-[#003c32]"
                            >
                                Volver al pedido
                            </Link>
                        </>
                    )}
                </section>
                <section className="flex flex-col gap-3 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                    <h2 className="m-0 text-[19px] font-semibold">Resumen</h2>
                    <ul className="m-0 flex list-none flex-col gap-2 p-0 text-[15px]">
                        {order.lines.map((line, index) => (
                            <li
                                key={index}
                                className="flex justify-between gap-3"
                            >
                                <span>
                                    {line.quantity} × {line.description}
                                </span>
                                <span className="font-medium">
                                    {money(line.total)}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {order.delivery && (
                        <p className="m-0 text-[15px] text-[#3f4f4a]">
                            Entrega: {order.delivery}
                        </p>
                    )}
                    <p className="m-0 flex justify-between border-t border-[#e6ebe8] pt-3 text-[17px] font-semibold">
                        <span>Total</span>
                        <span>{money(order.total)}</span>
                    </p>
                </section>
                <Link
                    href={store.base || '/'}
                    className="self-start font-medium text-[#003c32]"
                >
                    Seguir comprando
                </Link>
            </div>
        </StoreLayout>
    );
}
