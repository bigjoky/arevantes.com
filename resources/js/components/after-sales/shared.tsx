import '../../../css/projects-mobile.css';
import { Link, router, usePage } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { PageHeader, PageShell, PaginationBar } from '@/components/page-shell';
import type { PaginationLink } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type ListFilterValues = Record<
    string,
    string | number | null | undefined
>;
export type ListPagination = { links: PaginationLink[]; total: number };

/** Shared frame: the five sections differ in content, never in structure. */
export function AfterSalesPage({
    title,
    description,
    actions,
    views,
    children,
}: {
    title: string;
    description: string;
    actions?: ReactNode;
    views?: { label: string; href: string; active: boolean; count?: number }[];
    children: ReactNode;
}) {
    const { ownProjectsOnly } = usePage<{ ownProjectsOnly?: boolean }>().props;

    return (
        <PageShell className="projects-workspace">
            <PageHeader
                title={title}
                description={description}
                actions={actions}
            />
            {views && (
                <nav aria-label="Vistas del apartado" className="shell-tabs">
                    {views.map((view) => (
                        <Link
                            key={view.href}
                            href={view.href}
                            aria-current={view.active ? 'page' : undefined}
                            className="shell-tab"
                        >
                            {view.label}
                            {view.count ? (
                                <span className="ml-1 text-muted-foreground">
                                    ({view.count})
                                </span>
                            ) : null}
                        </Link>
                    ))}
                </nav>
            )}
            {ownProjectsOnly && (
                <p className="text-sm text-muted-foreground">
                    Solo ves la postventa de tus proyectos y de tus clientes.
                </p>
            )}
            {children}
        </PageShell>
    );
}

export const qualityViews = (
    active: 'deviations' | 'plans' | 'improvements',
    counts: Partial<Record<'deviations' | 'plans' | 'improvements', number>>,
) => [
    {
        label: 'Desviaciones',
        href: '/quality/service',
        active: active === 'deviations',
        count: counts.deviations,
    },
    {
        label: 'Planes correctivos',
        href: '/quality/service?view=plans',
        active: active === 'plans',
        count: counts.plans,
    },
    {
        label: 'Mejoras',
        href: '/improvement-decisions',
        active: active === 'improvements',
        count: counts.improvements,
    },
];

export type Indicator = {
    label: string;
    value: string | number | null | undefined;
    attention?: boolean;
};

