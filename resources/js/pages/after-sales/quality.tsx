import { Form, Head, Link } from '@inertiajs/react';
import {
    CalendarClock,
    ChevronRight,
    History,
    RefreshCw,
    UserRoundCheck,
} from 'lucide-react';
import { useState } from 'react';
import { CorrectivePlanBoard } from '@/components/after-sales/corrective-plan-board';
import type {
    CorrectiveDeviationOption,
    CorrectivePlan,
} from '@/components/after-sales/corrective-plan-board';
import {
    AfterSalesPage,
    date,
    dateTime,
    EmptyList,
    Indicators,
    label,
    ListFilters,
    ListFooter,
    qualityViews,
} from '@/components/after-sales/shared';
import type {
    ListFilterValues,
    ListPagination,
} from '@/components/after-sales/shared';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type User = { id: number; name: string };
type Event = {
    id: number;
    event: string;
    from_status: string | null;
    to_status: string | null;
    note: string | null;
    created_at: string;
    actor: User | null;
};
type Deviation = {
    id: number;
    reference: string;
    business_line: string;
    category: string;
    severity: 'medium' | 'high' | 'critical';
    status: 'open' | 'confirmed' | 'dismissed' | 'resolved';
    planned_value: string | null;
    actual_value: string | null;
    variance_percent: string | null;
    tolerance_percent: string | null;
    unit: string | null;
    summary: string;
    detection_context: Record<string, unknown> | null;
    review_due_on: string;
    detected_at: string;
    resolution_note: string | null;
    assignee: User | null;
    assets: { id: number; asset_tag: string; name: string }[];
    events: Event[];
    corrective_plans: { id: number; code: string; status: string }[];
    cycle: {
        id: number;
        maintenance_plan_id: number;
        period_starts_on: string;
        period_ends_on: string;
        completed_at: string | null;
        plan: string;
        installation: {
            id: number;
            project_reference: string | null;
            site_name: string | null;
            service_type: string;
        };
        ticket: { id: number; number: string; reopened_count: number } | null;
        work_order: { id: number; number: string } | null;
    };
};
type Props = {
    deviations: Deviation[];
    correctivePlans: CorrectivePlan[];
    filters: ListFilterValues;
    view: 'deviations' | 'plans';
    pagination: ListPagination;
    deviationOptions?: CorrectiveDeviationOption[];
    summary: {
        open: number;
        confirmed: number;
        overdue: number;
        affected_assets: number;
        quality_score: number | null;
        completed_cycles: number;
        active_corrective_plans: number;
        overdue_corrective_actions: number;
        pending_improvement_decisions: number;
        conflicting_improvement_proposals: number;
        deviations: number;
        plannable: number;
        corrective_plans: number;
    };
    businessLines: string[];
    users: User[];
    canViewFinancials: boolean;
};

const categories = [
    'duration',
    'travel',
    'materials',
    'recurrence',
    'evidence',
    'documents',
];
const statuses = ['open', 'confirmed', 'dismissed', 'resolved'];
const planStatuses = [
    'draft',
    'in_progress',
    'verification',
    'effective',
    'ineffective',
    'closed',
];
const choice = (key: string, text: string, values: string[]) => ({
    key,
    label: text,
    options: values.map((value): [string, string] => [value, label(value)]),
});

