import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    CheckCircle2,
    Landmark,
    Pencil,
} from 'lucide-react';
import { useCustomerNavigation } from '@/components/customers/use-customer-navigation';
import AreviaBriefing from '@/components/installations/arevia-briefing';
import type { AiGeneration } from '@/components/installations/arevia-briefing';
import { statuses } from '@/components/operations/workspace';
import { PageHeader, PageShell, PaginationBar } from '@/components/page-shell';
import ProjectJourney from '@/components/project-journey';
import type { Journey } from '@/components/project-journey';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import { serviceLabel } from '@/lib/business-lines';
import { formatCadastralReference } from '@/lib/cadastral-reference';
import { operationsOrderUrl } from '@/lib/operations/navigation';
import { projectEntityUrl, projectReturnUrl } from '@/lib/projects/navigation';
import { AssetCard, AssetDialog } from './project-assets';
import type { AssetOptions, AssetRow } from './project-assets';
import ProjectCosts from './project-costs';
import type { Advance, Costs } from './project-costs';
import ProjectDelete from './project-delete';
import ProjectMonitoring from './project-monitoring';
import type { Monitoring } from './project-monitoring';
import ProjectPeople from './project-people';
import ProjectState from './project-state';
import type { StateDecision } from './project-state';
import {
    customerName,
    date,
    money,
    power,
    projectName,
    projectUrl,
    stateLabels,
} from './types';
import type { InstallationRow, Pagination, Permissions } from './types';
type RecordRow = {
    id: number;
    number?: string;
    title?: string;
    name?: string;
    status?: string;
    scheduled_start?: string;
    scheduled_end?: string;
    assigned_user?: { name: string } | null;
    original_name?: string;
    work_order_id?: number;
    kind?: string;
    created_at?: string;
    event?: string;
    user?: { name: string } | null;
};
const booleanType = 'boolean';
const recordStates: Record<string, string> = {
    ...statuses,
    draft: 'Borrador',
    in_review: 'En revisión',
    approved: 'Aprobado',
    superseded: 'Sustituido por otra versión',
    handed_over: 'Entregado a ejecución',
};
const recordStatus = (status?: string) =>
    recordStates[status || ''] || status || '—';
