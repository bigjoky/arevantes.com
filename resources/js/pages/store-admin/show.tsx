import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type PanelMessage = {
    type: 'arevantes:store-panel';
    path: string;
    title: string;
};

/**
 * Pantallas de la tienda (panel de Lunar) dentro del marco de Arevantes: el menú
 * lateral y la barra superior son los de Arevantes y el panel solo pone su
 * contenido. El panel avisa de cada navegación para que la dirección y la
 * entrada activa del menú sigan a la pantalla que se ve.
 */
export default function StoreAdmin({
    src,
    base,
}: {
    src: string;
    base: string;
}) {
    const frame = useRef<HTMLIFrameElement>(null);
    const current = useRef(src);
    const [title, setTitle] = useState('Tienda online');

    // Navegación desde el menú de Arevantes a otra pantalla de la tienda.
    useEffect(() => {
        if (src !== current.current && frame.current) {
            current.current = src;
            frame.current.contentWindow?.location.replace(src);
        }
    }, [src]);

    useEffect(() => {
        const receive = (event: MessageEvent<PanelMessage>) => {
            if (
                event.origin !== window.location.origin ||
                event.source !== frame.current?.contentWindow ||
                event.data?.type !== 'arevantes:store-panel' ||
                !event.data.path.startsWith(base)
            ) {
                return;
            }

            const path = event.data.path;
            current.current = path;
            setTitle(event.data.title || 'Tienda online');
            const url = `/store/admin${path.slice(base.length)}`;

            if (url !== window.location.pathname + window.location.search) {
                router.replace({
                    url,
                    props: (props) => ({ ...props, src: path }),
                    preserveScroll: true,
                    preserveState: true,
                });
            }
        };
        window.addEventListener('message', receive);

        return () => window.removeEventListener('message', receive);
    }, [base]);

    return (
        <>
            <Head title={title} />
            <iframe
                ref={frame}
                src={src}
                title={title}
                className="block w-full flex-1 border-0 bg-transparent"
                style={{
                    height: 'calc(100dvh - var(--store-panel-offset, 61px))',
                }}
            />
        </>
    );
}
