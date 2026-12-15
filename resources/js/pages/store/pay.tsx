import { useEffect, useRef } from 'react';
import StoreLayout from '@/layouts/store-layout';
import type { StoreShared } from '@/types/store';

/** Salida al TPV de Redsys: formulario firmado que se envía solo. */
export default function StorePay({
    store,
    endpoint,
    fields,
}: {
    store: StoreShared;
    endpoint: string;
    fields: Record<string, string>;
}) {
    const formRef = useRef<HTMLFormElement>(null);

    useEffect(() => {
        formRef.current?.submit();
    }, []);

    return (
        <StoreLayout store={store} title="Pago">
            <div className="mx-auto flex max-w-[560px] flex-col items-center gap-4 px-6 pt-16 pb-20 text-center">
                <h1 className="m-0 text-[28px] font-bold tracking-tight text-[#003c32]">
                    Conectando con la pasarela del banco…
                </h1>
                <p className="m-0 text-[15px] text-[#3f4f4a]">
                    Si no pasa nada en unos segundos, pulsa el botón.
                </p>
                <form ref={formRef} method="post" action={endpoint}>
                    {Object.entries(fields).map(([name, value]) => (
                        <input
                            key={name}
                            type="hidden"
                            name={name}
                            value={value}
                        />
                    ))}
                    <button
                        type="submit"
                        className="h-12 rounded-[10px] bg-[#007e59] px-6 font-semibold text-white hover:bg-[#006a4b]"
                    >
                        Ir a pagar
                    </button>
                </form>
            </div>
        </StoreLayout>
    );
}
