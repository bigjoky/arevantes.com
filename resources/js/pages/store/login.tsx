import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { StoreField } from '@/components/store/store-field';
import StoreLayout from '@/layouts/store-layout';
import type { StoreShared } from '@/types/store';

export default function StoreLogin({ store }: { store: StoreShared }) {
    const form = useForm({ email: '', password: '', remember: false });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${store.base}/entrar`, {
            onFinish: () => form.reset('password'),
        });
    };

    return (
        <StoreLayout store={store} title="Entrar">
            <div className="mx-auto flex max-w-[480px] flex-col gap-5 px-6 pt-10 pb-14">
                <h1 className="m-0 text-[26px] font-bold tracking-tight text-[#003c32] sm:text-[34px]">
                    Entrar en mi cuenta
                </h1>
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6"
                >
                    <StoreField
                        label="Correo electrónico"
                        type="email"
                        autoComplete="email"
                        value={form.data.email}
                        error={form.errors.email}
                        onChange={(value) => form.setData('email', value)}
                    />
                    <StoreField
                        label="Contraseña"
                        type="password"
                        autoComplete="current-password"
                        value={form.data.password}
                        error={form.errors.password}
                        onChange={(value) => form.setData('password', value)}
                    />
                    <label className="flex items-center gap-2 text-[15px]">
                        <input
                            type="checkbox"
                            checked={form.data.remember}
                            onChange={(event) =>
                                form.setData('remember', event.target.checked)
                            }
                            className="size-[18px] accent-[#007e59]"
                        />
                        Recordarme en este equipo
                    </label>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="h-12 rounded-[10px] bg-[#007e59] font-semibold text-white hover:bg-[#006a4b] disabled:opacity-60"
                    >
                        Entrar
                    </button>
                </form>
                <p className="m-0 text-center text-[15px] text-[#3f4f4a]">
                    ¿No tienes cuenta?{' '}
                    <Link
                        href={`${store.base}/registro`}
                        className="font-medium text-[#003c32]"
                    >
                        Crear cuenta
                    </Link>
                </p>
            </div>
        </StoreLayout>
    );
}
