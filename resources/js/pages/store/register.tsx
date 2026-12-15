import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { StoreField } from '@/components/store/store-field';
import StoreLayout from '@/layouts/store-layout';
import type { CustomerType, StoreShared } from '@/types/store';

export default function StoreRegister({ store }: { store: StoreShared }) {
    const form = useForm({
        customer_type: store.customer_type as CustomerType,
        name: '',
        company_name: '',
        tax_identifier: '',
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });
    const business = form.data.customer_type === 'business';
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${store.base}/registro`, {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <StoreLayout store={store} title="Crear cuenta">
            <div className="mx-auto flex max-w-[560px] flex-col gap-5 px-6 pt-10 pb-14">
                <h1 className="m-0 text-[34px] font-bold tracking-tight text-[#003c32]">
                    Crear cuenta
                </h1>
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4 rounded-2xl border border-[#dde5e2] bg-white p-6"
                >
                    <div
                        role="group"
                        aria-label="Tipo de cliente"
                        className="flex self-start rounded-[10px] bg-[#eef3f1] p-1"
                    >
                        {(
                            [
                                ['retail', 'Particular'],
                                ['business', 'Empresa'],
                            ] as const
                        ).map(([value, label]) => (
                            <button
                                key={value}
                                type="button"
                                aria-pressed={form.data.customer_type === value}
                                onClick={() =>
                                    form.setData('customer_type', value)
                                }
                                className={
                                    form.data.customer_type === value
                                        ? 'h-9 rounded-lg bg-white px-4 text-[15px] font-semibold text-[#003c32] shadow-sm'
                                        : 'h-9 rounded-lg px-4 text-[15px] font-medium text-[#3f4f4a]'
                                }
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                    {business && (
                        <StoreField
                            label="Razón social"
                            autoComplete="organization"
                            value={form.data.company_name}
                            error={form.errors.company_name}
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
                        autoComplete="name"
                        value={form.data.name}
                        error={form.errors.name}
                        onChange={(value) => form.setData('name', value)}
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
                        autoComplete="email"
                        value={form.data.email}
                        error={form.errors.email}
                        onChange={(value) => form.setData('email', value)}
                    />
                    <StoreField
                        label="Teléfono (opcional)"
                        type="tel"
                        autoComplete="tel"
                        value={form.data.phone}
                        error={form.errors.phone}
                        onChange={(value) => form.setData('phone', value)}
                    />
                    <StoreField
                        label="Contraseña"
                        type="password"
                        autoComplete="new-password"
                        value={form.data.password}
                        error={form.errors.password}
                        onChange={(value) => form.setData('password', value)}
                    />
                    <StoreField
                        label="Repite la contraseña"
                        type="password"
                        autoComplete="new-password"
                        value={form.data.password_confirmation}
                        onChange={(value) =>
                            form.setData('password_confirmation', value)
                        }
                    />
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="h-12 rounded-[10px] bg-[#003c32] font-semibold text-white hover:bg-[#2d5c50] disabled:opacity-60"
                    >
                        Crear cuenta
                    </button>
                </form>
                <p className="m-0 text-center text-[15px] text-[#3f4f4a]">
                    ¿Ya tienes cuenta?{' '}
                    <Link
                        href={`${store.base}/entrar`}
                        className="font-medium text-[#003c32]"
                    >
                        Entrar
                    </Link>
                </p>
            </div>
        </StoreLayout>
    );
}
