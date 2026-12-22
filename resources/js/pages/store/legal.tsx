import { Link } from '@inertiajs/react';
import StoreLayout from '@/layouts/store-layout';
import type { StoreShared } from '@/types/store';

export default function StoreLegal({
    store,
    title,
    text,
    updatedAt,
    withdraw = false,
}: {
    store: StoreShared;
    title: string;
    text: string;
    updatedAt: string | null;
    withdraw?: boolean;
}) {
    const paragraphs = text
        .split(/\n\s*\n/)
        .map((paragraph) => paragraph.trim())
        .filter(Boolean);

    return (
        <StoreLayout store={store} title={title}>
            <article className="mx-auto flex max-w-[760px] flex-col gap-4 px-6 pt-10 pb-14">
                <h1 className="m-0 text-[28px] font-bold tracking-tight text-[#003c32]">
                    {title}
                </h1>
                {updatedAt && (
                    <p className="m-0 text-sm text-[#62778b]">
                        {`Versión del ${new Date(updatedAt).toLocaleDateString('es-ES')}`}
                    </p>
                )}
                {withdraw && (
                    <Link
                        href={`${store.base}/desistir`}
                        className="flex h-12 items-center self-start rounded-[10px] bg-[#007e59] px-6 font-semibold text-white no-underline hover:bg-[#006a4b]"
                    >
                        Desistir del contrato aquí
                    </Link>
                )}
                {paragraphs.map((paragraph, index) => (
                    <p
                        key={index}
                        className="m-0 text-[15px] leading-relaxed whitespace-pre-line text-[#3f4f4a]"
                    >
                        {paragraph}
                    </p>
                ))}
            </article>
        </StoreLayout>
    );
}
