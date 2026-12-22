import { router, useForm } from '@inertiajs/react';
import { Paperclip, Trash2, Upload } from 'lucide-react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import { FormErrorSummary } from '@/components/forms/form-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type ProcedureAttachment = {
    id: number;
    kind: string;
    original_name: string;
    size: number;
    created_at: string;
    uploader: string | null;
};

const formatSize = (bytes: number) =>
    bytes >= 1048576
        ? (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB'
        : Math.max(1, Math.round(bytes / 1024)) + ' KB';

export function ProcedureDocuments({
    procedureId,
    url,
    kinds,
    attachments,
    canManage,
    archived,
}: {
    procedureId: number;
    url: string;
    kinds: Record<string, string>;
    attachments: ProcedureAttachment[];
    canManage: boolean;
    archived: boolean;
}) {
    const fileInput = useRef<HTMLInputElement>(null);
    const form = useForm<{ kind: string; file: File | null }>({
        kind: '',
        file: null,
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();

                if (fileInput.current) {
                    fileInput.current.value = '';
                }
            },
        });
    };
    const remove = (attachment: ProcedureAttachment) => {
        if (
            window.confirm(
                '¿Eliminar definitivamente «' + attachment.original_name + '»?',
            )
        ) {
            router.delete(url + '/' + attachment.id, { preserveScroll: true });
        }
    };

    return (
        <div className="space-y-3 border-t p-4">
            <h3 className="text-sm font-semibold">Documentos del trámite</h3>
            {attachments.length === 0 ? (
                <p className="text-xs text-muted-foreground">
                    Todavía no hay documentos adjuntos.
                </p>
            ) : (
                <ul className="divide-y rounded-md border text-sm">
                    {attachments.map((attachment) => (
                        <li
                            key={attachment.id}
                            className="flex items-center gap-3 p-2"
                        >
                            <Paperclip className="size-4 shrink-0 text-muted-foreground" />
                            <div className="min-w-0 flex-1">
                                <div className="text-xs text-muted-foreground">
                                    {kinds[attachment.kind] ?? attachment.kind}
                                </div>
                                {canManage ? (
                                    <a
                                        className="break-all text-primary hover:underline"
                                        href={url + '/' + attachment.id}
                                    >
                                        {attachment.original_name}
                                    </a>
                                ) : (
                                    <span className="break-all">
                                        {attachment.original_name}
                                    </span>
                                )}
                                <div className="text-xs text-muted-foreground">
                                    {formatSize(attachment.size)} ·{' '}
                                    {new Date(
                                        attachment.created_at,
                                    ).toLocaleDateString()}
                                    {attachment.uploader &&
                                        ' · ' + attachment.uploader}
                                </div>
                            </div>
                            {canManage && !archived && (
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label="Eliminar documento"
                                    title="Eliminar documento"
                                    onClick={() => remove(attachment)}
                                >
                                    <Trash2 />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {canManage && !archived && (
                <form className="space-y-2" onSubmit={submit}>
                    <FormErrorSummary errors={form.errors} />
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="min-w-0 flex-1 basis-60 space-y-1">
                            <Label htmlFor={'kind-' + procedureId}>
                                Tipo de documento
                            </Label>
                            <select
                                id={'kind-' + procedureId}
                                required
                                className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs"
                                value={form.data.kind}
                                onChange={(event) =>
                                    form.setData('kind', event.target.value)
                                }
                            >
                                <option value="">Selecciona el tipo</option>
                                {Object.entries(kinds).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="min-w-0 flex-1 basis-60 space-y-1">
                            <Label htmlFor={'file-' + procedureId}>
                                Archivo (PDF o imagen)
                            </Label>
                            <Input
                                ref={fileInput}
                                id={'file-' + procedureId}
                                type="file"
                                required
                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                                onChange={(event) =>
                                    form.setData(
                                        'file',
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </div>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={form.processing}
                        >
                            <Upload />
                            Adjuntar
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}
