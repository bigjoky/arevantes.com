import StoreLayout from '@/layouts/store-layout';
import type { StoreShared } from '@/types/store';

export default function StoreLegal({
    store,
    title,
    text,
    updatedAt,
}: {
    store: StoreShared;
    title: string;
    text: string;
    updatedAt: string | null;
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