export default function RecurringServiceQuality({
    deviations,
    correctivePlans,
    view,
    pagination,
    deviationOptions,
    filters,
    summary,
    businessLines,
    users,
    canViewFinancials,
}: Props) {
    const path = '/quality/service';
    const registered =
        view === 'plans' ? summary.corrective_plans : summary.deviations;
    const responsible = {
        key: 'assigned_to',
        label: 'Responsable',
        options: users.map((user): [string, string] => [
            String(user.id),
            user.name,
        ]),
    };

    return (
        <>
            <Head title="Calidad" />
            <AfterSalesPage
                title="Calidad"
                description="Diferencias entre lo previsto y lo realizado en cada visita, y cómo corregirlas."
                views={qualityViews(view, {
                    deviations: summary.open + summary.confirmed,
                    plans: summary.active_corrective_plans,
                    improvements: summary.pending_improvement_decisions,
                })}
                actions={
                    <Form action="/after-sales/quality/analyse" method="post">
                        <Button variant="outline">
                            <RefreshCw /> Analizar visitas terminadas
                        </Button>
                    </Form>
                }
            >
                <Indicators
                    items={
                        view === 'plans'
                            ? [
                                  {
                                      label: 'Planes en marcha',
                                      value: summary.active_corrective_plans,
                                  },
                                  {
                                      label: 'Acciones atrasadas',
                                      value: summary.overdue_corrective_actions,
                                      attention: true,
                                  },
                              ]
                            : [
                                  {
                                      label: 'Nivel de calidad',
                                      value:
                                          summary.quality_score === null
                                              ? null
                                              : `${summary.quality_score}%`,
                                  },
                                  {
                                      label: 'Visitas analizadas',
                                      value: summary.completed_cycles,
                                  },
                                  {
                                      label: 'Por revisar',
                                      value: summary.open,
                                      attention: true,
                                  },
                                  {
                                      label: 'Confirmadas',
                                      value: summary.confirmed,
                                  },
                                  {
                                      label: 'Revisión atrasada',
                                      value: summary.overdue,
                                      attention: true,
                                  },
                                  {
                                      label: 'Equipos afectados',
                                      value: summary.affected_assets,
                                  },
                              ]
                    }
                />
                {registered > 0 && (
                    <ListFilters
                        key={view}
                        path={path}
                        filters={filters}
                        selects={
                            view === 'plans'
                                ? [
                                      choice('status', 'Estado', planStatuses),
                                      responsible,
                                  ]
                                : [
                                      choice('status', 'Estado', statuses),
                                      choice(
                                          'category',
                                          'Tipo de desviación',
                                          categories,
                                      ),
                                      choice(
                                          'business_line',
                                          'Línea de negocio',
                                          businessLines,
                                      ),
                                      responsible,
                                  ]
                        }
                    />
                )}
                {view === 'plans' ? (
                    <CorrectivePlanBoard
                        plans={correctivePlans}
                        users={users}
                        deviations={deviationOptions}
                        canPrepare={summary.plannable > 0}
                        empty={
                            <EmptyList
                                registered={registered}
                                none="No hay planes correctivos."
                            />
                        }
                    />
                ) : (
                    <section className="grid gap-4">
                        {deviations.map((deviation) => (
                            <DeviationCard
                                key={deviation.id}
                                deviation={deviation}
                                users={users}
                                canViewFinancials={canViewFinancials}
                            />
                        ))}
                        {!deviations.length && (
                            <EmptyList
                                registered={registered}
                                none="No hay desviaciones registradas."
                            />
                        )}
                    </section>
                )}
                <ListFooter
                    path={path}
                    filters={filters}
                    pagination={pagination}
                    noun={view === 'plans' ? 'planes' : 'desviaciones'}
                />
            </AfterSalesPage>
        </>
    );
}

function DeviationCard({
    deviation,
    users,
    canViewFinancials,
}: {
    deviation: Deviation;
    users: User[];
    canViewFinancials: boolean;
}) {
    const overdue =
        ['open', 'confirmed'].includes(deviation.status) &&
        deviation.review_due_on < new Date().toISOString().slice(0, 10);

    return (
        <article className="rounded-lg border">
            <div className="grid gap-4 p-4 lg:grid-cols-[1fr_auto]">
                <div className="grid gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-xs text-muted-foreground">
                            {deviation.reference}
                        </span>
                        <Badge
                            variant={
                                deviation.severity === 'critical'
                                    ? 'destructive'
                                    : deviation.severity === 'high'
                                      ? 'secondary'
                                      : 'outline'
                            }
                        >
                            {label(deviation.severity)}
                        </Badge>
                        <Badge
                            variant={
                                deviation.status === 'open'
                                    ? 'secondary'
                                    : 'outline'
                            }
                        >
                            {label(deviation.status)}
                        </Badge>
                        <Badge variant="outline">
                            {label(deviation.category)}
                        </Badge>
                        <Badge variant="outline">
                            {label(deviation.business_line)}
                        </Badge>
                    </div>
                    <div>
                        <h2 className="font-medium">{deviation.summary}</h2>
                        <p className="text-sm text-muted-foreground">
                            {deviation.cycle.plan} ·{' '}
                            {deviation.cycle.installation.project_reference ||
                                deviation.cycle.installation.site_name ||
                                `#${deviation.cycle.installation.id}`}
                        </p>
                    </div>
                    <div className="grid gap-2 text-sm sm:grid-cols-2 xl:grid-cols-4">
                        <Datum
                            label="Previsto"
                            value={measurement(
                                deviation.planned_value,
                                deviation.unit,
                                deviation.category,
                                canViewFinancials,
                            )}
                        />
                        <Datum
                            label="Real"
                            value={measurement(
                                deviation.actual_value,
                                deviation.unit,
                                deviation.category,
                                canViewFinancials,
                            )}
                        />
                        <Datum
                            label="Variance"
                            value={
                                deviation.variance_percent === null
                                    ? '—'
                                    : `${deviation.variance_percent}%`
                            }
                        />
                        <Datum
                            label="Tolerance"
                            value={
                                deviation.tolerance_percent === null
                                    ? '—'
                                    : `${deviation.tolerance_percent}%`
                            }
                        />
                    </div>
                    <div className="flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground">
                        <span
                            className={
                                overdue ? 'font-medium text-destructive' : ''
                            }
                        >
                            <CalendarClock className="mr-1 inline size-3" />
                            Review by {date(deviation.review_due_on)}
                        </span>
                        <span>
                            <UserRoundCheck className="mr-1 inline size-3" />
                            {deviation.assignee?.name || 'Unassigned'}
                        </span>
                        {deviation.cycle.work_order ? (
                            <Link
                                className="hover:underline"
                                href={`/work-orders?order=${deviation.cycle.work_order.id}`}
                            >
                                Work order {deviation.cycle.work_order.number}
                            </Link>
                        ) : null}
                        {deviation.assets.length > 0 ? (
                            <span>
                                {deviation.assets.length} equipos afectados
                            </span>
                        ) : null}
                    </div>
                </div>
                <div className="flex items-start gap-2">
                    <HistoryDialog deviation={deviation} />
                    <ReviewDialog deviation={deviation} users={users} />
                </div>
            </div>
            {deviation.resolution_note ? (
                <div className="border-t px-4 py-3 text-sm">
                    <span className="font-medium">Review note:</span>{' '}
                    {deviation.resolution_note}
                </div>
            ) : null}
        </article>
    );
}

