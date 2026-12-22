import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { PageHeader, PageShell } from '@/components/page-shell';
import {
    kindLabels,
    RegisterPurchaseDialog,
    statusLabels,
} from '@/components/supply/company-items';
import type {
    CompanyItem,
    ItemOptions,
} from '@/components/supply/company-items';
import {
    date,
    Empty,
    Filters,
    money,
    Pagination,
    qty,
} from '@/components/supply/workspace';
import type { Page } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';

type PendingExpense = {
    id: number;
    number: string;
    date: string;
    vendor: string | null;
    category: string;
    subtotal: string;
    currency: string;
};
type Props = ItemOptions & {
    view: 'items' | 'pending';
    filters: Record<string, string>;
    items: Page<CompanyItem> | null;
    pending: Page<PendingExpense> | null;
    summary: {
        in_use: number;
        assigned: number;
        repair: number;
        cost: number | null;
        missing_invoice: number | null;
        pending_expenses: number | null;
    };
    years: number[];
};

export default function CompanyItems({
    view,
    filters,
    items,
    pending,
    summary,
    years,
    ...options
}: Props) {
    const tabs: [string, string, boolean, number | null][] = [
        ['/company-items', 'Todo', view === 'items' && !filters.invoice, null],
        ...(options.finance
            ? ([
                  [
                      '/company-items?view=pending',
                      'Gastos por revisar',
                      view === 'pending',
                      summary.pending_expenses,
                  ],
                  [
                      '/company-items?invoice=missing',
                      'Sin factura',
                      view === 'items' && filters.invoice === 'missing',
                      summary.missing_invoice,
                  ],
              ] as [string, string, boolean, number | null][])
            : []),
    ];

    return (
        <>
            <Head title="Herramientas y equipos" />
            <PageShell className="supply-workspace">
                <PageHeader
                    title="Herramientas y equipos"
                    description="Lo que la empresa compra para uso propio: qué hay, quién lo tiene y con qué factura se compró."
                    primaryAction={
                        <RegisterPurchaseDialog
                            options={options}
                            trigger={
                                <Button>
                                    <Plus className="size-4" />
                                    Registrar compra
                                </Button>
                            }
                        />
                    }
                    secondaryActions={
                        options.finance && (
                            <Button variant="outline" asChild>
                                <Link href="/billing/supplier-invoices/new">
                                    Registrar factura
                                </Link>
                            </Button>
                        )
                    }
                />
                <dl className="flex flex-wrap gap-x-8 gap-y-3 text-sm">
                    {(
                        [
                            ['En la empresa', summary.in_use],
                            ['Entregado', summary.assigned],
                            ['En reparación', summary.repair],
                            ...(summary.cost === null
                                ? []
                                : [
                                      [
                                          'Coste de compra sin IVA',
                                          money(summary.cost),
                                      ],
                                  ]),
                        ] as [string, string | number][]
                    ).map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-lg font-semibold">{value}</dd>
                        </div>
                    ))}
                </dl>
                <nav
                    className="supply-tabs"
                    aria-label="Herramientas y equipos"
                >
                    {tabs.map(([href, label, active, count]) => (
                        <Link
                            key={href}
                            href={href}
                            aria-current={active ? 'page' : undefined}
                        >
                            <span>{label}</span>
                            {count ? ` (${count})` : ''}
                        </Link>
                    ))}
                </nav>
                {view === 'pending' && pending ? (
                    <PendingExpenses page={pending} options={options} />
                ) : (
                    items && (
                        <>
                            <ItemFilters
                                filters={filters}
                                years={years}
                                options={options}
                            />
                            <ItemTable page={items} finance={options.finance} />
                        </>
                    )
                )}
            </PageShell>
        </>
    );
}

