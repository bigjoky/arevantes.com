import { Link, useForm } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import { StoreField } from '@/components/store/store-field';
import StoreLayout from '@/layouts/store-layout';
import type { StoreShared } from '@/types/store';

type Scope = 'full' | 'partial';

/** Función de desistimiento (art. 106 bis TRLGDCU): declaración y confirmación. */
export default function StoreWithdrawal({
    store,
    initial,
}: {
    store: StoreShared;
    initial: { reference: string; name: string; email: string };
}) {
    const [reviewing, setReviewing] = useState(false);
    const itemsId = useId();
    const form = useForm({ ...initial, scope: 'full' as Scope, items: '' });
    const review = (event: FormEvent) => {
        event.preventDefault();
        form.clearErrors();
        setReviewing(true);
        window.scrollTo({ top: 0 });
    };
    const confirm = () =>
        form.post(`${store.base}/desistir`, {
            onError: () => setReviewing(false),
        });
    const partial = form.data.scope === 'partial';
    const summary: [string, string][] = [
        ['Pedido', form.data.reference],
        ['Qué devuelves', partial ? form.data.items : 'Todo el pedido'],
        ['Nombre', form.data.name],
        ['Correo para la confirmación', form.data.email],
    ];
    const scopes: { value: Scope; label: string }[] = [
        { value: 'full', label: 'Todo el pedido' },
        { value: 'partial', label: 'Solo algunos artículos' },
    ];

    return (
        <StoreLayout store={store} title="Desistir del contrato">
            <div className="mx-auto flex max-w-[620px] flex-col gap-5 px-6 pt-10 pb-14">
                <h1 className="m-0 text-[26px] font-bold tracking-tight text-[#003c32] sm:text-[34px]">
                    {reviewing
                        ? 'Revisa y confirma el desistimiento'
                        : 'Desistir del contrato aquí'}
                </h1>
                {reviewing ? (
                    <section className="flex flex-col gap-5 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                        <p className="m-0 text-[15px] text-[#3f4f4a]">
                            Nos comunicas que desistes del contrato de compra
                            con estos datos:
                        </p>
                        <dl className="m-0 flex flex-col gap-3 text-[15px]">
                            {summary.map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-sm text-[#62778b]">
                                        {label}
                                    </dt>
                                    <dd className="m-0 font-medium break-words whitespace-pre-line">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <div className="flex flex-col gap-3 sm:flex-row">
                            <button
                                type="button"
                                onClick={confirm}
                                disabled={form.processing}
                                className="h-12 rounded-[10px] bg-[#007e59] px-6 font-semibold text-white hover:bg-[#006a4b] disabled:opacity-60"
                            >
                                Confirmar desistimiento
                            </button>
                            <button
                                type="button"
                                onClick={() => setReviewing(false)}
                                disabled={form.processing}
                                className="h-12 rounded-[10px] border border-[#d5ddd9] bg-white px-6 font-medium text-[#003c32] hover:border-[#003c32]"
                            >
                                Corregir los datos
                            </button>
                        </div>
                    </section>
                ) : (
                    <>
                        <p className="m-0 text-[15px] text-[#3f4f4a]">
                            Si compraste como consumidor, puedes desistir en los
                            14 días naturales siguientes a recibir el pedido,
                            sin dar explicaciones.{' '}
                            {store.legal.withdrawal && (
                                <Link
                                    href={`${store.base}/desistimiento`}
                                    className="font-medium text-[#003c32] underline"
                                >
                                    Plazos, gastos y excepciones
                                </Link>
                            )}
                        </p>
                        <form
                            onSubmit={review}
                            className="flex flex-col gap-4 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6"
                        >
                            <StoreField
                                label="Número de pedido"
                                required
                                value={form.data.reference}
                                error={form.errors.reference}
                                onChange={(value) =>
                                    form.setData('reference', value)
                                }
                            />
                            <StoreField
                                label="Nombre y apellidos"
                                required
                                autoComplete="name"
                                value={form.data.name}
                                error={form.errors.name}
                                onChange={(value) =>
                                    form.setData('name', value)
                                }
                            />
                            <StoreField
                                label="Correo electrónico de la compra"
                                required
                                type="email"
                                autoComplete="email"
                                value={form.data.email}
                                error={form.errors.email}
                                onChange={(value) =>
                                    form.setData('email', value)
                                }
                            />
                            <fieldset className="m-0 flex flex-col gap-2 border-0 p-0 text-[15px]">
                                <legend className="mb-1.5 p-0 text-sm font-medium">
                                    ¿Qué quieres devolver?
                                </legend>
                                {scopes.map((scope) => (
                                    <label
                                        key={scope.value}
                                        className="flex items-center gap-2.5"
                                    >
                                        <input
                                            type="radio"
                                            name="scope"
                                            checked={
                                                form.data.scope === scope.value
                                            }
                                            onChange={() =>
                                                form.setData(
                                                    'scope',
                                                    scope.value,
                                                )
                                            }
                                            className="size-[18px] accent-[#007e59]"
                                        />
                                        {scope.label}
                                    </label>
                                ))}
                            </fieldset>
                            {partial && (
                                <div className="flex flex-col gap-1.5">
                                    <label
                                        htmlFor={itemsId}
                                        className="text-sm font-medium"
                                    >
                                        Artículos y cantidades
                                    </label>
                                    <textarea
                                        id={itemsId}
                                        rows={3}
                                        required
                                        maxLength={1000}
                                        value={form.data.items}
                                        aria-invalid={Boolean(
                                            form.errors.items,
                                        )}
                                        aria-describedby={
                                            form.errors.items
                                                ? `${itemsId}-error`
                                                : undefined
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'items',
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-[10px] border border-[#d5ddd9] bg-white px-3 py-2 text-[15px] outline-none focus:border-[#007e59] aria-[invalid=true]:border-[#a3261b]"
                                    />
                                    {form.errors.items && (
                                        <span
                                            id={`${itemsId}-error`}
                                            className="text-sm font-medium text-[#a3261b]"
                                        >
                                            {form.errors.items}
                                        </span>
                                    )}
                                </div>
                            )}
                            <button
                                type="submit"
                                className="h-12 rounded-[10px] bg-[#007e59] font-semibold text-white hover:bg-[#006a4b]"
                            >
                                Continuar
                            </button>
                        </form>
                    </>
                )}
            </div>
        </StoreLayout>
    );
}
