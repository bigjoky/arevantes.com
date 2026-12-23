import { Head, Link, usePage } from '@inertiajs/react';
import { CircleDollarSign, History, Wrench } from 'lucide-react';
import Form from '@/components/projects/protected-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { operationsOrderUrl } from '@/lib/operations/navigation';
import { projectEntityUrl } from '@/lib/projects/navigation';
import {
    PlanDialog,
    PreventiveMaterialsDialog,
    ServiceCapacityPanel,
    ServiceCommitmentDialog,
    ServiceEconomicsPanel,
    SlaDialog,
} from './service-dialogs';
import type {
    Equipment,
    Installation,
    Plan,
    ServiceCapacity,
    ServiceEconomics,
    SlaPolicy,
    StockProduct,
    Ticket,
    User,
    Warranty,
    WorkTemplate,
} from './service-types';
import {
    AfterSalesPage,
    currency,
    date,
    dateTime,
    duration,
    EmptyList,
    Indicators,
    installationName,
    isPast,
    label,
    ListFilters,
    ListFooter,
} from './shared';
import type { ListFilterValues, ListPagination } from './shared';
import { ManageTicketDialog, TicketDialog } from './ticket-dialogs';

type Section = 'tickets' | 'maintenance' | 'assets' | 'contracts';
type Props = {
    initialSection: Section;
    tickets: Ticket[];
    plans: Plan[];
    equipment: Equipment[];
    warranties: Warranty[];
    installations?: Installation[];
    users: User[];
    slaPolicies: SlaPolicy[];
    templates: WorkTemplate[];
    stockProducts?: StockProduct[];
    pagination: ListPagination;
    filters: ListFilterValues;
    project: { id: number; name: string } | null;
    counts: Record<string, number>;
    metrics: Record<string, number | null>;
    canManage: boolean;
    canManageCustomers: boolean;
    canViewFinancials: boolean;
    canManageBilling: boolean;
    serviceCapacity: ServiceCapacity | null;
    serviceEconomics: ServiceEconomics | null;
};

export default function ServiceWorkspace(props: Props) {
    if (props.initialSection === 'tickets') {
        return <Tickets {...props} />;
    }

    return props.initialSection === 'assets' ? (
        <EquipmentAndWarranties {...props} />
    ) : (
        <Plans {...props} />
    );
}

function ProjectLink({ installation }: { installation: Installation | null }) {
    const { url } = usePage();

    return installation ? (
        <Link
            href={projectEntityUrl(
                `/execution/projects/${installation.id}`,
                url,
            )}
            className="inline-flex items-center text-sm underline underline-offset-2"
        >
            {installationName(installation)}
        </Link>
    ) : null;
}

