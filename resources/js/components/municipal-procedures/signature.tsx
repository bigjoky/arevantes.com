import { router, useForm } from '@inertiajs/react';
import { Copy, Link2, Mail, PenLine } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { FormErrorSummary } from '@/components/forms/form-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type SignatureRequest = {
    id: number;
    channel: 'email' | 'link';
    recipient_email: string | null;
    status: string;
    documents: string[];
    received: string[];
    expires_at: string;
    created_at: string;
    sender: string | null;
};

const statusLabels: Record<string, string> = {
    pending: 'Pendiente de abrir',
    sent: 'Enviado',
    viewed: 'Abierto por el titular',
    completed: 'Firmas recibidas',
    revoked: 'Anulado',
    superseded: 'Sustituido',
    failed: 'Envío fallido',
    expired: 'Caducado',
};
const openStatuses = ['pending', 'sent', 'viewed'];

/**
 * Enlace para que el titular descargue los impresos rellenos y suba la versión
 * firmada. La firma la hace el titular, a mano o con su certificado.
 */
export function SignaturePanel({
    procedureId,
    url,
    documents,
    requests,
    defaultEmail,
    canManage,
}: {
    procedureId: number;
    url: string;
    documents: Record<string, string>;
    requests: SignatureRequest[];
    defaultEmail: string | null;
    canManage: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [link, setLink] = useState<string | null>(null);
    const [copied, setCopied] = useState(false);
    const form = useForm<{
        channel: 'email' | 'link';
        recipient_email: string;
    }>({ channel: 'email', recipient_email: defaultEmail ?? '' });

    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash
                    ?.signature_link as
                    | { procedure_id: number; url: string }
                    | undefined;

                if (data?.procedure_id === procedureId) {
                    setLink(data.url);
                    setCopied(false);
                }
            }),
        [procedureId],
    );

    const available = Object.keys(documents).length > 0;

    if (!available && requests.length === 0) {
        return null;
    }

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };
    const revoke = (request: SignatureRequest) => {
        if (
            window.confirm(
                'El titular ya no podrá usar este enlace. ¿Anularlo?',
            )
        ) {
            router.delete(url + '/' + request.id, {
                preserveScroll: true,
                // Solo hay un enlace abierto por trámite: el que se mostraba ya no sirve.
                onSuccess: () => setLink(null),
            });
        }
    };
    const copy = async () => {
        if (link) {
            await navigator.clipboard.writeText(link);
            setCopied(true);
        }
    };

    return (
        <div className="space-y-3 border-t p-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="flex items-center gap-1.5 font-semibold">
                        <PenLine className="size-4" />
                        Firma del titular
                    </h3>
                    <p className="text-xs text-muted-foreground">
                        El titular descarga los impresos rellenos, los firma a
                        mano o con su certificado digital y los sube firmados.
                        Se adjuntan solos al trámite.
                    </p>
                </div>
                {canManage && available && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setOpen(true)}
                    >
                        <Mail />
                        Pedir firma al titular
                    </Button>
                )}
            </div>

            {link && (
                <div className="space-y-2 rounded-md border border-amber-300 bg-amber-50 p-3 dark:bg-amber-950/30">
                    <p className="text-xs">
                        Copia el enlace ahora y envíaselo al titular: por
                        seguridad no se vuelve a mostrar.
                    </p>
                    <div className="flex gap-2">
                        <Input
                            readOnly
                            value={link}
                            aria-label="Enlace de firma"
                        />
                        <Button size="sm" variant="outline" onClick={copy}>
                            <Copy />
                            {copied ? 'Copiado' : 'Copiar'}
                        </Button>
                    </div>
                </div>
            )}

            {requests.length > 0 && (
                <ul className="space-y-1 text-xs">
                    {requests.map((request) => (
                        <li
                            key={request.id}
                            className="flex flex-wrap items-center gap-2"
                        >
                            <Badge
                                variant={
                                    request.status === 'completed'
                                        ? 'default'
                                        : 'outline'
                                }
                            >
                                {statusLabels[request.status] ?? request.status}
                            </Badge>
                            <span>
                                {request.channel === 'email'
                                    ? 'Correo a ' + request.recipient_email
                                    : 'Enlace para compartir'}
                                {' · '}
                                {new Date(
                                    request.created_at,
                                ).toLocaleDateString()}
                                {' · recibidos '}
                                {request.received.length}/
                                {request.documents.length}
                                {openStatuses.includes(request.status) &&
                                    ' · caduca el ' +
                                        new Date(
                                            request.expires_at,
                                        ).toLocaleDateString()}
                            </span>
                            {canManage &&
                                openStatuses.includes(request.status) && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className="h-6 px-2 text-xs"
                                        onClick={() => revoke(request)}
                                    >
                                        Anular
                                    </Button>
                                )}
                        </li>
                    ))}
                </ul>
            )}

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Pedir firma al titular</DialogTitle>
                        <DialogDescription>
                            Documentos: {Object.values(documents).join(', ')}.
                            El enlace caduca a los 14 días y sustituye a
                            cualquier enlace anterior de este trámite.
                        </DialogDescription>
                    </DialogHeader>
                    <form className="space-y-3" onSubmit={submit}>
                        <FormErrorSummary errors={form.errors} />
                        <fieldset className="flex gap-4 text-sm">
                            <label className="flex items-center gap-1.5">
                                <input
                                    type="radio"
                                    name="channel"
                                    checked={form.data.channel === 'email'}
                                    onChange={() => {
                                        form.clearErrors();
                                        form.setData('channel', 'email');
                                    }}
                                />
                                <Mail className="size-4" /> Enviar por correo
                            </label>
                            <label className="flex items-center gap-1.5">
                                <input
                                    type="radio"
                                    name="channel"
                                    checked={form.data.channel === 'link'}
                                    onChange={() => {
                                        form.clearErrors();
                                        form.setData('channel', 'link');
                                    }}
                                />
                                <Link2 className="size-4" /> Copiar enlace
                            </label>
                        </fieldset>
                        {form.data.channel === 'email' && (
                            <div className="space-y-1">
                                <Label
                                    htmlFor={'signature-email-' + procedureId}
                                >
                                    Correo del titular
                                </Label>
                                <Input
                                    id={'signature-email-' + procedureId}
                                    type="email"
                                    required
                                    value={form.data.recipient_email}
                                    onChange={(event) =>
                                        form.setData(
                                            'recipient_email',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                        )}
                        <div className="flex justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.data.channel === 'email'
                                    ? 'Enviar'
                                    : 'Crear enlace'}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
