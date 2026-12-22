import { CheckCircle2, Download } from 'lucide-react';
import StoreLayout from '@/layouts/store-layout';
import type { StoreShared } from '@/types/store';

export default function StoreWithdrawalReceived({
    store,
    statement,
    mailedTo,
}: {
    store: StoreShared;
    statement: { label: string; value: string }[];
    mailedTo: string | null;
}) {
    return (
        <StoreLayout store={store} title="Desistimiento recibido">
            <div className="mx-auto flex max-w-[620px] flex-col gap-5 px-6 pt-10 pb-14">
                <section className="flex flex-col items-start gap-4 rounded-2xl border border-[#e6ebe8] bg-white p-4 sm:p-6">
                    <CheckCircle2
                        aria-hidden="true"
                        className="size-9 text-[#1d5a2e]"
                    />
                    <h1 className="m-0 text-[28px] font-bold tracking-tight text-[#003c32]">
                        Hemos recibido tu desistimiento
                    </h1>
                    <p className="m-0 text-[15px] text-[#3f4f4a]">
                        {mailedTo
                            ? `Te enviamos el acuse de recibo a ${mailedTo}. También puedes descargar el justificante.`
                            : 'Descarga el justificante y guárdalo: acredita lo que has presentado, con su fecha y hora.'}
                    </p>
                    <dl className="m-0 flex w-full flex-col gap-3 border-t border-[#e6ebe8] pt-4 text-[15px]">
                        {statement.map((row) => (
                            <div key={row.label}>
                                <dt className="text-sm text-[#62778b]">
                                    {row.label}
                                </dt>
                                <dd className="m-0 font-medium break-words whitespace-pre-line">
                                    {row.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <a
                        href={`${store.base}/desistir/justificante`}
                        download
                        className="flex h-12 items-center gap-2 rounded-[10px] bg-[#007e59] px-6 font-semibold text-white no-underline hover:bg-[#006a4b]"
                    >
                        <Download aria-hidden="true" className="size-5" />
                        Descargar justificante
                    </a>
                    <p className="m-0 text-[15px] text-[#3f4f4a]">
                        Te escribiremos con la dirección de devolución y el
                        reembolso. No envíes los artículos antes.
                    </p>
                </section>
            </div>
        </StoreLayout>
    );
}