function ItemFilters({
    filters,
    years,
    options,
}: {
    filters: Record<string, string>;
    years: number[];
    options: ItemOptions;
}) {
    return (
        <Filters
            url="/company-items"
            filters={filters}
            placeholder="Buscar por nombre, código, marca o serie..."
        >
            {filters.invoice && (
                <input type="hidden" name="invoice" value={filters.invoice} />
            )}
            <label>
                Tipo
                <select name="kind" defaultValue={filters.kind ?? ''}>
                    <option value="">Todos</option>
                    {Object.entries(kindLabels).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Estado
                <select name="status" defaultValue={filters.status ?? ''}>
                    <option value="">Todos</option>
                    {Object.entries(statusLabels).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Quién lo tiene
                <select name="holder" defaultValue={filters.holder ?? ''}>
                    <option value="">Todos</option>
                    {options.users.map((user) => (
                        <option key={user.id} value={user.id}>
                            {user.name}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Año de compra
                <select name="year" defaultValue={filters.year ?? ''}>
                    <option value="">Todos</option>
                    {years.map((year) => (
                        <option key={year} value={year}>
                            {year}
                        </option>
                    ))}
                </select>
            </label>
        </Filters>
    );
}

function ItemTable({
    page,
    finance,
}: {
    page: Page<CompanyItem>;
    finance: boolean;
}) {
    return (
        <section className="supply-panel">
            {page.data.length ? (
                <div className="supply-table-wrap">
                    <table className="supply-table">
                        <thead>
                            <tr>
                                <th>Artículo</th>
                                <th>Tipo</th>
                                <th>Estado</th>
                                <th>Dónde está</th>
                                <th>Compra</th>
                                <th>Cantidad</th>
                                {finance && <th>Precio sin IVA</th>}
                                {finance && <th>Factura</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {page.data.map((item) => (
                                <tr key={item.id}>
                                    <td data-label="Artículo">
                                        <Link
                                            href={`/company-items/${item.id}`}
                                        >
                                            {item.name}
                                        </Link>
                                        <small>
                                            {[item.code, item.brand, item.model]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </small>
                                    </td>
                                    <td data-label="Tipo">
                                        {kindLabels[item.kind]}
                                    </td>
                                    <td data-label="Estado">
                                        {statusLabels[item.status]}
                                    </td>
                                    <td data-label="Dónde está">
                                        {item.holder ?? item.location ?? '—'}
                                    </td>
                                    <td data-label="Compra">
                                        {date(item.purchased_on)}
                                        <small>
                                            {item.supplier ?? item.vendor_name}
                                        </small>
                                    </td>
                                    <td data-label="Cantidad">
                                        {qty(item.remaining_quantity)}
                                    </td>
                                    {finance && (
                                        <td data-label="Precio sin IVA">
                                            {item.unit_cost === null
                                                ? '—'
                                                : money(item.unit_cost)}
                                        </td>
                                    )}
                                    {finance && (
                                        <td data-label="Factura">
                                            {item.invoice
                                                ? 'Enlazada'
                                                : 'Falta'}
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <Empty>No hay artículos que mostrar.</Empty>
            )}
            <Pagination page={page} />
        </section>
    );
}

function PendingExpenses({
    page,
    options,
}: {
    page: Page<PendingExpense>;
    options: ItemOptions;
}) {
    return (
        <section className="supply-panel">
            <p className="p-4 text-sm text-muted-foreground">
                Gastos de herramientas, materiales o inmovilizado que todavía no
                tienen ficha. Crea la ficha de lo comprado o quítalos de la
                lista si no hace falta; el gasto no cambia.
            </p>
            {page.data.length ? (
                <div className="supply-table-wrap">
                    <table className="supply-table">
                        <thead>
                            <tr>
                                <th>Gasto</th>
                                <th>Fecha</th>
                                <th>Proveedor</th>
                                <th>Categoría</th>
                                <th>Base imponible</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {page.data.map((expense) => (
                                <tr key={expense.id}>
                                    <td data-label="Gasto">
                                        <Link href={`/expenses/${expense.id}`}>
                                            {expense.number}
                                        </Link>
                                    </td>
                                    <td data-label="Fecha">
                                        {date(expense.date)}
                                    </td>
                                    <td data-label="Proveedor">
                                        {expense.vendor ?? '—'}
                                    </td>
                                    <td data-label="Categoría">
                                        {expense.category}
                                    </td>
                                    <td data-label="Base imponible">
                                        {expense.currency === 'EUR'
                                            ? money(expense.subtotal)
                                            : `${expense.subtotal} ${expense.currency}`}
                                    </td>
                                    <td data-label="Acciones">
                                        <div className="flex flex-wrap gap-2">
                                            <RegisterPurchaseDialog
                                                options={options}
                                                invoice={options.invoices.find(
                                                    (row) =>
                                                        row.value ===
                                                        `expense:${expense.id}`,
                                                )}
                                                trigger={
                                                    <Button size="sm">
                                                        Crear ficha
                                                    </Button>
                                                }
                                            />
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(
                                                        `/company-items/expenses/${expense.id}/dismiss`,
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                No hace falta
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <Empty>No queda ningún gasto por revisar.</Empty>
            )}
            <Pagination page={page} />
        </section>
    );
}
