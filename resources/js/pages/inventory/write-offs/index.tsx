import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, Download, PackageX, Undo2 } from 'lucide-react';
import { PageHeader, PageShell } from '@/components/page-shell';
import {
    Empty,
    Filters,
    Pagination,
    date,
    money,
    qty,
} from '@/components/supply/workspace';
import type { Page } from '@/components/supply/workspace';
import { Button } from '@/components/ui/button';
import {
    writeOffReasonLabels,
    writeOffStatusLabels,
} from '@/lib/supply/write-offs';
import type { WriteOffStatus } from '@/lib/supply/write-offs';

type Row = {
    id: number;
    number: string;
    occurred_on: string;
    status: WriteOffStatus;
    reason: string;
    quantity: string;
    total_cost: string | null;
    attachments_count: number;
    product: { id: number; sku: string | null; name: string };
    quarantine_warehouse: { id: number; name: string };
    reporter: { id: number; name: string } | null;
};
type Bucket = { records: number; units: number; value: number };

export default function WriteOffsIndex({
    filters,
    writeOffs,
    summary,
    threshold,
}: {
    filters: Record<string, string>;
    writeOffs: Page<Row>;
    summary: {
        quarantined: Bucket;
        written_off: Bucket;
        released: Bucket;
        recovered: number;
    };
    threshold: string;
}) {
    const exportUrl =
        '/inventory/write-offs/export?' +
        new URLSearchParams(filters).toString();
    const kpis = [
        ['En cuarentena', summary.quarantined, AlertTriangle],
        ['Dadas de baja', summary.written_off, PackageX],
        ['Recuperadas', summary.released, Undo2],
    ] as const;

    return (
        <>
            <Head title="Mermas" />
            <PageShell className="supply-workspace">
                <PageHeader
                    title="Mermas"
                    description="Material roto, defectuoso o perdido: cuarentena, baja justificada y reclamaciones."
                    secondaryActions={
                        <Button asChild variant="outline">
                            <a href={exportUrl}>
                                <Download aria-hidden="true" /> Exportar
                                registro
                            </a>
                        </Button>
                    }
                    primaryAction={
                        <Button asChild>
                            <Link href="/inventory/write-offs/create">
                                Registrar merma
                            </Link>
                        </Button>
                    }
                />
                <div className="supply-kpis write-off-kpis">
                    {kpis.map(([label, bucket, Icon]) => (
                        <article className="supply-kpi" key={label}>
                            <Icon aria-hidden="true" />
                            <div>
                                <span>{label}</span>
                                <strong>{money(bucket.value)}</strong>
                                <small>
                                    {bucket.records} registros ·{' '}
                                    {qty(bucket.units)} uds.
                                </small>
                            </div>
                        </article>
                    ))}
                    <article className="supply-kpi">
                        <Undo2 aria-hidden="true" />
                        <div>
                            <span>Recuperado por reclamaciones</span>
                            <strong>{money(summary.recovered)}</strong>
                            <small>Seguros, proveedores y transportistas</small>
                        </div>
                    </article>
                </div>
                <Filters
                    url="/inventory/write-offs"
                    filters={filters}
                    placeholder="Buscar número o producto..."
                >
                    <label>
                        Estado
                        <select
                            name="status"
                            defaultValue={filters.status ?? ''}
                        >
                            <option value="">Todos</option>
                            {Object.entries(writeOffStatusLabels).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                    <label>
                        Motivo
                        <select
                            name="reason"
                            defaultValue={filters.reason ?? ''}
                        >
                            <option value="">Todos</option>
                            {Object.entries(writeOffReasonLabels).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                    <label>
                        Desde
                        <input
                            type="date"
                            name="from"
                            defaultValue={filters.from ?? ''}
                        />
                    </label>
                    <label>
                        Hasta
                        <input
                            type="date"
                            name="to"
                            defaultValue={filters.to ?? ''}
                        />
                    </label>
                </Filters>
                <section className="supply-panel">
                    {writeOffs.data.length ? (
                        <div className="supply-table-wrap">
                            <table className="supply-table">
                                <thead>
                                    <tr>
                                        <th>Número</th>
                                        <th>Fecha</th>
                                        <th>Producto</th>
                                        <th>Cantidad</th>
                                        <th>Valor</th>
                                        <th>Motivo</th>
                                        <th>Cuarentena</th>
                                        <th>Evidencias</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {writeOffs.data.map((row) => (
                                        <tr key={row.id}>
                                            <td>
                                                <Link
                                                    href={`/inventory/write-offs/${row.id}`}
                                                >
                                                    {row.number}
                                                </Link>
                                            </td>
                                            <td>{date(row.occurred_on)}</td>
                                            <td>
                                                {row.product.name}
                                                {row.product.sku && (
                                                    <small className="block text-muted-foreground">
                                                        {row.product.sku}
                                                    </small>
                                                )}
                                            </td>
                                            <td>{qty(row.quantity)}</td>
                                            <td>
                                                {row.total_cost === null
                                                    ? 'Sin coste'
                                                    : money(row.total_cost)}
                                            </td>
                                            <td>
                                                {writeOffReasonLabels[
                                                    row.reason
                                                ] ?? row.reason}
                                            </td>
                                            <td>
                                                {row.quarantine_warehouse.name}
                                            </td>
                                            <td>{row.attachments_count}</td>
                                            <td>
                                                <span
                                                    className={`write-off-status ${row.status}`}
                                                >
                                                    {writeOffStatusLabels[
                                                        row.status
                                                    ] ?? row.status}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <Empty>
                            No hay mermas registradas con estos filtros.
                        </Empty>
                    )}
                    <Pagination page={writeOffs} />
                </section>
                <p className="supply-note">
                    Las bajas de más de {money(threshold)} requieren aprobación.
                    El registro no genera asientos: las compras ya se cargan a
                    la cuenta 600 y la pérdida se reflejará en la variación de
                    existencias del cierre. Exporta el registro del periodo como
                    justificante para la asesoría.
                </p>
            </PageShell>
        </>
    );
}