/** An indicator without data says nothing, so it is not drawn. */
export function Indicators({ items }: { items: Indicator[] }) {
    const visible = items.filter(
        ({ value }) => value !== null && value !== undefined && value !== 0,
    );

    if (!visible.length) {
        return null;
    }

    return (
        <dl className="flex flex-wrap gap-x-8 gap-y-3 rounded-md border bg-card px-4 py-3">
            {visible.map(({ label, value, attention }) => (
                <div key={label}>
                    <dt className="text-xs text-muted-foreground">{label}</dt>
                    <dd
                        className={cn(
                            'text-lg font-semibold',
                            attention && 'text-destructive',
                        )}
                    >
                        {value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

const query = (filters: ListFilterValues) =>
    Object.fromEntries(
        Object.entries(filters).filter(
            ([, value]) =>
                value !== '' && value !== null && value !== undefined,
        ),
    );

export function ListFilters({
    path,
    filters,
    searchLabel,
    selects = [],
    states,
    counts,
    project,
}: {
    path: string;
    filters: ListFilterValues;
    searchLabel?: string;
    selects?: { key: string; label: string; options: [string, string][] }[];
    states?: [string, string][];
    counts?: Record<string, number>;
    project?: { id: number; name: string } | null;
}) {
    const [search, setSearch] = useState(String(filters.search ?? ''));
    const update = (patch: ListFilterValues) =>
        router.get(
            path,
            query({
                ...filters,
                search,
                ticket: '',
                plan: '',
                page: '',
                ...patch,
            }),
            { preserveScroll: true, preserveState: true },
        );
    const active = Object.entries(filters).some(
        ([key, value]) =>
            !['view', 'per_page', 'page'].includes(key) &&
            value !== '' &&
            value !== null,
    );

    return (
        <>
            {(searchLabel || selects.length > 0 || active) && (
                <form
                    className="grid grid-cols-2 gap-3 rounded-md border bg-card p-3 sm:flex sm:flex-wrap sm:items-end"
                    onSubmit={(event) => {
                        event.preventDefault();
                        update({});
                    }}
                >
                    {searchLabel && (
                        <div className="col-span-2 flex min-w-0 gap-2 sm:min-w-72 sm:flex-1">
                            <label className="projects-search">
                                <Search size={15} />
                                <input
                                    type="search"
                                    aria-label={searchLabel}
                                    placeholder={searchLabel}
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                            <Button
                                type="submit"
                                variant="outline"
                                className="h-auto"
                            >
                                Buscar
                            </Button>
                        </div>
                    )}
                    {selects.map(({ key, label, options }) => (
                        <label
                            key={key}
                            className="grid min-w-0 gap-1 text-xs text-muted-foreground"
                        >
                            {label}
                            <select
                                className="w-full max-w-none! sm:w-auto"
                                value={String(filters[key] ?? '')}
                                onChange={(event) =>
                                    update({ [key]: event.target.value })
                                }
                            >
                                <option value="">Cualquiera</option>
                                {options.map(([value, text]) => (
                                    <option key={value} value={value}>
                                        {text}
                                    </option>
                                ))}
                            </select>
                        </label>
                    ))}
                    {active && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                setSearch('');
                                router.get(
                                    path,
                                    query({
                                        view: filters.view,
                                        per_page: filters.per_page,
                                    }),
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                );
                            }}
                        >
                            Limpiar filtros
                        </Button>
                    )}
                </form>
            )}
            {project && (
                <p className="flex flex-wrap items-center gap-2 text-sm">
                    <span>Solo del proyecto</span>
                    <strong>{project.name}</strong>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => update({ installation: '' })}
                    >
                        <X /> Ver todos los proyectos
                    </Button>
                </p>
            )}
            {states && (
                <nav
                    className="projects-quick-filters"
                    aria-label="Filtrar por estado"
                >
                    {states.map(([key, label]) => (
                        <Button
                            key={key}
                            variant="outline"
                            aria-pressed={String(filters.status ?? '') === key}
                            onClick={() => update({ status: key })}
                        >
                            {label}
                            {counts && (
                                <span>{counts[key || 'total'] ?? 0}</span>
                            )}
                        </Button>
                    ))}
                </nav>
            )}
        </>
    );
}

export function ListFooter({
    path,
    filters,
    pagination,
    noun,
}: {
    path: string;
    filters: ListFilterValues;
    pagination: ListPagination;
    noun: string;
}) {
    if (pagination.total === 0) {
        return null;
    }

    return (
        <div className="projects-pagination">
            <PaginationBar
                links={pagination.links}
                total={pagination.total}
                noun={noun}
            />
            <label>
                Por página
                <select
                    value={String(filters.per_page ?? 15)}
                    onChange={(event) =>
                        router.get(
                            path,
                            query({
                                ...filters,
                                per_page: event.target.value,
                                page: '',
                            }),
                            { preserveScroll: true },
                        )
                    }
                >
                    {[10, 15, 30, 50].map((size) => (
                        <option key={size} value={size}>
                            {size}
                        </option>
                    ))}
                </select>
            </label>
        </div>
    );
}

/** Nothing registered yet and nothing found are different answers. */
export function EmptyList({
    registered,
    none,
}: {
    registered: number;
    none: string;
}) {
    return (
        <p className="projects-empty">
            {registered > 0 ? 'Nada coincide con estos filtros.' : none}
        </p>
    );
}

export const installationName = (
    installation:
        | {
              id: number;
              project_reference: string | null;
              site_name: string | null;
          }
        | null
        | undefined,
) =>
    installation
        ? installation.project_reference ||
          installation.site_name ||
          `#${installation.id}`
        : '—';

const labels: Record<string, string> = {
    // Incidents
    low: 'Baja',
    normal: 'Normal',
    high: 'Alta',
    urgent: 'Urgente',
    open: 'Abierta',
    assigned: 'Asignada',
    in_progress: 'En curso',
    resolved: 'Resuelta',
    closed: 'Cerrada',
    incident: 'Avería',
    maintenance: 'Mantenimiento',
    warranty: 'Garantía',
    inspection: 'Inspección',
    // Plans
    standard: 'Estándar',
    priority: 'Prioritario',
    critical: 'Crítico',
    preventive: 'Preventivo',
    labour: 'Mano de obra',
    parts_and_labour: 'Piezas y mano de obra',
    full: 'Cobertura completa',
    // Notices
    email: 'Correo electrónico',
    phone: 'Teléfono',
    whatsapp: 'WhatsApp',
    portal: 'Portal del cliente',
    // Quality
    confirmed: 'Confirmada',
    dismissed: 'Descartada',
    duration: 'Duración',
    travel: 'Desplazamiento',
    materials: 'Materiales',
    recurrence: 'Repetición',
    evidence: 'Evidencias',
    documents: 'Documentos',
    medium: 'Media',
    draft: 'Borrador',
    verification: 'En verificación',
    effective: 'Eficaz',
    ineffective: 'No eficaz',
    completed: 'Completada',
    cancelled: 'Cancelada',
    process: 'Proceso',
    training: 'Formación',
    template: 'Plantilla',
    scope: 'Alcance',
    scheduling: 'Planificación',
    external: 'Causa externa',
    unknown: 'Desconocida',
    corrective: 'Correctiva',
    assign: 'Asignar responsable',
    confirm: 'Confirmar',
    dismiss: 'Descartar',
    resolve: 'Resolver',
    reopen: 'Reabrir',
    // Business lines
    solar: 'Solar',
    aerothermal: 'Aerotermia',
    ev_charger: 'Cargador eléctrico',
    electrical: 'Electricidad',
    security: 'Seguridad',
};

export const label = (value: string) =>
    labels[value] ??
    value
        .replaceAll('_', ' ')
        .replace(/^./, (letter) => letter.toLocaleUpperCase());
export const date = (value: string) =>
    new Intl.DateTimeFormat('es-ES', { dateStyle: 'medium' }).format(
        new Date(`${value.slice(0, 10)}T12:00:00`),
    );
export const dateTime = (value: string) =>
    new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
export const today = () => new Date().toISOString().slice(0, 10);
export const isPast = (value: string) => value.slice(0, 10) < today();
export const currency = (value: number) =>
    new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR',
    }).format(value);
export const duration = (value: number | null) => {
    if (value === null) {
        return null;
    }

    if (value < 60) {
        return `${value} min`;
    }

    return value < 2880
        ? `${Math.round((value / 60) * 10) / 10} h`
        : `${Math.round(value / 1440)} d`;
};
