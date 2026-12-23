import { Link } from '@inertiajs/react';
import {
    Card,
    Frame,
    NewOrder,
    OrderCards,
    date,
    metricIcons,
} from '@/components/operations/workspace';
import type { Order, Workspace } from '@/components/operations/workspace';
import { useIsMobile } from '@/hooks/use-mobile';
import { activityStatuses, activityTypes } from '@/lib/operations/calendar';

type Item = {
    id: number;
    title: string;
    type: string;
    status: string;
    starts_at: string | null;
    due_at: string | null;
    assigned_user: { name: string } | null;
};
type Props = Pick<Workspace, 'canManage'> & {
    metrics: Record<string, number>;
    today: Order[];
    visits: Item[];
    attention: Order[];
    pending: Order[];
    approved: {
        total: number;
        rows: {
            id: number;
            project_reference: string | null;
            site_name: string | null;
        }[];
    };
    execution: Order[];
    upcoming: Order[];
    tasks: Item[];
    exceptions: {
        id: string;
        title: string;
        detail: string;
        href: string;
        severity: 'critical' | 'warning';
    }[];
};
const metrics = [
    ['today', 'Trabajos de hoy'],
    ['pending', 'Por planificar'],
    ['in_progress', 'En ejecución'],
    ['delayed', 'Con retraso'],
    ['completed', 'Finalizados esta semana'],
];

export default function Dashboard(data: Props) {
    const mobile = useIsMobile(1024);

    return (
        <Frame
            title="Hoy"
            description="Qué se hace, qué va tarde y qué falta por planificar."
            actions={<NewOrder canManage={data.canManage} />}
        >
            {mobile && (
                <nav
                    className="ops-mobile-shortcuts"
                    aria-label="Accesos de Operaciones"
                >
                    <Link href="/work-orders?mine=1">Mis trabajos</Link>
                    <Link href="/operations/calendar">Calendario</Link>
                    <Link href="/operations/tasks">Tareas</Link>
                    <Link href="/work-orders">Órdenes</Link>
                </nav>
            )}
            <div className="ops-kpis">
                {metrics.map(([key, label], index) => {
                    const Icon = metricIcons[index];

                    return (
                        <Link
                            className="ops-card ops-kpi"
                            href={
                                key === 'in_progress'
                                    ? '/work-orders?status=in_progress'
                                    : `/work-orders?metric=${key}`
                            }
                            key={key}
                        >
                            <Icon />
                            <div>
                                <span>{label}</span>
                                <strong>{data.metrics[key]}</strong>
                            </div>
                        </Link>
                    );
                })}
            </div>
            <div className="ops-dashboard-bottom">
                <Card title="Hoy" href="/operations/calendar?view=day">
                    {data.today.length > 0 && (
                        <OrderCards orders={data.today} />
                    )}
                    <Items items={data.visits} href="/operations/tasks" />
                    {!data.today.length && !data.visits.length && (
                        <p className="ops-empty">
                            No hay nada programado para hoy.
                        </p>
                    )}
                </Card>
                <Card
                    title="Requieren atención"
                    href="/work-orders?metric=attention"
                >
                    {data.attention.map((order) => (
                        <div key={order.id}>
                            <OrderCards orders={[order]} />
                            {order.planning_issues?.map((issue) => (
                                <small
                                    className="ops-attention"
                                    key={issue.message}
                                >
                                    {issue.message}
                                </small>
                            ))}
                        </div>
                    ))}
                    {!data.attention.length && (
                        <p className="ops-empty">
                            Nada bloqueado, retrasado ni con avisos.
                        </p>
                    )}
                </Card>
                <Card title="Por planificar" href="/work-orders?metric=pending">
                    {data.pending.length > 0 && (
                        <OrderCards orders={data.pending} />
                    )}
                    {data.approved.rows.map((installation) => (
                        <div className="ops-backlog" key={installation.id}>
                            <span>
                                {installation.project_reference ??
                                    installation.site_name ??
                                    installation.id}
                                <small>Aprobada y sin orden de trabajo</small>
                            </span>
                            <Link
                                href={`/work-orders/create?installation=${installation.id}`}
                            >
                                Crear orden
                            </Link>
                        </div>
                    ))}
                    {data.approved.total > data.approved.rows.length && (
                        <small>
                            Y {data.approved.total - data.approved.rows.length}{' '}
                            instalaciones aprobadas más sin orden.
                        </small>
                    )}
                    {!data.pending.length && !data.approved.total && (
                        <p className="ops-empty">Todo está planificado.</p>
                    )}
                </Card>
            </div>
            <div className="ops-dashboard-bottom">
                {data.execution.length > 0 && (
                    <Card
                        title="En ejecución"
                        href="/work-orders?status=in_progress"
                    >
                        <OrderCards orders={data.execution} />
                    </Card>
                )}
                {data.upcoming.length > 0 && (
                    <Card
                        title="Próximos trabajos"
                        href="/operations/calendar?view=list"
                    >
                        <OrderCards orders={data.upcoming} />
                    </Card>
                )}
                {data.tasks.length > 0 && (
                    <Card title="Tareas para hoy" href="/operations/tasks">
                        <Items items={data.tasks} href="/operations/tasks" />
                    </Card>
                )}
                {data.exceptions.length > 0 && (
                    <Card title="Incidencias, mantenimiento y material">
                        {data.exceptions.map((item) => (
                            <Link
                                className="ops-backlog"
                                href={item.href}
                                key={item.id}
                            >
                                <span>
                                    {item.title}
                                    <small>{item.detail}</small>
                                </span>
                                {item.severity === 'critical' && (
                                    <span className="ops-badge ops-blocked">
                                        Urgente
                                    </span>
                                )}
                            </Link>
                        ))}
                    </Card>
                )}
            </div>
        </Frame>
    );
}

function Items({ items, href }: { items: Item[]; href: string }) {
    return items.map((item) => (
        <Link
            className="ops-backlog"
            href={`${href}?focus=${item.id}`}
            key={item.id}
        >
            <span>
                {item.title}
                <small>
                    {activityTypes[item.type]} · {activityStatuses[item.status]}{' '}
                    · {item.assigned_user?.name ?? 'Sin responsable'}
                </small>
            </span>
            <small>{date(item.starts_at ?? item.due_at)}</small>
        </Link>
    ));
}
