import '@/../css/billing.css';
import { Head, router, useForm } from '@inertiajs/react';
import { FolderTree, Plus } from 'lucide-react';
import { useState } from 'react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Collection = {
    id: number;
    name: string;
    group: string | null;
    products: number;
    children: number;
};

export default function StoreCollections({
    collections,
}: {
    collections: Collection[];
}) {
    return (
        <>
            <Head title="Colecciones de la tienda" />
            <PageShell>
                <PageHeader
                    title="Colecciones de la tienda"
                    description="Las colecciones son las categorías del escaparate. Cada artículo se asigna a sus colecciones desde su ficha."
                    secondaryNavigation={null}
                    actions={
                        <NameDialog
                            title="Nueva colección"
                            trigger={
                                <Button>
                                    <Plus className="size-4" />
                                    Nueva colección
                                </Button>
                            }
                            url="/store/collections"
                            method="post"
                            initial=""
                        />
                    }
                />
                <div className="overflow-x-auto rounded-md border bg-card">
                    <table className="billing-table">
                        <thead>
                            <tr>
                                <th>Colección</th>
                                <th className="amount">Artículos</th>
                                <th className="amount">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {collections.map((collection) => (
                                <tr key={collection.id}>
                                    <td>
                                        {collection.name}
                                        {collection.group && (
                                            <small>{collection.group}</small>
                                        )}
                                    </td>
                                    <td className="amount">
                                        {collection.products}
                                    </td>
                                    <td className="amount">
                                        <div className="flex items-center justify-end gap-2">
                                            <NameDialog
                                                title="Cambiar nombre"
                                                trigger={
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        Cambiar nombre
                                                    </Button>
                                                }
                                                url={`/store/collections/${collection.id}`}
                                                method="put"
                                                initial={collection.name}
                                            />
                                            {collection.products === 0 &&
                                                collection.children === 0 && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            router.delete(
                                                                `/store/collections/${collection.id}`,
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        Borrar
                                                    </Button>
                                                )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {collections.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <FolderTree className="size-6" />
                            Todavía no hay colecciones.
                        </div>
                    )}
                </div>
            </PageShell>
        </>
    );
}

function NameDialog({
    title,
    trigger,
    url,
    method,
    initial,
}: {
    title: string;
    trigger: React.ReactNode;
    url: string;
    method: 'post' | 'put';
    initial: string;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: initial });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(method, url, {
                            preserveScroll: true,
                            onSuccess: () => {
                                setOpen(false);

                                if (method === 'post') {
                                    form.reset();
                                }
                            },
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>
                            Es el nombre que ven los clientes en el escaparate.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`collection-name-${url}`}>Nombre</Label>
                        <Input
                            id={`collection-name-${url}`}
                            required
                            maxLength={120}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        {form.errors.name && (
                            <p className="text-sm text-destructive">
                                {form.errors.name}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
