import '@/../css/billing.css';
import { Head, Link, router } from '@inertiajs/react';
import { Building2, ExternalLink, Search, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

type Customer = {
    id: number;
    name: string;
    company_name: string | null;
    tax_identifier: string | null;
    email: string;
    phone: string | null;
    requested: boolean;
    business: boolean;
    notified_at: string | null;
    has_customer: boolean;
    orders: number;
    spent: number;
    created_at: string | null;
    panel_url: string | null;
};

const filters: Record<string, string> = {
    pending: 'Piden cuenta de empresa',
    business: 'Empresas',
    retail: 'Particulares',
    all: 'Todos',
};
const money = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });

export default function StoreCustomers({
    customers,
    counts,
    filter,
    search,
    mailEnabled,
}: {
    customers: Customer[];
    counts: Record<string, number>;
    filter: string;
    search: string;
    mailEnabled: boolean;
}) {
    const [query, setQuery] = useState(search);
    const visit = (params: Record<string, string>) =>
        router.get(
            '/store/customers',
            { filter, search: query, ...params },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title="Clientes de la tienda" />
            <PageShell>
                <PageHeader
                    title="Clientes de la tienda"
                    description="Compradores registrados en Suministros Arevantes. La cuenta de empresa les muestra precios sin IVA y las tarifas de empresa."
                    secondaryNavigation={null}
                />
                {!mailEnabled && (
                    <p className="rounded-md border bg-muted/40 px-3 py-2 text-sm text-muted-foreground">
                        Los correos a clientes están desactivados: al conceder
                        una cuenta de empresa no se envía el aviso hasta que se
                        activen.
                    </p>
                )}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <nav className="billing-tabs flex-1 !px-0">
                        {Object.entries(filters).map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/store/customers?filter=${key}${search ? `&search=${encodeURIComponent(search)}` : ''}`}
                                aria-current={
                                    filter === key ? 'page' : undefined
                                }
                                preserveScroll
                            >
                                {label} ({counts[key] ?? 0})
                            </Link>
                        ))}
                    </nav>
                    <form
                        className="relative w-full sm:w-72"
                        onSubmit={(event) => {
                            event.preventDefault();
                            visit({});
                        }}
                    >
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            aria-label="Buscar clientes"
                            placeholder="Nombre, empresa, NIF o correo"
                            className="pl-9"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                        />
                    </form>
                </div>
                <div className="overflow-x-auto rounded-md border bg-card">
                    <table className="billing-table">
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>NIF</th>
                                <th>Contacto</th>
                                <th className="amount">Pedidos</th>
                                <th>Cuenta</th>
                                <th className="amount">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {customers.map((customer) => (
                                <CustomerRow
                                    key={customer.id}
                                    customer={customer}
                                />
                            ))}
                        </tbody>
                    </table>
                    {customers.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <UsersRound className="size-6" />
                            No hay clientes en esta vista.
                        </div>
                    )}
                </div>
            </PageShell>
        </>
    );
}

function CustomerRow({ customer }: { customer: Customer }) {
    return (
        <tr>
            <td>
                {customer.company_name || customer.name}
                {customer.company_name && <small>{customer.name}</small>}
            </td>
            <td>{customer.tax_identifier ?? '—'}</td>
            <td>
                {customer.email}
                {customer.phone && <small>{customer.phone}</small>}
            </td>
            <td className="amount">
                {customer.orders}
                {customer.orders > 0 && <small>{money(customer.spent)}</small>}
            </td>
            <td>
                {customer.business ? (
                    <span className="billing-state billing-state-paid">
                        Empresa
                    </span>
                ) : customer.requested ? (
                    <span className="billing-state billing-state-pending">
                        Pide cuenta de empresa
                    </span>
                ) : (
                    <span className="billing-state">Particular</span>
                )}
                {customer.business && customer.notified_at && (
                    <small>
                        Avisado el{' '}
                        {new Date(customer.notified_at).toLocaleDateString(
                            'es-ES',
                        )}
                    </small>
                )}
            </td>
            <td className="amount">
                <div className="flex items-center justify-end gap-2">
                    {customer.has_customer && (
                        <BusinessAction customer={customer} />
                    )}
                    {customer.panel_url && (
                        <Button variant="ghost" size="sm" asChild>
                            <Link
                                href={customer.panel_url}
                                aria-label={`Ficha completa de ${customer.company_name || customer.name}`}
                            >
                                Ficha
                                <ExternalLink className="size-3.5" />
                            </Link>
                        </Button>
                    )}
                </div>
            </td>
        </tr>
    );
}

function BusinessAction({ customer }: { customer: Customer }) {
    const [processing, setProcessing] = useState(false);
    const name = customer.company_name || customer.name;
    const url = `/store/customers/${customer.id}/business`;
    const options = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };

    if (!customer.business) {
        return (
            <Button
                size="sm"
                variant={customer.requested ? 'default' : 'outline'}
                disabled={processing}
                onClick={() => router.post(url, {}, options)}
            >
                <Building2 className="size-3.5" />
                Conceder cuenta de empresa
            </Button>
        );
    }

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline" disabled={processing}>
                    Retirar cuenta de empresa
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Retirar la cuenta de empresa</DialogTitle>
                    <DialogDescription>
                        {name} volverá a ver precios con IVA y dejará de tener
                        las tarifas y descuentos de empresa. Se puede volver a
                        conceder cuando quieras.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">Cancelar</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button
                            variant="destructive"
                            onClick={() => router.delete(url, options)}
                        >
                            Retirar
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