function ReviewDialog({
    deviation,
    users,
}: {
    deviation: Deviation;
    users: User[];
}) {
    const [open, setOpen] = useState(false);
    const actions =
        deviation.status === 'open'
            ? ['assign', 'confirm', 'dismiss']
            : deviation.status === 'confirmed'
              ? ['assign', 'resolve']
              : ['reopen'];

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm">
                    Revisar <ChevronRight />
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Revisar {deviation.reference}</DialogTitle>
                </DialogHeader>
                <Form
                    action={`/after-sales/quality/deviations/${deviation.id}`}
                    method="patch"
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    <div className="grid gap-2">
                        <Label htmlFor={`action-${deviation.id}`}>
                            Decision
                        </Label>
                        <select
                            id={`action-${deviation.id}`}
                            name="action"
                            defaultValue={actions[0]}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            {actions.map((action) => (
                                <option key={action} value={action}>
                                    {label(action)}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`assigned-${deviation.id}`}>
                            Responsible
                        </Label>
                        <select
                            id={`assigned-${deviation.id}`}
                            name="assigned_to"
                            defaultValue={deviation.assignee?.id ?? ''}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Keep current</option>
                            {users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`due-${deviation.id}`}>
                            Review due date
                        </Label>
                        <Input
                            id={`due-${deviation.id}`}
                            name="review_due_on"
                            type="date"
                            min={new Date().toISOString().slice(0, 10)}
                            defaultValue={deviation.review_due_on}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`note-${deviation.id}`}>
                            Decision note
                        </Label>
                        <Textarea
                            id={`note-${deviation.id}`}
                            name="note"
                            placeholder="Explain the evidence reviewed and the decision taken."
                        />
                    </div>
                    <Button>Record review</Button>
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function HistoryDialog({ deviation }: { deviation: Deviation }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    <History />
                    History
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Historial de {deviation.reference}
                    </DialogTitle>
                </DialogHeader>
                <div className="grid max-h-[60vh] gap-3 overflow-y-auto">
                    {deviation.events.map((event) => (
                        <div key={event.id} className="border-l-2 pl-3 text-sm">
                            <div className="font-medium">
                                {label(event.event)}
                                {event.from_status && event.to_status
                                    ? ` · ${label(event.from_status)} → ${label(event.to_status)}`
                                    : ''}
                            </div>
                            <div className="text-xs text-muted-foreground">
                                {dateTime(event.created_at)} ·{' '}
                                {event.actor?.name || 'System'}
                            </div>
                            {event.note ? (
                                <p className="mt-1">{event.note}</p>
                            ) : null}
                        </div>
                    ))}
                </div>
            </DialogContent>
        </Dialog>
    );
}

function Datum({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <div className="text-xs text-muted-foreground">{label}</div>
            <div className="font-medium">{value}</div>
        </div>
    );
}
const measurement = (
    value: string | null,
    unit: string | null,
    category: string,
    canViewFinancials: boolean,
) => {
    if (category === 'materials' && !canViewFinancials) {
        return 'Restringido';
    }

    if (value === null) {
        return '—';
    }

    if (unit === 'EUR') {
        return new Intl.NumberFormat('es-ES', {
            style: 'currency',
            currency: 'EUR',
        }).format(Number(value));
    }

    return `${Number(value).toLocaleString()}${unit ? ` ${unit}` : ''}`;
};

RecurringServiceQuality.layout = {
    breadcrumbs: [{ title: 'Calidad', href: '/quality/service' }],
};
