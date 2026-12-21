import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

const date = (value: string | null) =>
    value ? new Date(value).toLocaleDateString('es-ES') : null;

export default function StoreLegalSettings({
    terms,
    termsUpdatedAt,
    withdrawal,
    withdrawalUpdatedAt,
    storeBase,
}: {
    terms: string;
    termsUpdatedAt: string | null;
    withdrawal: string;
    withdrawalUpdatedAt: string | null;
    storeBase: string;
}) {
    const form = useForm({ terms, withdrawal });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put('/store/opening/legal', { preserveScroll: true });
    };
    const fields = [
        {
            key: 'terms' as const,
            title: 'Condiciones de venta',
            path: 'condiciones',
            updated: date(termsUpdatedAt),
        },
        {
            key: 'withdrawal' as const,
            title: 'Desistimiento y devoluciones',
            path: 'desistimiento',
            updated: date(withdrawalUpdatedAt),
        },
    ];

    return (
        <>
            <Head title="Textos legales de la tienda" />
            <PageShell mode="focused">
                <PageHeader
                    title="Textos legales de la tienda"
                    description="El comprador los acepta antes de pagar y se enlazan en el pie de la tienda. Mientras falte alguno, no se puede pagar. Aviso legal, privacidad y cookies son los de la web principal."
                    secondaryNavigation={null}
                />
                <form onSubmit={submit} className="grid gap-6">
                    {fields.map((field) => (
                        <div key={field.key} className="grid gap-1.5">
                            <Label htmlFor={`legal-${field.key}`}>
                                {field.title}
                            </Label>
                            <Textarea
                                id={`legal-${field.key}`}
                                rows={14}
                                value={form.data[field.key]}
                                onChange={(event) =>
                                    form.setData(field.key, event.target.value)
                                }
                            />
                            <p className="m-0 text-xs text-muted-foreground">
                                {field.updated ? (
                                    <>
                                        {`Publicado el ${field.updated}. `}
                                        <a
                                            href={`${storeBase}/${field.path}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="underline"
                                        >
                                            Ver en la tienda
                                        </a>
                                        .
                                    </>
                                ) : (
                                    'Sin publicar.'
                                )}{' '}
                                Texto sin formato: deja una línea en blanco
                                entre párrafos. Si cambias el texto, cambia la
                                fecha de la versión que acepta el comprador.
                            </p>
                            <InputError message={form.errors[field.key]} />
                        </div>
                    ))}
                    <div className="flex gap-3">
                        <Button type="submit" disabled={form.processing}>
                            Guardar textos
                        </Button>
                        <Button asChild type="button" variant="outline">
                            <Link href="/store/opening">
                                Volver a la apertura
                            </Link>
                        </Button>
                    </div>
                </form>
            </PageShell>
        </>
    );
}
