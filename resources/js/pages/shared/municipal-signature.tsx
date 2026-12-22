import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, CircleAlert, Download, Upload } from 'lucide-react';
import { useId } from 'react';
import type { FormEvent, ReactNode } from 'react';
import BrandLogo from '@/components/brand-logo';
import { FormErrorSummary } from '@/components/forms/form-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type SignatureDocument = { kind: string; label: string; received: boolean };

type Company = {
    legal_name: string;
    trade_name: string | null;
    email: string | null;
    phone: string | null;
} | null;

export default function MunicipalSignature(
    props:
        | {
              company: Company;
              unavailable: string;
          }
        | {
              company: Company;
              unavailable?: undefined;
              token: string;
              procedure: {
                  label: string;
                  municipality: string;
                  site: string | null;
              };
              documents: SignatureDocument[];
              completed: boolean;
              expiresAt: string;
              maxKilobytes: number;
          },
) {
    const { company } = props;
    const name = company?.trade_name || company?.legal_name || 'Arevantes';
    const contact = (
        <>
            contacta con {name}
            {company?.phone && ' en el ' + company.phone}
            {company?.email && ' o en ' + company.email}.
        </>
    );

    return (
        <>
            <Head title="Documentos para firmar" />
            <main className="min-h-screen bg-background text-foreground">
                <header className="border-b">
                    <div className="mx-auto flex max-w-3xl items-center gap-3 px-4 py-5">
                        <BrandLogo className="h-12" />
                        <span className="sr-only">{name}</span>
                    </div>
                </header>
                {props.unavailable !== undefined ? (
                    <div className="mx-auto grid max-w-3xl gap-4 px-4 py-8">
                        <h1 className="text-2xl font-semibold">
                            Enlace no disponible
                        </h1>
                        <p className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-4 text-sm dark:bg-amber-950/30">
                            <CircleAlert className="mt-0.5 size-5 shrink-0 text-amber-600" />
                            {props.unavailable}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            Para recibir un enlace nuevo, {contact}
                        </p>
                    </div>
                ) : (
                    <SignatureDocuments {...props} name={name}>
                        {contact}
                    </SignatureDocuments>
                )}
            </main>
        </>
    );
}

function SignatureDocuments({
    token,
    procedure,
    documents,
    completed,
    expiresAt,
    maxKilobytes,
    name,
    children,
}: {
    token: string;
    procedure: { label: string; municipality: string; site: string | null };
    documents: SignatureDocument[];
    completed: boolean;
    expiresAt: string;
    maxKilobytes: number;
    name: string;
    children: ReactNode;
}) {
    return (
        <div className="mx-auto grid max-w-3xl gap-6 px-4 py-8">
            <section className="space-y-1">
                <h1 className="text-2xl font-semibold">
                    Documentos para firmar
                </h1>
                <p className="text-sm text-muted-foreground">
                    {procedure.label} · {procedure.municipality}
                    {procedure.site && ' · ' + procedure.site}
                </p>
            </section>

            {completed ? (
                <p className="flex items-center gap-2 rounded-md border border-emerald-300 bg-emerald-50 p-4 text-sm dark:bg-emerald-950/30">
                    <CheckCircle2 className="size-5 text-emerald-600" />
                    Hemos recibido todos los documentos firmados. Gracias:{' '}
                    {name} se encarga de presentarlos.
                </p>
            ) : (
                <ol className="list-decimal space-y-1 pl-5 text-sm">
                    <li>Descarga cada documento: ya está relleno.</li>
                    <li>
                        Revisa los datos y completa lo que queda en blanco
                        (teléfono, correo, fecha y, si procede, cuenta
                        bancaria).
                    </li>
                    <li>
                        Fírmalo a mano y escanéalo, o fírmalo con tu certificado
                        digital (por ejemplo, con AutoFirma).
                    </li>
                    <li>Súbelo aquí en PDF.</li>
                </ol>
            )}

            <ul className="space-y-3">
                {documents.map((document) => (
                    <DocumentRow
                        key={document.kind}
                        document={document}
                        token={token}
                        open={!completed}
                        maxKilobytes={maxKilobytes}
                    />
                ))}
            </ul>

            <p className="text-xs text-muted-foreground">
                Este enlace es personal y caduca el{' '}
                {new Date(expiresAt).toLocaleDateString('es-ES')}. Si tienes
                dudas, {children}
            </p>
        </div>
    );
}

function DocumentRow({
    document,
    token,
    open,
    maxKilobytes,
}: {
    document: SignatureDocument;
    token: string;
    open: boolean;
    maxKilobytes: number;
}) {
    const id = useId();
    const form = useForm<{ file: File | null }>({ file: null });
    const url = '/firmas/' + token + '/' + document.kind;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, { forceFormData: true, preserveScroll: true });
    };

    return (
        <li className="space-y-3 rounded-lg border p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="font-medium">{document.label}</div>
                {document.received ? (
                    <span className="flex items-center gap-1 text-sm text-emerald-700">
                        <CheckCircle2 className="size-4" />
                        Recibido firmado
                    </span>
                ) : (
                    open && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={url}>
                                <Download />
                                Descargar para firmar
                            </a>
                        </Button>
                    )
                )}
            </div>
            {!document.received && open && (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={submit}
                >
                    <FormErrorSummary errors={form.errors} />
                    <div className="min-w-64 flex-1 space-y-1">
                        <Label htmlFor={id}>
                            Documento firmado (PDF, máx.{' '}
                            {Math.round(maxKilobytes / 1024)} MB)
                        </Label>
                        <Input
                            id={id}
                            type="file"
                            accept="application/pdf,.pdf"
                            required
                            onChange={(event) =>
                                form.setData(
                                    'file',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        <Upload />
                        Subir firmado
                    </Button>
                </form>
            )}
        </li>
    );
}
