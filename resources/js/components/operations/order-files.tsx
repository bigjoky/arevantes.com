import { router } from '@inertiajs/react';
import { useState } from 'react';
import { OrderEvidenceUpload } from '@/components/operations/mobile-execution';
import type { Completion } from '@/components/operations/order-closing';
import { Card, date } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';

export type OrderFile = {
    id: number;
    kind: string;
    original_name: string;
    size: number;
    caption: string | null;
    evidence_key: string | null;
    document_version: number;
    publication_status: string;
    created_at: string;
    reviewer: { name: string } | null;
    can_delete: boolean;
};

const publication: Record<string, string> = {
    internal: 'Uso interno',
    pending_review: 'Pendiente de validación',
    published: 'Publicado para el cliente',
    replaced: 'Versión sustituida',
};

export function OrderFiles({
    orderId,
    files,
    completion,
    canPublish,
}: {
    orderId: number;
    files: OrderFile[];
    completion: Completion;
    canPublish: boolean;
}) {
    const [deleting, setDeleting] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const evidence = completion.evidence.filter(
        (item): item is typeof item & { key: string } => !!item.key,
    );
    const options = [...evidence, ...completion.documents];
    const visit = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const publish = (file: OrderFile, action: 'publish' | 'retract') =>
        router.patch(
            `/work-orders/${orderId}/attachments/${file.id}/publication`,
            { action },
            visit,
        );

    return (
        <div id="fotos">
            <Card title="Fotos y documentos">
                {completion.documents.length > 0 && (
                    <section className="mb-4">
                        <h3>Paquete de entrega</h3>
                        <p>
                            Cada documento se valida antes de aparecer en el
                            portal del cliente. Publicar una versión nueva
                            sustituye la anterior.
                        </p>
                        {completion.documents.map((expected) => {
                            const versions = files.filter(
                                (file) =>
                                    file.kind === 'document' &&
                                    file.evidence_key === expected.key,
                            );
                            const current =
                                versions.find(
                                    (file) =>
                                        file.publication_status === 'published',
                                ) ?? versions[0];

                            return (
                                <div className="ops-backlog" key={expected.key}>
                                    <span>{expected.label}</span>
                                    <small>
                                        {current
                                            ? `v${current.document_version} · ${publication[current.publication_status] ?? current.publication_status}`
                                            : 'Documento pendiente'}
                                    </small>
                                </div>
                            );
                        })}
                    </section>
                )}
                {files.map((file) => (
                    <div className="ops-backlog" key={file.id}>
                        <span>
                            {file.original_name}
                            <small>
                                {[
                                    options.find(
                                        (item) =>
                                            item.key === file.evidence_key,
                                    )?.label ?? file.evidence_key,
                                    file.kind === 'document'
                                        ? `v${file.document_version}`
                                        : null,
                                    `${Math.ceil(file.size / 1024)} KB`,
                                    date(file.created_at),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </small>
                            {file.kind === 'document' && (
                                <small>
                                    {publication[file.publication_status] ??
                                        file.publication_status}
                                    {file.reviewer &&
                                        ` · Validado por ${file.reviewer.name}`}
                                </small>
                            )}
                            {file.caption && <small>{file.caption}</small>}
                        </span>
                        <div className="flex flex-wrap items-center justify-end gap-2">
                            {canPublish &&
                                file.kind === 'document' &&
                                ['internal', 'pending_review'].includes(
                                    file.publication_status,
                                ) && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() => publish(file, 'publish')}
                                    >
                                        Publicar al cliente
                                    </Button>
                                )}
                            {canPublish &&
                                file.publication_status === 'published' && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() => publish(file, 'retract')}
                                    >
                                        Retirar del portal
                                    </Button>
                                )}
                            <a
                                href={`/work-orders/${orderId}/attachments/${file.id}`}
                            >
                                Descargar
                            </a>
                            {file.can_delete &&
                                (deleting === file.id ? (
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        disabled={busy}
                                        onClick={() =>
                                            router.delete(
                                                `/work-orders/${orderId}/attachments/${file.id}`,
                                                {
                                                    ...visit,
                                                    onSuccess: () =>
                                                        setDeleting(null),
                                                },
                                            )
                                        }
                                    >
                                        Confirmar borrado
                                    </Button>
                                ) : (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        aria-label={`Borrar ${file.original_name}`}
                                        onClick={() => setDeleting(file.id)}
                                    >
                                        Borrar
                                    </Button>
                                ))}
                        </div>
                    </div>
                ))}
                {!files.length && (
                    <p className="ops-empty">
                        Todavía no hay fotos ni documentos.
                    </p>
                )}
                <OrderEvidenceUpload
                    orderId={orderId}
                    options={options}
                    suggested={evidence.find((item) => !item.is_complete)?.key}
                />
            </Card>
        </div>
    );
}
