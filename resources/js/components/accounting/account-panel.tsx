import { Link } from '@inertiajs/react';
import { Pencil, Plus, Trash2, X } from 'lucide-react';
import {
    AccountDialog,
    natureNames,
} from '@/components/accounting/account-dialog';
import type {
    EditableAccount,
    ParentAccount,
} from '@/components/accounting/account-dialog';
import { money } from '@/components/billing/workspace';
import { PaginationBar } from '@/components/page-shell';
import type { PaginationLink } from '@/components/page-shell';
import Form from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import ConfirmSubmit from '@/pages/human-resources/confirm-submit';

export const usageNames: Record<string, string> = {
    people: 'Clientes y personal',
    suppliers: 'Proveedores',
    products: 'Productos y servicios',
    expense_categories: 'Categorías de gasto',
    tax_rates: 'Tipos de IVA',
    expenses: 'Gastos',
    accounting_template_lines: 'Plantillas contables',
    bank_accounts: 'Bancos',
    supplier_payments: 'Pagos',
    bank_financial_products: 'Productos financieros',
    bank_reconciliation_rules: 'Reglas bancarias',
    journal_lines: 'Apuntes contables',
    accounting_account_assignments: 'Asignaciones contables',
    configuration: 'Reglas de cuentas',
};

const sourceNames: Record<string, string> = {
    pgc: 'PGC',
    customized: 'PGC personalizada',
    custom: 'Creada por la empresa',
};

export type SelectedAccount = {
    account: EditableAccount & {
        level: number;
        stored_type?: string;
        source: string;
        debit: string;
        credit: string;
        opening: string;
        balance: string;
    };
    usage: { type: string; count: number; href: string }[];
    children: number;
    canDelete: boolean;
    usageType: string | null;
    usageRows: null | {
        data: { id: number; label: string | null; href: string | null }[];
        links: PaginationLink[];
        total: number;
    };
};

/** Everything about one account beside the chart: balance, use and the actions allowed on it. */
export function AccountPanel({
    selected,
    year,
    closeHref,
    usageHref,
    parents,
    canManage,
    canReclassify,
}: {
    selected: SelectedAccount;
    year: number;
    closeHref: string;
    usageHref: (type: string) => string;
    parents: ParentAccount[];
    canManage: boolean;
    canReclassify: boolean;
}) {
    const { account, usage, usageRows, usageType } = selected;

    return (
        <aside
            className="accounting-account-panel grid content-start gap-4 rounded-lg border p-4"
            aria-label={`Cuenta ${account.code}`}
        >
            <header className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-mono text-sm text-muted-foreground">
                        {account.code}
                    </p>
                    <h2 className="text-lg font-semibold">{account.name}</h2>
                    <p className="text-sm text-muted-foreground">
                        {natureNames[account.type] ?? account.type} ·{' '}
                        {account.is_postable ? 'Admite apuntes' : 'Agrupa'} ·{' '}
                        {account.is_active ? 'Activa' : 'Inactiva'}
                    </p>
                </div>
                <Button variant="ghost" size="icon" asChild>
                    <Link href={closeHref} aria-label="Cerrar" preserveScroll>
                        <X />
                    </Link>
                </Button>
            </header>
            <dl className="grid grid-cols-2 gap-3 text-sm">
                <Detail label="Saldo">{money(account.balance)}</Detail>
                <Detail label="Saldo inicial">{money(account.opening)}</Detail>
                <Detail label="Debe">{money(account.debit)}</Detail>
                <Detail label="Haber">{money(account.credit)}</Detail>
                <Detail label="Cuenta padre">
                    {account.parent_code ?? 'Sin cuenta padre'}
                </Detail>
                <Detail label="Subcuentas">{selected.children}</Detail>
                <Detail label="Origen">
                    {sourceNames[account.source] ?? account.source}
                </Detail>
                <Detail label="Ejercicio">{year}</Detail>
            </dl>
            {account.stored_type && account.stored_type !== account.type && (
                <p className="text-xs text-muted-foreground">
                    Se muestra la naturaleza del PGC; la clasificación guardada
                    y los asientos históricos no se modifican.
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button asChild size="sm">
                    <Link
                        href={`/accounting?area=reports&view=ledger&account=${account.code}&year=${year}`}
                    >
                        Libro Mayor
                    </Link>
                </Button>
                {canReclassify && (
                    <Button asChild size="sm" variant="outline">
                        <Link
                            href={`/accounting/reclassification?account=${account.code}&year=${year}`}
                        >
                            Reclasificar apuntes
                        </Link>
                    </Button>
                )}
                {canManage && (
                    <>
                        <AccountDialog
                            account={account}
                            parents={parents}
                            trigger={
                                <Button size="sm" variant="outline">
                                    <Pencil /> Editar
                                </Button>
                            }
                        />
                        <AccountDialog
                            parent={account}
                            parents={parents}
                            trigger={
                                <Button size="sm" variant="outline">
                                    <Plus /> Subcuenta
                                </Button>
                            }
                        />
                        {selected.canDelete && (
                            <Form
                                action={`/accounting/accounts/${account.id}`}
                                method="delete"
                            >
                                <ConfirmSubmit size="sm" variant="outline">
                                    <Trash2 /> Eliminar
                                </ConfirmSubmit>
                            </Form>
                        )}
                    </>
                )}
            </div>
            <section className="grid gap-2">
                <h3 className="text-sm font-semibold">Dónde se usa</h3>
                {usage.length ? (
                    <ul className="flex flex-wrap gap-2">
                        {usage.map((u) => (
                            <li key={u.type}>
                                <Link
                                    href={
                                        u.type === 'configuration'
                                            ? u.href
                                            : usageHref(u.type)
                                    }
                                    preserveScroll
                                    className={`inline-flex rounded-md border px-2 py-1 text-xs ${usageType === u.type ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted'}`}
                                >
                                    {usageNames[u.type] ?? u.type} · {u.count}
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Sin usos registrados.
                    </p>
                )}
                {usageRows && (
                    <div className="grid gap-1">
                        <ul className="divide-y text-sm">
                            {usageRows.data.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex items-center justify-between gap-3 py-2"
                                >
                                    <span className="min-w-0 truncate">
                                        {row.label || 'Sin denominación'}
                                    </span>
                                    {row.href ? (
                                        <Link
                                            href={row.href}
                                            className="shrink-0 text-primary hover:underline"
                                        >
                                            Abrir
                                        </Link>
                                    ) : (
                                        <span className="shrink-0 text-muted-foreground">
                                            Sin origen
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                        <PaginationBar
                            links={usageRows.links}
                            total={usageRows.total}
                            noun="usos"
                        />
                    </div>
                )}
            </section>
        </aside>
    );
}

function Detail({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}
