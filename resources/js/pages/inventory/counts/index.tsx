import { Form, Head, Link } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import CountSchedule from '@/components/supply/count-schedule';
import type {
    CountWarehouse,
    Schedule,
} from '@/components/supply/count-schedule';
import { Button } from '@/components/ui/button';

type Person = { id: number; name: string } | null;
type Count = {
    id: number;
    number: string;
    origin: 'scheduled' | 'manual' | null;
    status: string;
    started_at: string;
    due_on: string | null;
    lines_count: number;
    /** Null mientras se cuenta: el recuento es ciego. */
    discrepancy_lines_count: number | null;
    warehouse: { name: string };
    creator: Person;
    assignee: Person;
    submitter: Person;
    movement: { number: string } | null;
};
type Props = {
    tab: 'review' | 'open' | 'history' | 'schedule';
    overdue: boolean;
    totals: Record<string, number>;
    counts: {
        data: Count[];
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
    warehouses: CountWarehouse[];
    schedule: Schedule | null;
};

const tabs = [
    ['review', 'Por confirmar'],
    ['open', 'Abiertos'],
    ['history', 'Historial'],
    ['schedule', 'Periodicidad'],
] as const;
const statuses: Record<string, string> = {
    draft: 'Completo, en la web',
    pending: 'Por contar',
    recount: 'Se está repasando',
    review: 'Por confirmar',
    posted: 'Cerrado',
    cancelled: 'Cancelado',
};
const origins: Record<string, string> = {
    scheduled: 'Programado',
    manual: 'Por iniciativa propia',
};
const day = (value: string) => new Date(value).toLocaleDateString('es-ES');

export default function StockCountsIndex(props: Props) {
    const { tab, totals, counts, overdue } = props;

    return (
        <>
            <Head title="Recuentos" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-xl font-semibold">Recuentos</h1>
                    <p className="text-sm text-muted-foreground">
                        Quien cuenta no ve lo esperado. Las existencias no
                        cambian hasta que confirmas las diferencias.
                    </p>
                </header>
                <nav
                    className="flex flex-wrap gap-x-6 border-b text-sm"
                    aria-label="Recuentos"
                >
                    {tabs.map(([key, label]) => (
                        <Link
                            key={key}
                            href={`/inventory/counts?tab=${key}`}
                            aria-current={tab === key ? 'page' : undefined}
                            className={`-mb-px border-b-2 py-2 ${tab === key ? 'border-foreground font-medium' : 'border-transparent text-muted-foreground'}`}
                        >
                            {label}
                            {key in totals &&
                                key !== 'history' &&
                                ` (${totals[key]})`}
                        </Link>
                    ))}
                </nav>
                {props.schedule ? (
                    <CountSchedule
                        schedule={props.schedule}
                        warehouses={props.warehouses}
                    />
                ) : (
                    <>
                        {tab === 'open' && !overdue && (
                            <FullCount warehouses={props.warehouses} />
                        )}
                        {overdue && (
                            <p className="text-sm">
                                Solo los que han pasado de fecha.{' '}
                                <Link
                                    href="/inventory/counts?tab=open"
                                    className="underline"
                                >
                                    Ver todos los abiertos
                                </Link>
                            </p>
                        )}
                        <CountList rows={counts?.data ?? []} />
                        {(counts?.prev_page_url || counts?.next_page_url) && (
                            <div className="flex gap-2">
                                {counts.prev_page_url && (
                                    <Button variant="outline" asChild>
                                        <Link href={counts.prev_page_url}>
                                            Anteriores
                                        </Link>
                                    </Button>
                                )}
                                {counts.next_page_url && (
                                    <Button variant="outline" asChild>
                                        <Link href={counts.next_page_url}>
                                            Siguientes
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

function CountList({ rows }: { rows: Count[] }) {
    if (rows.length === 0) {
        return (
            <div className="flex flex-col items-center gap-2 border-y py-14 text-sm text-muted-foreground">
                <ClipboardList className="size-6" />
                No hay recuentos aquí.
            </div>
        );
    }

    return (
        <ul className="divide-y border-y">
            {rows.map((count) => {
                const person =
                    count.submitter ?? count.assignee ?? count.creator;

                return (
                    <li key={count.id}>
                        <Link
                            href={`/inventory/counts/${count.id}`}
                            className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm hover:bg-muted"
                        >
                            <span>
                                <span className="font-medium">
                                    {count.warehouse.name} · {count.number}
                                </span>
                                <span className="block text-muted-foreground">
                                    {[
                                        count.origin && origins[count.origin],
                                        person?.name ?? 'Sin asignar',
                                        day(count.started_at),
                                        count.due_on &&
                                            `vence el ${day(count.due_on)}`,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </span>
                            <span className="text-right">
                                {statuses[count.status] ?? count.status}
                                <span className="block text-muted-foreground">
                                    {count.lines_count} productos
                                    {count.discrepancy_lines_count !== null &&
                                        count.status !== 'draft' &&
                                        ` · ${count.discrepancy_lines_count} con diferencias`}
                                </span>
                            </span>
                        </Link>
                    </li>
                );
            })}
        </ul>
    );
}

/** El recuento completo de siempre, que se rellena en la web. */
function FullCount({ warehouses }: { warehouses: CountWarehouse[] }) {
    const field = 'h-9 rounded-md border bg-transparent px-3';

    return (
        <details className="text-sm">
            <summary className="cursor-pointer font-medium">
                Hacer un recuento completo en la web
            </summary>
            <Form
                action="/inventory/counts"
                method="post"
                className="mt-4 flex flex-wrap items-end gap-3"
            >
                <label className="grid gap-1">
                    Almacén
                    <select name="warehouse_id" required className={field}>
                        {warehouses.map((warehouse) => (
                            <option key={warehouse.id} value={warehouse.id}>
                                {warehouse.name} ({warehouse.code})
                            </option>
                        ))}
                    </select>
                </label>
                <label className="grid gap-1">
                    Qué se cuenta
                    <select name="mode" required className={field}>
                        <option value="quantity">Cantidades</option>
                        <option value="serial">Números de serie</option>
                    </select>
                </label>
                <label className="grid gap-1">
                    Notas
                    <input name="notes" className={field} />
                </label>
                <Button variant="outline">Empezar</Button>
            </Form>
            <p className="mt-2 text-muted-foreground">
                Incluye todos los productos y muestra lo esperado. Si las
                existencias cambian antes de cerrarlo, hay que empezar otro.
            </p>
        </details>
    );
}

StockCountsIndex.layout = {
    breadcrumbs: [
        { title: 'Supply', href: '/inventory' },
        { title: 'Stock counts', href: '/inventory/counts' },
    ],
};
