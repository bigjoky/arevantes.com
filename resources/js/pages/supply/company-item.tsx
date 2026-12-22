import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageShell } from '@/components/page-shell';
import {
    DeleteItemDialog,
    EditItemDialog,
    eventLabels,
    ItemEventDialog,
    kindLabels,
    statusLabels,
} from '@/components/supply/company-items';
import type {
    CompanyItem,
    ItemOptions,
} from '@/components/supply/company-items';
import { date, money, Panel, qty } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';

type Event = {
    id: number;
    type: string;
    date: string;
    quantity: string | null;
    holder: string | null;
    notes: string | null;
    creator: string | null;
};

export default function CompanyItemShow({
    item,
    events,
    actions,
    deletable,
    ...options
}: ItemOptions & {
    item: CompanyItem;
    events: Event[];
    actions: string[];
    deletable: boolean;
}) {
    const invoice = options.invoices.find((row) => row.value === item.invoice);
    const details: [string, string | null][] = [
        ['Tipo', kindLabels[item.kind]],
        ['Estado', statusLabels[item.status]],
        ['Quién lo tiene', item.holder],
        ['Dónde se guarda', item.location],
        ['Marca', item.brand],
        ['Modelo', item.model],
        ['Número de serie', item.serial_number],
        ...(item.kind === 'material'
            ? ([
                  ['Cantidad comprada', qty(item.quantity)],
                  ['Cantidad que queda', qty(item.remaining_quantity)],
              ] as [string, string][])
            : []),
        ['Notas', item.notes],
    ];

    return (
        <>
            <Head title={item.name} />
            <PageShell className="supply-workspace">
                <PageHeader
                    title={item.name}
                    description={item.code}
                    primaryAction={
                        <EditItemDialog
                            key={JSON.stringify(item)}
                            item={item}
                            options={options}
                        />
                    }
                    secondaryActions={
                        <Button variant="outline" asChild>
                            <Link href="/company-items">
                                Volver a herramientas y equipos
                            </Link>
                        </Button>
                    }
                />
                <div className="flex flex-wrap gap-2">
                    {actions.map((type) => (
                        <ItemEventDialog
                            key={type}
                            type={type}
                            item={item}
                            options={options}
                        />
                    ))}
                    {deletable && <DeleteItemDialog item={item} />}
                </div>
                <div className="supply-detail-grid">
                    <Panel title="Ficha">
                        <dl>
                            {details.map(([label, value]) => (
                                <div key={label}>
                                    <dt>{label}</dt>
                                    <dd>{value ?? '—'}</dd>
                                </div>
                            ))}
                        </dl>
                    </Panel>
                    <Panel title="Compra">
                        <dl>
                            <div>
                                <dt>Fecha de compra</dt>
                                <dd>{date(item.purchased_on)}</dd>
                            </div>
                            <div>
                                <dt>Proveedor</dt>
                                <dd>
                                    {item.supplier ?? item.vendor_name ?? '—'}
                                </dd>
                            </div>
                            <div>
                                <dt>Garantía hasta</dt>
                                <dd>{date(item.warranty_until)}</dd>
                            </div>
                            {options.finance && (
                                <>
                                    <div>
                                        <dt>Precio por unidad sin IVA (€)</dt>
                                        <dd>
                                            {item.unit_cost === null
                                                ? '—'
                                                : money(item.unit_cost)}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>Factura o tique</dt>
                                        <dd>
                                            {invoice ? (
                                                <Link
                                                    className="underline"
                                                    href={invoice.url}
                                                >
                                                    {invoice.number}
                                                </Link>
                                            ) : (
                                                'Sin factura enlazada'
                                            )}
                                        </dd>
                                    </div>
                                </>
                            )}
                        </dl>
                    </Panel>
                </div>
                <Panel title="Historial">
                    <div className="supply-table-wrap">
                        <table className="supply-table">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Movimiento</th>
                                    <th>Persona</th>
                                    <th>Notas</th>
                                    <th>Registrado por</th>
                                </tr>
                            </thead>
                            <tbody>
                                {events.map((event) => (
                                    <tr key={event.id}>
                                        <td data-label="Fecha">
                                            {date(event.date)}
                                        </td>
                                        <td data-label="Movimiento">
                                            <span>
                                                {eventLabels[event.type]}
                                            </span>
                                            {event.quantity &&
                                                item.kind === 'material' && (
                                                    <small>
                                                        {qty(event.quantity)}
                                                    </small>
                                                )}
                                        </td>
                                        <td data-label="Persona">
                                            {event.holder ?? '—'}
                                        </td>
                                        <td data-label="Notas">
                                            {event.notes ?? '—'}
                                        </td>
                                        <td data-label="Registrado por">
                                            {event.creator ?? '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Panel>
            </PageShell>
        </>
    );
}
