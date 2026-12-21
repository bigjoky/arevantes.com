import { Link, router, useForm } from '@inertiajs/react';
import { CreditCard, Smartphone } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { CartTotals } from '@/components/store/cart-totals';
import { money } from '@/components/store/format';
import { StoreField } from '@/components/store/store-field';
import StoreLayout from '@/layouts/store-layout';
import type {
    CustomerType,
    DeliveryChoice,
    StoreCart,
    StoreShared,
} from '@/types/store';

type PaymentMethod = 'card' | 'bizum' | 'stripe';

const methodText: Record<PaymentMethod, { title: string; detail: string }> = {
    card: {
        title: 'Tarjeta',
        detail: 'Pago seguro en la pasarela del banco (Redsys).',
    },
    bizum: {
        title: 'Bizum',
        detail: 'Pago seguro en la pasarela del banco (Redsys).',
    },
    stripe: {
        title: 'Tarjeta, Apple Pay o Google Pay',
        detail: 'Pago seguro en Stripe.',
    },
};

type Details = {
    customer_type: CustomerType;
    name: string;
    company_name: string;
    tax_identifier: string;
    email: string;
    phone: string;
    delivery: string | null;
    line_one: string;
    postcode: string;
    city: string;
};

export default function StoreCheckout({
    store,
    cart,
    choices,
    details,
    ready,
    payment,
}: {
    store: StoreShared;
    cart: StoreCart;
    choices: DeliveryChoice[];
    details: Details;
    ready: boolean;
    payment: {
        available: boolean;
        reason: 'gateway' | 'legal' | null;
        methods: PaymentMethod[];
    };
}) {
    const form = useForm<Details>({
        ...details,
        company_name: details.company_name ?? '',
        tax_identifier: details.tax_identifier ?? '',
        line_one: details.line_one ?? '',
        postcode: details.postcode ?? '',
        city: details.city ?? '',
    });
    const business = store.customer_type === 'business';
    const selected = choices.find(
        (choice) => choice.identifier === form.data.delivery,
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${store.base}/pedido`, { preserveScroll: true });
    };
    const noDelivery = choices.every((choice) => !choice.available);
    const [method, setMethod] = useState<PaymentMethod>(
        payment.methods[0] ?? 'card',
    );
    const [paying, setPaying] = useState(false);
    const [payError, setPayError] = useState<string | null>(null);
    const [accepted, setAccepted] = useState(false);
    const canPay = payment.available && ready && !form.isDirty && accepted;
    const pay = () => {
        setPayError(null);
        router.post(
            `${store.base}/pedido/pago`,
            { method, accept_terms: accepted },
            {
                preserveScroll: true,
                onStart: () => setPaying(true),
                onFinish: () => setPaying(false),
                onError: (errors) =>
                    setPayError(
                        errors.payment ??
                            errors.accept_terms ??
                            errors.method ??
                            null,
                    ),
            },
        );
    };

    return (
        <StoreLayout store={store} title="Finalizar pedido">
            <form
                onSubmit={submit}
                className="mx-auto flex max-w-[1200px] flex-col gap-6 px-4 pt-6 pb-12 sm:px-6 sm:pt-8 sm:pb-14"
            >
                <h1 className="m-0 text-[26px] font-bold tracking-tight text-[#003c32] sm:text-[34px]">
                    Finalizar pedido
                </h1>

                <div className="grid items-start gap-4 sm:gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="flex min-w-0 flex-col gap-4">
                        <section className="flex flex-col gap-3.5 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                            <h2 className="m-0 text-[19px] font-semibold">
                                1. ¿Cómo quieres comprar?
                            </h2>
                            {store.buyer ? (
                                <p className="m-0 text-[15px] text-[#3f4f4a]">
                                    Compras con tu cuenta: {store.buyer.name}.
                                </p>
                            ) : (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Link
                                        href={`${store.base}/entrar`}
                                        className="flex flex-col gap-1 rounded-xl border border-[#d5ddd9] px-4 py-3.5 text-[#092d30] no-underline hover:border-[#003c32]"
                                    >
                                        <span className="font-semibold text-[#003c32]">
                                            Entrar en mi cuenta
                                        </span>
                                        <span className="text-sm text-[#3f4f4a]">
                                            Tus datos y pedidos guardados.
                                        </span>
                                    </Link>
                                    <div className="flex flex-col gap-1 rounded-xl border-2 border-[#003c32] bg-[#f1f8f5] px-[15px] py-[13px]">
                                        <span className="font-semibold text-[#003c32]">
                                            Comprar como invitado
                                        </span>
                                        <span className="text-sm text-[#3f4f4a]">
                                            Solo con tu correo. Puedes crear la
                                            cuenta después.
                                        </span>
                                    </div>
                                </div>
                            )}
                        </section>

                        <section className="flex flex-col gap-4 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="m-0 text-[19px] font-semibold">
                                    2. Tus datos
                                </h2>
                                <span className="text-sm text-[#62778b]">
                                    {business
                                        ? 'Cuenta de empresa: la factura va a nombre de la empresa.'
                                        : 'Para precios de empresa, entra con una cuenta de empresa.'}
                                </span>
                            </div>
                            <div className="grid gap-x-4 gap-y-3 sm:grid-cols-2">
                                {business && (
                                    <StoreField
                                        label="Razón social"
                                        value={form.data.company_name}
                                        error={form.errors.company_name}
                                        autoComplete="organization"
                                        onChange={(value) =>
                                            form.setData('company_name', value)
                                        }
                                    />
                                )}
                                <StoreField
                                    label={
                                        business
                                            ? 'Persona de contacto'
                                            : 'Nombre y apellidos'
                                    }
                                    value={form.data.name}
                                    error={form.errors.name}
                                    autoComplete="name"
                                    onChange={(value) =>
                                        form.setData('name', value)
                                    }
                                />
                                <StoreField
                                    label={business ? 'NIF' : 'NIF (opcional)'}
                                    value={form.data.tax_identifier}
                                    error={form.errors.tax_identifier}
                                    onChange={(value) =>
                                        form.setData('tax_identifier', value)
                                    }
                                />
                                <StoreField
                                    label="Correo electrónico"
                                    type="email"
                                    value={form.data.email}
                                    error={form.errors.email}
                                    autoComplete="email"
                                    onChange={(value) =>
                                        form.setData('email', value)
                                    }
                                />
                                <StoreField
                                    label="Teléfono"
                                    type="tel"
                                    value={form.data.phone}
                                    error={form.errors.phone}
                                    autoComplete="tel"
                                    onChange={(value) =>
                                        form.setData('phone', value)
                                    }
                                />
                            </div>
                        </section>

                        <section className="flex flex-col gap-3.5 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                            <h2 className="m-0 text-[19px] font-semibold">
                                3. Entrega
                            </h2>
                            {noDelivery && (
                                <p className="m-0 rounded-xl bg-[#fff4e5] px-4 py-3 text-[15px] text-[#7a4a00]">
                                    Las tarifas de envío y recogida todavía no
                                    están configuradas, así que no se puede
                                    elegir la entrega.
                                </p>
                            )}
                            <div className="grid gap-3 sm:grid-cols-2">
                                {choices.map((choice) => {
                                    const active =
                                        form.data.delivery ===
                                        choice.identifier;

                                    return (
                                        <button
                                            key={choice.identifier}
                                            type="button"
                                            disabled={!choice.available}
                                            aria-pressed={active}
                                            onClick={() =>
                                                form.setData(
                                                    'delivery',
                                                    choice.identifier,
                                                )
                                            }
                                            className={`flex flex-col gap-1 rounded-xl px-4 py-3.5 text-left disabled:cursor-not-allowed disabled:opacity-60 ${active ? 'border-2 border-[#003c32] bg-[#f1f8f5] px-[15px] py-[13px]' : 'border border-[#d5ddd9] bg-white'}`}
                                        >
                                            <span className="flex justify-between gap-3 font-semibold text-[#003c32]">
                                                {choice.name}
                                                <span className="text-[#092d30]">
                                                    {choice.price === null
                                                        ? ''
                                                        : choice.price === 0
                                                          ? 'Sin coste'
                                                          : money(choice.price)}
                                                </span>
                                            </span>
                                            <span className="text-sm text-[#3f4f4a]">
                                                {choice.available
                                                    ? (choice.description ??
                                                      (choice.zone ===
                                                      'baleares'
                                                          ? 'Códigos postales que empiezan por 07'
                                                          : 'Península, salvo Ceuta y Melilla'))
                                                    : 'Tarifa pendiente de configurar'}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                            {form.errors.delivery && (
                                <p
                                    role="alert"
                                    className="m-0 text-sm font-medium text-[#a3261b]"
                                >
                                    {form.errors.delivery}
                                </p>
                            )}
                            {selected?.kind === 'ship' && (
                                <div className="grid gap-x-4 gap-y-3 sm:grid-cols-2">
                                    <div className="sm:col-span-2">
                                        <StoreField
                                            label="Dirección"
                                            value={form.data.line_one}
                                            error={form.errors.line_one}
                                            autoComplete="street-address"
                                            onChange={(value) =>
                                                form.setData('line_one', value)
                                            }
                                        />
                                    </div>
                                    <StoreField
                                        label="Código postal"
                                        value={form.data.postcode}
                                        error={form.errors.postcode}
                                        autoComplete="postal-code"
                                        inputMode="numeric"
                                        onChange={(value) =>
                                            form.setData('postcode', value)
                                        }
                                    />
                                    <StoreField
                                        label="Población"
                                        value={form.data.city}
                                        error={form.errors.city}
                                        autoComplete="address-level2"
                                        onChange={(value) =>
                                            form.setData('city', value)
                                        }
                                    />
                                </div>
                            )}
                            <button
                                type="submit"
                                disabled={form.processing || noDelivery}
                                className="h-12 self-start rounded-[10px] border border-[#003c32] bg-white px-5 font-semibold text-[#003c32] hover:bg-[#f1f8f5] disabled:opacity-50"
                            >
                                Guardar datos y entrega
                            </button>
                            {ready && !form.isDirty && (
                                <p className="m-0 text-sm font-medium text-[#1d5a2e]">
                                    Datos y entrega guardados.
                                </p>
                            )}
                        </section>

                        <section className="flex flex-col gap-3 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                            <h2 className="m-0 text-[19px] font-semibold">
                                4. Pago
                            </h2>
                            {payment.available ? (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {payment.methods.map((value) => (
                                        <button
                                            key={value}
                                            type="button"
                                            aria-pressed={method === value}
                                            onClick={() => setMethod(value)}
                                            className={`flex items-center gap-3 rounded-xl text-left ${method === value ? 'border-2 border-[#003c32] bg-[#f1f8f5] px-[15px] py-[13px]' : 'border border-[#d5ddd9] bg-white px-4 py-3.5'}`}
                                        >
                                            {value === 'bizum' ? (
                                                <Smartphone
                                                    aria-hidden="true"
                                                    className="size-[22px] text-[#003c32]"
                                                />
                                            ) : (
                                                <CreditCard
                                                    aria-hidden="true"
                                                    className="size-[22px] text-[#003c32]"
                                                />
                                            )}
                                            <span className="flex flex-col">
                                                <span className="font-semibold text-[#003c32]">
                                                    {methodText[value].title}
                                                </span>
                                                <span className="text-sm text-[#3f4f4a]">
                                                    {methodText[value].detail}
                                                </span>
                                            </span>
                                        </button>
                                    ))}
                                </div>
                            ) : (
                                <div className="flex items-center gap-3 rounded-xl border border-[#d5ddd9] px-4 py-3.5 text-[#62778b]">
                                    <CreditCard
                                        aria-hidden="true"
                                        className="size-[22px]"
                                    />
                                    <span className="font-semibold">
                                        Tarjeta
                                    </span>
                                    <span className="text-sm">
                                        {payment.reason === 'legal'
                                            ? 'El pago se activará cuando estén publicadas las condiciones de venta.'
                                            : 'El pago con tarjeta todavía no está configurado.'}
                                    </span>
                                </div>
                            )}
                        </section>
                    </div>

                    <aside className="flex flex-col gap-4 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6 lg:sticky lg:top-28">
                        <h2 className="m-0 text-[19px] font-semibold">
                            Tu pedido
                        </h2>
                        <ul className="m-0 flex list-none flex-col gap-2 p-0 text-[15px]">
                            {cart.lines.map((line) => (
                                <li
                                    key={line.id}
                                    className="flex justify-between gap-3"
                                >
                                    <span>
                                        {line.quantity} × {line.name}
                                        {line.format ? ` (${line.format})` : ''}
                                    </span>
                                    <span className="font-medium">
                                        {money(line.line_total)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <div className="border-t border-[#e6ebe8] pt-3.5">
                            <CartTotals cart={cart} store={store} />
                        </div>
                        {payment.available && (
                            <label className="flex items-start gap-2.5 text-[14px] text-[#3f4f4a]">
                                <input
                                    type="checkbox"
                                    checked={accepted}
                                    onChange={(event) =>
                                        setAccepted(event.target.checked)
                                    }
                                    className="mt-0.5 size-[18px] accent-[#007e59]"
                                />
                                <span>
                                    He leído y acepto las{' '}
                                    <a
                                        href={`${store.base}/condiciones`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium text-[#003c32] underline"
                                    >
                                        condiciones de venta
                                    </a>{' '}
                                    y la{' '}
                                    <a
                                        href={`${store.base}/desistimiento`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium text-[#003c32] underline"
                                    >
                                        política de desistimiento
                                    </a>
                                    .
                                </span>
                            </label>
                        )}
                        <button
                            type="button"
                            disabled={!canPay || paying}
                            onClick={pay}
                            className="h-[52px] rounded-xl bg-[#007e59] text-[17px] font-semibold text-white hover:bg-[#006a4b] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {paying
                                ? 'Conectando con la pasarela de pago…'
                                : `Pagar ${money(cart.total)}`}
                        </button>
                        {payError && (
                            <p
                                role="alert"
                                className="m-0 text-sm font-medium text-[#a3261b]"
                            >
                                {payError}
                            </p>
                        )}
                        <p className="m-0 text-[13px] text-[#62778b]">
                            {!payment.available
                                ? payment.reason === 'legal'
                                    ? 'El pago se activará cuando estén publicadas las condiciones de venta. Hasta entonces no se puede confirmar el pedido.'
                                    : 'El pago se activará cuando la pasarela de pago esté configurada. Hasta entonces no se puede confirmar el pedido.'
                                : canPay
                                  ? 'Irás a la pasarela de pago segura y volverás aquí al terminar.'
                                  : !ready || form.isDirty
                                    ? 'Guarda tus datos y la entrega para poder pagar.'
                                    : 'Acepta las condiciones de venta para poder pagar.'}
                        </p>
                    </aside>
                </div>
            </form>
        </StoreLayout>
    );
}
