import '../../../css/projects-mobile.css';
import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { PageHeader, PageShell } from '@/components/page-shell';
import {
    attentionLabels,
    date,
    money,
    phaseLabels,
    power,
    projectName,
    projectUrl,
} from '@/components/projects/types';
import type { Filters, Permissions } from '@/components/projects/types';
import { Button } from '@/components/ui/button';

type AttentionList = {
    key: string;
    total: number;
    items: {
        id: number;
        project_reference: string | null;
        site_name: string | null;
        customer: string;
        order: string | null;
        date: string | null;
    }[];
};
type Props = {
    filters: Filters;
    period: { from: string; to: string };
    total: number;
    groups: Record<string, { total: number }>;
    value: string | null;
    valueMissingCount: number | null;
    power: number;
    attention: AttentionList[];
    upcoming: {
        title: string;
        reference: string;
        date: string;
        href: string;
    }[];
    permissions: Permissions;
};
const afterSalesKey = 'after_sales';
const referenceKey = 'no_reference';
const mainPhases = ['preparation', 'execution', 'completed', 'after_sales'];
const periods: [string, string][] = [
    ['last12', 'Últimos 12 meses'],
    ['month', 'Este mes'],
    ['quarter', 'Este trimestre'],
    ['year', 'Este año'],
];
const hints: Record<string, string> = {
    blocked: 'Tienen una orden de trabajo bloqueada.',
    overdue: 'Una orden debía haber terminado ya.',
    no_technician: 'Nadie tiene asignado el trabajo.',
    uninvoiced: 'Lo facturado no llega al presupuesto aceptado.',
    no_reference: 'Altas antiguas pendientes de completar.',
};
const dateLabels: Record<string, string> = {
    overdue: 'Debía terminar el',
    uninvoiced: 'Finalizado el',
    no_reference: 'Alta el',
};

export default function ProjectDashboard({
    filters,
    period,
    total,
    groups,
    value,
    valueMissingCount,
    power: capacity,
    attention,
    upcoming,
    permissions,
}: Props) {
    const scope = { created_from: period.from, created_to: period.to };
    const pending = attention.filter((list) => list.total > 0);

    return (
        <>
            <Head title="Proyectos" />
            <PageShell className="projects-workspace">
                <PageHeader
                    title="Proyectos"
                    description="Qué requiere atención hoy."
                    breadcrumbs={[{ title: 'Proyectos', href: '/execution' }]}
                    secondaryNavigation={null}
                    primaryAction={
                        permissions.manage && (
                            <Button asChild>
                                <Link href="/execution/projects/create">
                                    <Plus />
                                    Nuevo proyecto
                                </Link>
                            </Button>
                        )
                    }
                />
                {!attention.length ? (
                    <p className="projects-empty">
                        Tu perfil no puede consultar los pendientes de
                        proyectos.
                    </p>
                ) : !pending.length ? (
                    <p className="projects-empty">
                        No hay proyectos pendientes de atención.
                    </p>
                ) : (
                    <div className="my-4 grid gap-3 md:grid-cols-2">
                        {pending.map((list) => (
                            <section className="projects-panel" key={list.key}>
                                <header>
                                    <h2>{attentionLabels[list.key]}</h2>
                                    <strong>{list.total}</strong>
                                </header>
                                <p className="projects-source">
                                    {hints[list.key]}
                                </p>
                                {list.items.map((item) => (
                                    <Link
                                        className="projects-event"
                                        key={item.id}
                                        href={
                                            list.key === referenceKey
                                                ? `/installations/${item.id}/edit`
                                                : projectUrl({}, item.id)
                                        }
                                    >
                                        <strong data-i18n-exempt="user-content">
                                            {projectName(item)}
                                        </strong>
                                        <span data-i18n-exempt="user-content">
                                            {[item.customer, item.order]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                        {item.date && (
                                            <time>
                                                {dateLabels[list.key]}{' '}
                                                {date(item.date)}
                                            </time>
                                        )}
                                    </Link>
                                ))}
                                {list.total > list.items.length && (
                                    <Link
                                        className="mt-3 inline-block text-sm underline"
                                        href={projectUrl({
                                            attention: list.key,
                                        })}
                                    >
                                        Ver todos
                                    </Link>
                                )}
                            </section>
                        ))}
                    </div>
                )}
                <section className="projects-panel my-4">
                    <h2>Próximas fechas</h2>
                    {upcoming.length ? (
                        upcoming.map((event, index) => (
                            <Link
                                className="projects-event"
                                href={event.href}
                                key={event.href + event.date + index}
                            >
                                <strong>{event.title}</strong>
                                <span>{event.reference}</span>
                                <time>{date(event.date)}</time>
                            </Link>
                        ))
                    ) : (
                        <p className="projects-empty">
                            No hay próximas fechas registradas.
                        </p>
                    )}
                </section>
                <section className="projects-panel">
                    <header>
                        <h2>Cifras</h2>
                        <label className="projects-filter">
                            <span>Periodo</span>
                            <select
                                value={filters.period ?? 'last12'}
                                onChange={(event) =>
                                    router.get(
                                        '/execution',
                                        { period: event.target.value },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {periods.map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </header>
                    <p className="projects-source">
                        Proyectos creados del {date(period.from)} al{' '}
                        {date(period.to)}, según su estado actual.
                    </p>
                    <dl className="mt-3 grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                        <Figure label="Proyectos totales">
                            <Link href={projectUrl(scope)}>{total}</Link>
                        </Figure>
                        {mainPhases
                            .filter(
                                (key) =>
                                    key !== afterSalesKey ||
                                    permissions.planning,
                            )
                            .map((key) => (
                                <Figure key={key} label={phaseLabels[key]}>
                                    <Link
                                        href={projectUrl({
                                            ...scope,
                                            phase: key,
                                        })}
                                    >
                                        {groups[key]?.total ?? 0}
                                    </Link>
                                </Figure>
                            ))}
                        <Figure label="Potencia en ejecución">
                            {power(capacity)}
                        </Figure>
                        {value !== null && (
                            <Figure label="Presupuestos aceptados (IVA incluido)">
                                {money(value)}
                                {!!valueMissingCount && (
                                    <small className="block text-xs font-normal text-muted-foreground">
                                        {valueMissingCount} sin presupuesto
                                        aceptado
                                    </small>
                                )}
                            </Figure>
                        )}
                    </dl>
                </section>
            </PageShell>
        </>
    );
}

function Figure({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-lg font-semibold">{children}</dd>
        </div>
    );
}