function Tickets({
    tickets,
    users,
    installations,
    slaPolicies,
    pagination,
    filters,
    project,
    counts,
    metrics,
    canManage,
}: Props) {
    const { url } = usePage();
    const path = '/after-sales';

    return (
        <>
            <Head title="Incidencias" />
            <AfterSalesPage
                title="Incidencias"
                description="Averías, garantías y consultas de clientes, con su plazo de respuesta."
                actions={
                    <>
                        {canManage && <SlaDialog policies={slaPolicies} />}
                        <TicketDialog
                            installations={installations}
                            users={users}
                            installationId={project?.id}
                        />
                    </>
                }
            >
                <Indicators
                    items={[
                        { label: 'Abiertas', value: metrics.open },
                        {
                            label: 'Sin responder a tiempo',
                            value: metrics.response_breaches,
                            attention: true,
                        },
                        {
                            label: 'Sin resolver a tiempo',
                            value: metrics.resolution_breaches,
                            attention: true,
                        },
                        {
                            label: 'Respuesta media',
                            value: duration(
                                metrics.average_first_response_minutes,
                            ),
                        },
                        {
                            label: 'Resolución media',
                            value: duration(metrics.average_resolution_minutes),
                        },
                        { label: 'Reabiertas', value: metrics.recurrences },
                        {
                            label: 'Valoración media',
                            value:
                                metrics.satisfaction === null
                                    ? null
                                    : `${metrics.satisfaction}/5`,
                        },
                    ]}
                />
                {(metrics.total ?? 0) > 0 && (
                    <ListFilters
                        path={path}
                        filters={filters}
                        project={project}
                        searchLabel="Buscar por número, asunto o proyecto"
                        selects={[
                            {
                                key: 'priority',
                                label: 'Prioridad',
                                options: [
                                    'urgent',
                                    'high',
                                    'normal',
                                    'low',
                                ].map((value) => [value, label(value)]),
                            },
                            technicianFilter(users),
                        ]}
                        counts={counts}
                        states={[
                            ['', 'Todas'],
                            ['pending', 'Abiertas'],
                            ['overdue', 'Fuera de plazo'],
                            ['unassigned', 'Sin técnico'],
                            ['resolved', 'Resueltas'],
                        ]}
                    />
                )}
                <section className="projects-panel">
                    <div className="grid divide-y">
                        {tickets.map((ticket) => {
                            const solved = ['resolved', 'closed'].includes(
                                ticket.status,
                            );

                            return (
                                <article
                                    id={`ticket-${ticket.id}`}
                                    key={ticket.id}
                                    className="flex flex-wrap items-start justify-between gap-3 py-4"
                                >
                                    <div className="grid min-w-0 flex-1 basis-72 gap-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <strong className="font-medium">
                                                {ticket.number} · {ticket.title}
                                            </strong>
                                            <Badge variant="outline">
                                                {label(ticket.status)}
                                            </Badge>
                                            <Badge
                                                variant={
                                                    ticket.priority ===
                                                        'urgent' && !solved
                                                        ? 'destructive'
                                                        : 'outline'
                                                }
                                            >
                                                {label(ticket.priority)}
                                            </Badge>
                                            {ticket.escalation_level > 0 && (
                                                <Badge variant="destructive">
                                                    Escalada
                                                </Badge>
                                            )}
                                        </div>
                                        <div>
                                            <ProjectLink
                                                installation={
                                                    ticket.installation
                                                }
                                            />
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            <span>{label(ticket.kind)}</span> ·{' '}
                                            <span>
                                                {ticket.assigned_user?.name ??
                                                    'Sin técnico'}
                                            </span>
                                        </p>
                                        {ticket.description && (
                                            <p className="text-sm">
                                                {ticket.description}
                                            </p>
                                        )}
                                        {solved ? (
                                            ticket.resolution && (
                                                <p className="text-sm">
                                                    <strong className="font-medium">
                                                        Solución:
                                                    </strong>{' '}
                                                    {ticket.resolution}
                                                </p>
                                            )
                                        ) : (
                                            <Deadlines ticket={ticket} />
                                        )}
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {ticket.work_order ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={operationsOrderUrl(
                                                        ticket.work_order.id,
                                                        url,
                                                    )}
                                                >
                                                    <Wrench />{' '}
                                                    {ticket.work_order.number}
                                                </Link>
                                            </Button>
                                        ) : (
                                            !solved && (
                                                <Form
                                                    action={`/after-sales/tickets/${ticket.id}/work-order`}
                                                    method="post"
                                                >
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Wrench /> Crear orden
                                                        de trabajo
                                                    </Button>
                                                </Form>
                                            )
                                        )}
                                        <ManageTicketDialog
                                            key={`${ticket.id}-${ticket.status}`}
                                            ticket={ticket}
                                            users={users}
                                        />
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                    {!tickets.length && (
                        <EmptyList
                            registered={metrics.total ?? 0}
                            none="No hay incidencias registradas."
                        />
                    )}
                    <ListFooter
                        path={path}
                        filters={filters}
                        pagination={pagination}
                        noun="incidencias"
                    />
                </section>
            </AfterSalesPage>
        </>
    );
}

function Deadlines({ ticket }: { ticket: Ticket }) {
    const deadlines: [string, string | null][] = [
        ['Responder antes de', ticket.first_response_due_at],
        ['Resolver antes de', ticket.resolution_due_at],
    ];

    return (
        <p className="flex flex-wrap gap-x-4 text-xs text-muted-foreground">
            {deadlines.map(
                ([text, value]) =>
                    value && (
                        <span key={text}>
                            {text} <time>{dateTime(value)}</time>
                        </span>
                    ),
            )}
        </p>
    );
}

const technicianFilter = (users: User[]) => ({
    key: 'assigned_to',
    label: 'Técnico',
    options: users.map((user): [string, string] => [
        String(user.id),
        user.name,
    ]),
});

export const maintenanceViews = (view: 'plans' | 'installations') => [
    {
        label: 'Planes',
        href: '/maintenance',
        active: view === 'plans',
    },
    {
        label: 'Instalaciones terminadas',
        href: '/maintenance?view=installations',
        active: view === 'installations',
    },
];

function Plans({
    initialSection,
    plans,
    users,
    installations,
    templates,
    stockProducts,
    pagination,
    filters,
    project,
    counts,
    metrics,
    canManage,
    canManageCustomers,
    canViewFinancials,
    canManageBilling,
    serviceCapacity,
    serviceEconomics,
}: Props) {
    const contracts = initialSection === 'contracts';
    const path = contracts ? '/contracts-services' : '/maintenance';

    return (
        <>
            <Head title={contracts ? 'Contratos' : 'Mantenimiento'} />
            <AfterSalesPage
                title={contracts ? 'Contratos' : 'Mantenimiento'}
                description={
                    contracts
                        ? 'Cobertura contratada, cuotas y renovaciones.'
                        : 'Planes de mantenimiento y próximas visitas.'
                }
                views={contracts ? undefined : maintenanceViews('plans')}
                actions={
                    canManage && (
                        <PlanDialog
                            contractMode={contracts}
                            installations={installations}
                            users={users}
                            templates={templates}
                            defaultInstallationId={project?.id}
                        />
                    )
                }
            >
                <Indicators
                    items={
                        contracts
                            ? [
                                  { label: 'Activos', value: metrics.active },
                                  {
                                      label: 'Por renovar',
                                      value: metrics.renewals_due,
                                      attention: true,
                                  },
                                  {
                                      label: 'Ingresos anuales por cuotas',
                                      value: metrics.annual_recurring_value
                                          ? currency(
                                                metrics.annual_recurring_value,
                                            )
                                          : null,
                                  },
                              ]
                            : [
                                  {
                                      label: 'Planes activos',
                                      value: metrics.active,
                                  },
                                  {
                                      label: 'Visitas pendientes',
                                      value: metrics.due,
                                      attention: true,
                                  },
                              ]
                    }
                />
                {serviceCapacity && serviceCapacity.summary.due_plans > 0 && (
                    <ServiceCapacityPanel capacity={serviceCapacity} />
                )}
                {canViewFinancials &&
                    (serviceEconomics?.summary?.cycles ?? 0) > 0 && (
                        <ServiceEconomicsPanel economics={serviceEconomics!} />
                    )}
                {(metrics.total ?? 0) > 0 && (
                    <ListFilters
                        path={path}
                        filters={filters}
                        project={project}
                        searchLabel="Buscar por nombre o proyecto"
                        selects={[technicianFilter(users)]}
                        counts={counts}
                        states={
                            contracts
                                ? [
                                      ['', 'Todos'],
                                      ['renewal', 'Por renovar'],
                                      ['active', 'Activos'],
                                      ['expired', 'Vencidos'],
                                      ['paused', 'En pausa'],
                                  ]
                                : [
                                      ['', 'Todos'],
                                      ['due', 'Visita pendiente'],
                                      ['active', 'Activos'],
                                      ['unassigned', 'Sin técnico'],
                                      ['paused', 'En pausa'],
                                  ]
                        }
                    />
                )}
                <section className="projects-panel">
                    <div className="grid divide-y">
                        {plans.map((plan) => (
                            <article key={plan.id} className="grid gap-3 py-4">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="grid min-w-0 gap-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <strong className="font-medium">
                                                {plan.name}
                                            </strong>
                                            <Badge variant="outline">
                                                {plan.is_active
                                                    ? 'Activo'
                                                    : 'En pausa'}
                                            </Badge>
                                        </div>
                                        <div>
                                            <ProjectLink
                                                installation={plan.installation}
                                            />
                                        </div>
                                    </div>
                                    <dl className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                                        {contracts ? (
                                            <Fact
                                                label="Fin del contrato"
                                                attention={
                                                    !!plan.contract_ends_on &&
                                                    isPast(
                                                        plan.contract_ends_on,
                                                    )
                                                }
                                                value={
                                                    plan.contract_ends_on
                                                        ? date(
                                                              plan.contract_ends_on,
                                                          )
                                                        : 'Sin fecha de fin'
                                                }
                                            />
                                        ) : (
                                            <Fact
                                                label="Próxima visita"
                                                attention={
                                                    plan.is_active &&
                                                    isPast(plan.next_due_on)
                                                }
                                                value={date(plan.next_due_on)}
                                            />
                                        )}
                                        {contracts &&
                                            canViewFinancials &&
                                            plan.billing_amount && (
                                                <Fact
                                                    label="Cuota"
                                                    value={`${currency(Number(plan.billing_amount))} · ${everyMonths(plan.billing_frequency_months || 12)}`}
                                                />
                                            )}
                                        <Fact
                                            label="Técnico"
                                            value={
                                                plan.assigned_user?.name ??
                                                'Sin técnico'
                                            }
                                        />
                                        <Fact
                                            label="Cobertura"
                                            value={label(plan.coverage_type)}
                                        />
                                        <Fact
                                            label="Frecuencia"
                                            value={everyMonths(
                                                plan.interval_months,
                                            )}
                                        />
                                        <Fact
                                            label="Equipos cubiertos"
                                            value={String(
                                                plan.covered_assets.length,
                                            )}
                                        />
                                    </dl>
                                </div>
                                {canManage && (
                                    <div className="flex flex-wrap gap-2">
                                        <PlanDialog
                                            contractMode={contracts}
                                            installations={installations}
                                            users={users}
                                            templates={templates}
                                            plan={plan}
                                        />
                                        {!contracts && (
                                            <PreventiveMaterialsDialog
                                                plan={plan}
                                                products={stockProducts}
                                            />
                                        )}
                                        <ServiceCommitmentDialog
                                            plan={plan}
                                            canManageBilling={canManageBilling}
                                            canManageCustomers={
                                                canManageCustomers
                                            }
                                        />
                                        {contracts &&
                                            canManageCustomers &&
                                            plan.contract_ends_on && (
                                                <Renewal plan={plan} />
                                            )}
                                        <PauseForm plan={plan} />
                                    </div>
                                )}
                                <details className="text-xs">
                                    <summary className="flex cursor-pointer items-center gap-2 text-muted-foreground">
                                        <History className="size-3.5" />
                                        <span>Historial de cambios</span>
                                        <span>({plan.versions.length})</span>
                                    </summary>
                                    <ul className="mt-2 grid gap-1 pl-5">
                                        {plan.versions.map((version) => (
                                            <li key={version.id}>
                                                <strong className="font-medium">
                                                    v{version.version}
                                                </strong>{' '}
                                                ·{' '}
                                                <span>
                                                    {version.change_note}
                                                </span>{' '}
                                                ·{' '}
                                                <span>
                                                    {version.creator?.name ??
                                                        'Sistema'}
                                                </span>{' '}
                                                · {dateTime(version.created_at)}
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            </article>
                        ))}
                    </div>
                    {!plans.length && (
                        <EmptyList
                            registered={metrics.total ?? 0}
                            none={
                                contracts
                                    ? 'No hay contratos registrados.'
                                    : 'No hay planes de mantenimiento.'
                            }
                        />
                    )}
                    <ListFooter
                        path={path}
                        filters={filters}
                        pagination={pagination}
                        noun={contracts ? 'contratos' : 'planes'}
                    />
                </section>
            </AfterSalesPage>
        </>
    );
}

const everyMonths = (months: number) =>
    months === 1 ? 'Mensual' : months === 12 ? 'Anual' : `Cada ${months} meses`;

function Fact({
    label: text,
    value,
    attention = false,
}: {
    label: string;
    value: string;
    attention?: boolean;
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{text}</dt>
            <dd className={attention ? 'font-medium text-destructive' : ''}>
                {value}
            </dd>
        </div>
    );
}

function PauseForm({ plan }: { plan: Plan }) {
    return (
        <Form
            action={`/after-sales/plans/${plan.id}`}
            method="patch"
            options={{ preserveScroll: true }}
        >
            <input
                type="hidden"
                name="change_note"
                value={
                    plan.is_active
                        ? 'Plan en pausa desde Postventa.'
                        : 'Plan reanudado desde Postventa.'
                }
            />
            <input
                type="hidden"
                name="is_active"
                value={plan.is_active ? '0' : '1'}
            />
            <Button size="sm" variant="outline">
                {plan.is_active ? 'Pausar' : 'Reanudar'}
            </Button>
        </Form>
    );
}

function Renewal({ plan }: { plan: Plan }) {
    return plan.renewal_opportunity ? (
        <Button size="sm" variant="outline" asChild>
            <Link href={`/opportunities/${plan.renewal_opportunity.id}`}>
                {plan.renewal_opportunity.code}
            </Link>
        </Button>
    ) : (
        <Form action={`/after-sales/plans/${plan.id}/renewal`} method="post">
            <Button size="sm" variant="outline">
                <CircleDollarSign /> Preparar renovación
            </Button>
        </Form>
    );
}

function warrantyLabel(endsOn: string | null | undefined) {
    if (!endsOn) {
        return 'Garantía sin fecha';
    }

    return isPast(endsOn) ? 'Garantía vencida' : 'En garantía';
}

function EquipmentAndWarranties({
    equipment,
    warranties,
    pagination,
    filters,
    project,
    counts,
    metrics,
    canManage,
}: Props) {
    const serials = filters.view === 'warranties';
    const path = '/assets';

    return (
        <>
            <Head title="Equipos y garantías" />
            <AfterSalesPage
                title="Equipos y garantías"
                description="Equipos instalados en cada proyecto y fin de su garantía."
                views={[
                    {
                        label: 'Equipos instalados',
                        href: path,
                        active: !serials,
                    },
                    {
                        label: 'Garantías por número de serie',
                        href: `${path}?view=warranties`,
                        active: serials,
                    },
                ]}
            >
                <Indicators
                    items={[
                        {
                            label: serials
                                ? 'Números de serie'
                                : 'Equipos instalados',
                            value: metrics.total,
                        },
                        {
                            label: 'Garantías que vencen en 90 días',
                            value: metrics.warranties_expiring,
                            attention: true,
                        },
                    ]}
                />
                {(metrics.total ?? 0) > 0 && (
                    <ListFilters
                        path={path}
                        filters={filters}
                        project={project}
                        searchLabel="Buscar por equipo, serie o proyecto"
                        counts={counts}
                        states={[
                            ['', 'Todos'],
                            ['expiring', 'Vence en 90 días'],
                            ['expired', 'Garantía vencida'],
                            ['undated', 'Garantía sin fecha'],
                        ]}
                    />
                )}
                <section className="projects-panel">
                    <div className="grid divide-y">
                        {equipment.map((asset) => (
                            <article
                                key={asset.id}
                                className="flex flex-wrap items-start justify-between gap-3 py-4"
                            >
                                <div className="grid min-w-0 gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <strong className="font-medium">
                                            {asset.name}
                                        </strong>
                                        <Badge variant="outline">
                                            {warrantyLabel(
                                                asset.warranty_ends_on,
                                            )}
                                        </Badge>
                                    </div>
                                    <span className="font-mono text-xs text-muted-foreground">
                                        {asset.asset_tag}
                                    </span>
                                    <div>
                                        <ProjectLink
                                            installation={asset.installation}
                                        />
                                    </div>
                                </div>
                                <dl className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                                    <Fact
                                        label="Modelo"
                                        value={
                                            [asset.manufacturer, asset.model]
                                                .filter(Boolean)
                                                .join(' ') || '—'
                                        }
                                    />
                                    <Fact
                                        label="Número de serie"
                                        value={asset.serial_number || '—'}
                                    />
                                    <Fact
                                        label="Última revisión"
                                        value={
                                            asset.last_serviced_at
                                                ? date(asset.last_serviced_at)
                                                : '—'
                                        }
                                    />
                                    <Fact
                                        label="Fin de garantía"
                                        value={
                                            asset.warranty_ends_on
                                                ? date(asset.warranty_ends_on)
                                                : '—'
                                        }
                                    />
                                </dl>
                            </article>
                        ))}
                        {warranties.map((item) => (
                            <article
                                key={item.id}
                                className="flex flex-wrap items-end justify-between gap-3 py-4"
                            >
                                <div className="grid min-w-0 gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <strong className="font-medium">
                                            {item.product.name}
                                        </strong>
                                        <Badge variant="outline">
                                            {warrantyLabel(
                                                item.warranty_ends_on,
                                            )}
                                        </Badge>
                                    </div>
                                    <span className="font-mono text-xs text-muted-foreground">
                                        {item.serial_number}
                                    </span>
                                    <div>
                                        <ProjectLink
                                            installation={item.installation}
                                        />
                                    </div>
                                </div>
                                {canManage ? (
                                    <WarrantyForm item={item} />
                                ) : (
                                    <dl className="flex gap-6 text-sm">
                                        <Fact
                                            label="Inicio"
                                            value={
                                                item.warranty_starts_on
                                                    ? date(
                                                          item.warranty_starts_on,
                                                      )
                                                    : '—'
                                            }
                                        />
                                        <Fact
                                            label="Fin"
                                            value={
                                                item.warranty_ends_on
                                                    ? date(
                                                          item.warranty_ends_on,
                                                      )
                                                    : '—'
                                            }
                                        />
                                    </dl>
                                )}
                            </article>
                        ))}
                    </div>
                    {!equipment.length && !warranties.length && (
                        <EmptyList
                            registered={metrics.total ?? 0}
                            none={
                                serials
                                    ? 'No hay números de serie instalados.'
                                    : 'No hay equipos instalados.'
                            }
                        />
                    )}
                    <ListFooter
                        path={path}
                        filters={filters}
                        pagination={pagination}
                        noun={serials ? 'números de serie' : 'equipos'}
                    />
                </section>
            </AfterSalesPage>
        </>
    );
}

function WarrantyForm({ item }: { item: Warranty }) {
    const fields: [string, string, string | null][] = [
        ['Inicio', 'warranty_starts_on', item.warranty_starts_on],
        ['Fin', 'warranty_ends_on', item.warranty_ends_on],
    ];

    return (
        <Form
            action={`/after-sales/warranties/${item.id}`}
            method="patch"
            options={{ preserveScroll: true }}
            className="flex flex-wrap items-end gap-3"
        >
            {({ errors, processing }) => (
                <>
                    {fields.map(([text, name, value]) => (
                        <label key={name} className="grid gap-1 text-xs">
                            {text}
                            <input
                                type="date"
                                name={name}
                                defaultValue={value?.slice(0, 10)}
                                className="h-9 rounded-md border bg-background px-3 text-sm"
                            />
                            {errors[name] && (
                                <span className="text-destructive">
                                    {errors[name]}
                                </span>
                            )}
                        </label>
                    ))}
                    <Button size="sm" variant="outline" disabled={processing}>
                        Guardar
                    </Button>
                </>
            )}
        </Form>
    );
}