const quoteStates: Record<string, string> = {
    draft: 'Borrador',
    sent: 'Enviado',
    accepted: 'Aceptado',
    rejected: 'Rechazado',
    expired: 'Caducado',
};
const activityStates: Record<string, string> = {
    pending: 'Pendiente',
    in_progress: 'En curso',
    completed: 'Terminada',
    cancelled: 'Cancelada',
};
const activityTypes: Record<string, string> = {
    task: 'Tarea',
    visit: 'Visita',
    reminder: 'Recordatorio',
    call: 'Llamada',
    meeting: 'Reunión',
    email: 'Correo',
};
const attachmentKinds: Record<string, string> = {
    photo: 'Foto',
    document: 'Documento',
    signature: 'Firma',
};
const eventLabels: Record<string, string> = {
    created: 'Alta',
    updated: 'Datos actualizados',
    deleted: 'Eliminación',
    project_cancelled: 'Proyecto cancelado',
    project_reopened: 'Proyecto reabierto',
    project_dossier_close: 'Expediente cerrado',
    project_dossier_reopen: 'Expediente reabierto',
    project_dossier_confirm_delivery: 'Entrega confirmada',
    project_dossier_set_required_tasks: 'Tareas obligatorias actualizadas',
    project_dossier_require_technical: 'Validación técnica requerida',
    project_dossier_waive_technical: 'Validación técnica dispensada',
};
export type DetailProps = {
    journey?: Journey;
    installation: InstallationRow;
    quote: {
        id: number;
        number: string;
        status: string;
        amount?: string;
        accepted_at: string | null;
    } | null;
    opportunity: { id: number; code: string; title: string } | null;
    tab: string;
    records: (Pagination & { data: RecordRow[] }) | null;
    dossiers: { id: number; code: string; title: string; status: string }[];
    permissions: Permissions;
    costs: Costs | null;
    advance?: Advance;
    quotes?: { id: number; number: string; status: string; amount?: string }[];
    activities?: {
        id: number;
        type: string;
        title: string;
        status: string;
        due_at: string | null;
        assigned_user: { name: string } | null;
    }[];
    monitoring?: Monitoring;
    assetOptions?: AssetOptions | null;
    latestAiGeneration?: AiGeneration | null;
    customers?: { id: number; name: string }[] | null;
    deletionBlockers?: string[] | null;
    stateDecision?: StateDecision | null;
    technical?: { label: string; value: string | number | boolean | null }[];
    milestones: Record<string, string | null>;
};
const allTabs: [string, string][] = [
    ['summary', 'Resumen'],
    ['planning', 'Trabajo'],
    ['equipment', 'Materiales y equipos'],
    ['documents', 'Documentos'],
    ['costs', 'Dinero'],
];
const milestoneLabels: Record<string, string> = {
    created: 'Proyecto registrado',
    survey: 'Fecha de visita',
    accepted: 'Presupuesto aceptado',
    materials: 'Material solicitado',
    scheduled: 'Inicio programado',
    completed: 'Instalación finalizada',
};
const sectionTitles: Record<string, string> = {
    planning: 'Órdenes de trabajo',
    documents: 'Documentos',
    activity: 'Historial de cambios',
};
const tabKeys = {
    summary: 'summary',
    costs: 'costs',
    planning: 'planning',
    equipment: 'equipment',
    documents: 'documents',
    activity: 'activity',
};
const plannedMilestones = ['survey', 'scheduled'];
export default function ProjectDetail({
    installation: i,
    opportunity,
    tab,
    records,
    dossiers,
    permissions,
    costs,
    milestones,
    journey,
    technical = [],
    advance,
    quotes = [],
    activities = [],
    monitoring,
    assetOptions,
    latestAiGeneration = null,
    customers,
    deletionBlockers,
    stateDecision,
}: DetailProps) {
    const page = usePage();
    const filters = Object.fromEntries(
        new URL(page.url, 'http://localhost').searchParams.entries(),
    );
    const loading = useCustomerNavigation();
    const { locale } = useLocale();
    const reference = projectName(i);
    const tabs = allTabs.filter(
        ([key]) =>
            (key !== 'planning' || permissions.planning) &&
            (key !== 'costs' || permissions.finance),
    );
    const info = (label: string, value: string | null | undefined) => (
        <div>
            <dt>{label}</dt>
            <dd>{value || '—'}</dd>
        </div>
    );

    return (
        <>
            <Head title={reference} />
            <PageShell className="projects-workspace projects-detail">
                <Link
                    className="projects-back"
                    href={projectReturnUrl(
                        filters.return_to,
                        projectReturnUrl(projectUrl(filters)),
                    )}
                >
                    <ArrowLeft size={15} />
                    Volver a proyectos
                </Link>
                <PageHeader
                    title={
                        <>
                            {reference}{' '}
                            <span
                                className={
                                    'projects-status projects-status-' +
                                    i.status
                                }
                            >
                                {stateLabels[i.status] || i.status}
                            </span>
                        </>
                    }
                    description={[
                        i.project_reference && i.site_name,
                        i.customer_company || i.customer_name,
                        translate(serviceLabel(i.service_type), locale),
                        i.system_power_kw && power(i.system_power_kw),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    breadcrumbs={[
                        { title: 'Proyectos', href: projectUrl(filters) },
                        {
                            title: reference,
                            href: projectUrl(filters, i.id),
                        },
                    ]}
                    secondaryNavigation={null}
                    actions={
                        <>
                            {permissions.manage && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={
                                            '/installations/' + i.id + '/edit'
                                        }
                                    >
                                        <Pencil />
                                        Editar
                                    </Link>
                                </Button>
                            )}
                            <Button variant="outline" asChild>
                                <Link
                                    href={
                                        '/installations/' +
                                        i.id +
                                        '/municipal-procedures'
                                    }
                                >
                                    <Landmark />
                                    Trámites municipales
                                </Link>
                            </Button>
                        </>
                    }
                />
                {permissions.read_only && (
                    <p role="status" className="text-sm text-muted-foreground">
                        Este proyecto lo lleva otra persona. Puedes consultarlo,
                        pero no modificarlo.
                    </p>
                )}
                <nav
                    className="projects-detail-tabs"
                    aria-label="Secciones del proyecto"
                >
                    {tabs.map(([key, label]) => (
                        <Link
                            key={key}
                            aria-current={tab === key ? 'page' : undefined}
                            href={projectUrl(filters, i.id, key)}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                {tab === tabKeys.summary && i.cancellation_reason && (
                    <p className="my-4 rounded-lg border p-3 text-sm">
                        Motivo de la cancelación:{' '}
                        <span data-i18n-exempt="user-content">
                            {i.cancellation_reason}
                        </span>
                    </p>
                )}
                {tab === tabKeys.summary && (
                    <ProjectJourney
                        key={journey?.closure?.revision}
                        journey={journey}
                    />
                )}
                {loading && <Skeleton className="h-32 w-full" />}
                {tab === tabKeys.summary && (
                    <div className="projects-summary-grid">
                        <section className="projects-panel">
                            <h2>Datos del proyecto</h2>
                            <dl className="projects-info">
                                {info('Cliente', customerName(i))}
                                {technical.map(({ label, value }) => (
                                    <div key={label}>
                                        <dt>{translate(label, locale)}</dt>
                                        <dd>
                                            {value == null
                                                ? '—'
                                                : typeof value === booleanType
                                                  ? translate(
                                                        value ? 'Sí' : 'No',
                                                        locale,
                                                    )
                                                  : String(value)}
                                        </dd>
                                    </div>
                                ))}
                                {info('Dirección', i.address)}
                                {info(
                                    'Referencia catastral',
                                    formatCadastralReference(
                                        i.cadastral_reference,
                                    ),
                                )}
                                {i.legalisation?.cups &&
                                    info('CUPS', i.legalisation.cups)}
                                {i.legalisation?.cau &&
                                    info(
                                        'Código de autoconsumo (CAU)',
                                        i.legalisation.cau,
                                    )}
                                {i.legalisation?.cie_number &&
                                    info(
                                        'Número del CIE',
                                        i.legalisation.cie_number,
                                    )}
                                {i.legalisation?.cie_date &&
                                    info(
                                        'Fecha del CIE',
                                        date(i.legalisation.cie_date),
                                    )}
                                {i.legalisation?.commissioning_reference &&
                                    info(
                                        'Registro de puesta en funcionamiento (Junta)',
                                        i.legalisation.commissioning_reference,
                                    )}
                                {i.legalisation?.commissioning_date &&
                                    info(
                                        'Fecha de puesta en funcionamiento',
                                        date(i.legalisation.commissioning_date),
                                    )}
                                {info('Comercial', i.commercial_name)}
                                {info('Técnico', i.technician_name)}
                            </dl>
                            {permissions.customer && i.person_id && (
                                <Link href={'/people/' + i.person_id}>
                                    Ver cliente
                                </Link>
                            )}
                            {i.coordinates && (
                                <a
                                    href={
                                        'https://www.google.com/maps/search/?api=1&query=' +
                                        i.coordinates
                                    }
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    Ver en el mapa
                                </a>
                            )}
                            {quotes.map((item) => (
                                <Link key={item.id} href={'/quotes/' + item.id}>
                                    {item.number} ·{' '}
                                    {quoteStates[item.status] || item.status}
                                    {item.amount !== undefined &&
                                        ' · ' + money(item.amount)}
                                </Link>
                            ))}
                            {permissions.customer && opportunity && (
                                <Link href={'/opportunities/' + opportunity.id}>
                                    {opportunity.code} · Ver oportunidad
                                </Link>
                            )}
                        </section>
                        <section className="projects-panel">
                            <h2>Fechas</h2>
                            {Object.entries(milestones)
                                .filter(([, value]) => value)
                                .map(([key, value]) => (
                                    <div
                                        className="projects-milestone"
                                        key={key}
                                    >
                                        {plannedMilestones.includes(key) ? (
                                            <CalendarDays size={15} />
                                        ) : (
                                            <CheckCircle2 size={15} />
                                        )}
                                        <span>{milestoneLabels[key]}</span>
                                        <time>{date(value)}</time>
                                    </div>
                                ))}
                            {permissions.catalog && (
                                <Link
                                    href={projectEntityUrl(
                                        '/inventory?view=needs&installation=' +
                                            i.id,
                                        page.url,
                                    )}
                                >
                                    Ver material necesario
                                </Link>
                            )}
                            {permissions.after_sales && (
                                <Link
                                    href={
                                        '/maintenance?view=installations&project=' +
                                        i.id
                                    }
                                >
                                    Ver postventa
                                </Link>
                            )}
                            <Link href={projectUrl(filters, i.id, 'activity')}>
                                Ver historial de cambios
                            </Link>
                        </section>
                        <ProjectPeople
                            projectId={i.id}
                            people={i.people || []}
                            customers={customers}
                            canManage={permissions.manage}
                            canOpen={permissions.customer}
                        />
                        {(i.site_notes || i.technical_notes) && (
                            <section className="projects-panel">
                                {i.site_notes && (
                                    <>
                                        <h2>Notas del emplazamiento</h2>
                                        <p className="whitespace-pre-wrap">
                                            {i.site_notes}
                                        </p>
                                    </>
                                )}
                                {i.technical_notes && (
                                    <>
                                        <h2>Notas técnicas</h2>
                                        <p className="whitespace-pre-wrap">
                                            {i.technical_notes}
                                        </p>
                                    </>
                                )}
                            </section>
                        )}
                    </div>
                )}
                {tab === tabKeys.summary && permissions.ai && (
                    <AreviaBriefing
                        projectId={i.id}
                        latest={latestAiGeneration}
                        canCreateTasks={permissions.planning}
                    />
                )}
                {tab === tabKeys.summary && permissions.manage && (
                    <div className="flex flex-wrap items-center gap-2">
                        {stateDecision && (
                            <ProjectState
                                key={stateDecision.action}
                                projectId={i.id}
                                name={reference}
                                decision={stateDecision}
                            />
                        )}
                        <ProjectDelete
                            projectId={i.id}
                            name={reference}
                            blockers={deletionBlockers}
                        />
                    </div>
                )}
                {tab === tabKeys.costs && costs && (
                    <ProjectCosts costs={costs} advance={advance} />
                )}
                {tab === tabKeys.equipment && (
                    <div className="grid min-w-0 gap-3">
                        <section className="projects-panel">
                            <header>
                                <h2>Equipos instalados</h2>
                                {permissions.assets && assetOptions && (
                                    <AssetDialog
                                        projectId={i.id}
                                        options={assetOptions}
                                    />
                                )}
                            </header>
                            {(records?.data as unknown as AssetRow[])?.map(
                                (asset) => (
                                    <AssetCard
                                        key={asset.id}
                                        projectId={i.id}
                                        asset={asset}
                                        options={assetOptions || null}
                                        canManage={!!permissions.assets}
                                        canRecord={permissions.planning}
                                    />
                                ),
                            )}
                            {!records?.data.length && (
                                <p className="projects-empty">
                                    No hay equipos registrados.
                                </p>
                            )}
                            {records && (
                                <PaginationBar
                                    links={records.links}
                                    total={records.total}
                                    noun="registros"
                                />
                            )}
                            {permissions.catalog && (
                                <Link
                                    href={projectEntityUrl(
                                        '/inventory?view=needs&installation=' +
                                            i.id,
                                        page.url,
                                    )}
                                >
                                    Ver material necesario
                                </Link>
                            )}
                        </section>
                        {monitoring && (
                            <ProjectMonitoring
                                projectId={i.id}
                                monitoring={monitoring}
                                canSync={!!permissions.sync}
                            />
                        )}
                    </div>
                )}
                {[
                    tabKeys.planning,
                    tabKeys.documents,
                    tabKeys.activity,
                ].includes(tab) && (
                    <section className="projects-panel">
                        <h2>{sectionTitles[tab]}</h2>
                        {tab === tabKeys.documents && (
                            <>
                                <h3>Expedientes técnicos</h3>
                                {dossiers.map((d) => (
                                    <p key={d.id}>
                                        {d.code} · {d.title} ·{' '}
                                        {recordStatus(d.status)}
                                    </p>
                                ))}
                                {dossiers.length > 0 && (
                                    <Link href="/engineering">
                                        Abrir expedientes técnicos
                                    </Link>
                                )}
                            </>
                        )}
                        {records?.data.length ? (
                            records.data.map((row) => (
                                <article
                                    className="projects-event"
                                    key={row.id}
                                >
                                    {tab === tabKeys.planning ? (
                                        <>
                                            <Link
                                                href={operationsOrderUrl(
                                                    row.id,
                                                    page.url,
                                                )}
                                            >
                                                <strong>
                                                    {row.number} · {row.title}
                                                </strong>
                                            </Link>
                                            <span>
                                                {recordStatus(row.status)} ·{' '}
                                                {row.assigned_user?.name ||
                                                    'Sin asignar'}
                                            </span>
                                            <time>
                                                {date(row.scheduled_start)} →{' '}
                                                {date(row.scheduled_end)}
                                            </time>
                                        </>
                                    ) : tab === tabKeys.documents ? (
                                        <>
                                            <a
                                                href={
                                                    '/work-orders/' +
                                                    row.work_order_id +
                                                    '/attachments/' +
                                                    row.id
                                                }
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <strong>
                                                    {row.original_name}
                                                </strong>
                                            </a>
                                            <span>
                                                {attachmentKinds[
                                                    row.kind || ''
                                                ] || 'Archivo'}
                                            </span>
                                            <time>{date(row.created_at)}</time>
                                        </>
                                    ) : (
                                        <>
                                            <strong>
                                                {eventLabels[row.event || ''] ||
                                                    translate(
                                                        row.event || '',
                                                        locale,
                                                    )}
                                            </strong>
                                            <span>{row.user?.name || '—'}</span>
                                            <time>{date(row.created_at)}</time>
                                        </>
                                    )}
                                </article>
                            ))
                        ) : (
                            <p className="projects-empty">
                                {tab === tabKeys.planning
                                    ? 'No hay órdenes de trabajo registradas.'
                                    : tab === tabKeys.documents
                                      ? 'No hay archivos adjuntos.'
                                      : 'No hay actividad registrada.'}
                            </p>
                        )}
                        {records && (
                            <PaginationBar
                                links={records.links}
                                total={records.total}
                                noun="registros"
                            />
                        )}
                        {tab === tabKeys.planning && permissions.manage && (
                            <Link
                                href={`/work-orders/create?installation=${i.id}`}
                            >
                                Nueva orden de trabajo
                            </Link>
                        )}
                        {tab === tabKeys.planning && (
                            <Link href="/operations/planning">
                                Abrir planificación de Operaciones
                            </Link>
                        )}
                        {tab === tabKeys.planning && activities.length > 0 && (
                            <>
                                <h3>Tareas y visitas</h3>
                                {activities.map((activity) => (
                                    <article
                                        className="projects-event"
                                        key={activity.id}
                                    >
                                        <strong>{activity.title}</strong>
                                        <span>
                                            {activityTypes[activity.type] ||
                                                activity.type}{' '}
                                            ·{' '}
                                            {activityStates[activity.status] ||
                                                activity.status}{' '}
                                            ·{' '}
                                            {activity.assigned_user?.name ||
                                                'Sin asignar'}
                                        </span>
                                        {activity.due_at && (
                                            <time>{date(activity.due_at)}</time>
                                        )}
                                    </article>
                                ))}
                            </>
                        )}
                        {tab === tabKeys.planning && (
                            <Link
                                href={
                                    '/operations/activities?installation=' +
                                    i.id
                                }
                            >
                                Gestionar tareas y visitas
                            </Link>
                        )}
                    </section>
                )}
            </PageShell>
        </>
    );
}
