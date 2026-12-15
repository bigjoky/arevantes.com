import { router } from '@inertiajs/react';
import { money, Panel } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';

export type ProductStore = {
    status: 'not_published' | 'published' | 'withdrawn';
    blockers: string[];
    web_stock: number | null;
    stock_synced_at: string | null;
    web_price: number | null;
    below_cost: boolean;
    published_at: string | null;
    withdrawn_at: string | null;
    panel_url: string | null;
};

const statusLabels: Record<ProductStore['status'], string> = {
    not_published: 'No publicado',
    published: 'Publicado',
    withdrawn: 'Retirado',
};

/**
 * Estado del artículo en la tienda Suministros Arevantes. La ficha web y el
 * precio se gestionan en el panel de la tienda; la referencia, el IVA y el
 * stock siguen a este artículo.
 */
export default function ProductStorePanel({
    productId,
    store,
}: {
    productId: number;
    store: ProductStore;
}) {
    const url = `/catalog/products/${productId}/store-publication`;
    const published = store.status === 'published';

    return (
        <Panel title="Tienda online">
            <dl>
                <div>
                    <dt>Estado</dt>
                    <dd>{statusLabels[store.status]}</dd>
                </div>
                {store.status !== 'not_published' && (
                    <>
                        <div>
                            <dt>Stock web</dt>
                            <dd>{store.web_stock ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>Precio web sin IVA</dt>
                            <dd>
                                {store.web_price === null
                                    ? '—'
                                    : money(store.web_price)}
                            </dd>
                        </div>
                    </>
                )}
            </dl>
            {store.below_cost && (
                <p className="supply-note p-4" role="alert">
                    El precio web está por debajo del precio de compra.
                </p>
            )}
            {!published && store.blockers.length > 0 && (
                <ul className="supply-note list-disc px-8 py-4">
                    {store.blockers.map((blocker) => (
                        <li key={blocker}>{blocker}</li>
                    ))}
                </ul>
            )}
            <div className="flex flex-wrap gap-2 p-4">
                {published ? (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            router.delete(url, { preserveScroll: true })
                        }
                    >
                        Retirar de la tienda
                    </Button>
                ) : (
                    <Button
                        type="button"
                        disabled={store.blockers.length > 0}
                        onClick={() =>
                            router.post(url, {}, { preserveScroll: true })
                        }
                    >
                        Publicar en la tienda
                    </Button>
                )}
                {store.panel_url && (
                    <Button asChild variant="ghost">
                        <a href={store.panel_url}>Editar ficha web</a>
                    </Button>
                )}
            </div>
        </Panel>
    );
}
