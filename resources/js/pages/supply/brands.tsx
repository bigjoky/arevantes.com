import '@/../css/billing.css';
import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Tag } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Filters } from '@/components/supply/workspace';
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

type Brand = {
    id: number;
    name: string;
    logo: string | null;
    products: number;
};

type BrandOption = { id: number; name: string };

export default function ProductBrands({
    brands,
    options,
    filters,
}: {
    brands: Brand[];
    options: BrandOption[];
    filters: { search: string };
}) {
    return (
        <>
            <Head title="Marcas" />
            <PageShell>
                <PageHeader
                    title="Marcas"
                    description="Una sola lista para el catálogo y la tienda. El logotipo se ve en la ficha de los artículos de la tienda."
                    primaryAction={
                        <NameDialog
                            title="Nueva marca"
                            trigger={
                                <Button>
                                    <Plus className="size-4" />
                                    Nueva marca
                                </Button>
                            }
                            url="/catalog/brands"
                            method="post"
                            initial=""
                        />
                    }
                />
                <Filters
                    url="/catalog/brands"
                    filters={filters}
                    placeholder="Buscar marcas..."
                />
                <div className="overflow-x-auto rounded-md border bg-card">
                    <table className="billing-table">
                        <thead>
                            <tr>
                                <th>Marca</th>
                                <th className="amount">Artículos</th>
                                <th className="amount">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {brands.map((brand) => (
                                <tr key={brand.id}>
                                    <td>
                                        <div className="flex items-center gap-3">
                                            <span className="flex h-10 w-20 shrink-0 items-center justify-center rounded border bg-white p-1">
                                                {brand.logo ? (
                                                    <img
                                                        src={brand.logo}
                                                        alt=""
                                                        className="max-h-full max-w-full object-contain"
                                                    />
                                                ) : (
                                                    <Tag
                                                        aria-hidden="true"
                                                        className="size-4 text-neutral-400"
                                                    />
                                                )}
                                            </span>
                                            {brand.name}
                                        </div>
                                    </td>
                                    <td className="amount">{brand.products}</td>
                                    <td className="amount">
                                        <div className="flex flex-wrap items-center justify-end gap-2">
                                            <LogoDialog brand={brand} />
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
                                                url={`/catalog/brands/${brand.id}`}
                                                method="put"
                                                initial={brand.name}
                                            />
                                            {options.length > 1 && (
                                                <MergeDialog
                                                    brand={brand}
                                                    options={options}
                                                />
                                            )}
                                            {brand.products === 0 && (
                                                <DeleteDialog brand={brand} />
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {brands.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <Tag className="size-6" />
                            {filters.search
                                ? 'Ninguna marca coincide con la búsqueda.'
                                : 'Todavía no hay marcas.'}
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
    trigger: ReactNode;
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
                            El nombre se cambia también en la tienda.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`brand-name-${url}`}>Nombre</Label>
                        <Input
                            id={`brand-name-${url}`}
                            required
                            maxLength={120}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        {form.errors.name && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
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

function LogoDialog({ brand }: { brand: Brand }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ logo: File | null }>({ logo: null });
    const url = `/catalog/brands/${brand.id}/logo`;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    Logotipo
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(url, {
                            preserveScroll: true,
                            forceFormData: true,
                            onSuccess: () => {
                                form.reset();
                                setOpen(false);
                            },
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Logotipo de {brand.name}</DialogTitle>
                        <DialogDescription>
                            JPG, PNG o WebP de hasta 2 MB. Se muestra sobre
                            fondo blanco.
                        </DialogDescription>
                    </DialogHeader>
                    {brand.logo && (
                        <span className="flex h-28 items-center justify-center rounded-md border bg-white p-3">
                            <img
                                src={brand.logo}
                                alt=""
                                className="max-h-full max-w-full object-contain"
                            />
                        </span>
                    )}
                    <div className="grid gap-1.5">
                        <Label htmlFor={`brand-logo-${brand.id}`}>
                            Archivo
                        </Label>
                        <Input
                            id={`brand-logo-${brand.id}`}
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(event) =>
                                form.setData(
                                    'logo',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                        {form.errors.logo && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {form.errors.logo}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        {brand.logo && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() =>
                                    router.delete(url, {
                                        preserveScroll: true,
                                        onSuccess: () => setOpen(false),
                                    })
                                }
                            >
                                Quitar logotipo
                            </Button>
                        )}
                        <Button
                            type="submit"
                            disabled={!form.data.logo || form.processing}
                        >
                            Guardar logotipo
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function MergeDialog({
    brand,
    options,
}: {
    brand: Brand;
    options: BrandOption[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ into: '' });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    Unir
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(`/catalog/brands/${brand.id}/merge`, {
                            preserveScroll: true,
                            onSuccess: () => setOpen(false),
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Unir {brand.name} con otra</DialogTitle>
                        <DialogDescription>
                            Sus artículos pasan a la marca que elijas y esta se
                            borra. No se puede deshacer.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`brand-merge-${brand.id}`}>
                            Marca que se queda
                        </Label>
                        <select
                            id={`brand-merge-${brand.id}`}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                            required
                            value={form.data.into}
                            onChange={(event) =>
                                form.setData('into', event.target.value)
                            }
                        >
                            <option value="">Elige una marca</option>
                            {options
                                .filter((option) => option.id !== brand.id)
                                .map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                        </select>
                        {form.errors.into && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {form.errors.into}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={!form.data.into || form.processing}
                        >
                            Unir marcas
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DeleteDialog({ brand }: { brand: Brand }) {
    const [open, setOpen] = useState(false);
    const form = useForm({});
    const error = (form.errors as Record<string, string | undefined>).brand;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="ghost">
                    Borrar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Borrar {brand.name}</DialogTitle>
                    <DialogDescription>
                        No tiene artículos. Se borran la marca y su logotipo, y
                        no se puede deshacer.
                    </DialogDescription>
                </DialogHeader>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <DialogFooter>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={form.processing}
                        onClick={() =>
                            form.delete(`/catalog/brands/${brand.id}`, {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            })
                        }
                    >
                        Borrar marca
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
