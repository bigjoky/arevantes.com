import { Link, router } from '@inertiajs/react';
import {
    CalendarClock,
    CircleDollarSign,
    PackageSearch,
    PenLine,
    Plus,
    ShieldCheck,
    Wrench,
} from 'lucide-react';
import { useId, useState } from 'react';
import { ScheduleWarningReason } from '@/components/operations/schedule-warning-reason';
import Dialog, {
    ProjectDialogContent as DialogContent,
} from '@/components/projects/protected-dialog';
import Form from '@/components/projects/protected-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    Installation,
    Plan,
    ServiceCapacity,
    ServiceCycleCommitment,
    ServiceEconomics,
    SlaPolicy,
    StockProduct,
    User,
    WorkTemplate,
} from './service-types';
import { currency, date, dateTime, label, today } from './shared';

const minutes = (value: number) => `${Math.round((value / 60) * 10) / 10} h`;

export function PlanDialog({
    contractMode = false,
    installations,
    users,
    templates,
    plan,
    defaultInstallationId,
}: {
    defaultInstallationId?: number;
    contractMode?: boolean;
    installations?: Installation[];
    users: User[];
    templates: WorkTemplate[];
    plan?: Plan;
}) {
    const [open, setOpen] = useState(false);
    const [chosenId, setInstallationId] = useState(
        String(plan?.installation.id ?? defaultInstallationId ?? ''),
    );
    const installationId = chosenId || String(installations?.[0]?.id ?? '');
    const installation = installations?.find(
        (item) => String(item.id) === installationId,
    );

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);

                if (value && !installations) {
                    router.reload({ only: ['installations'] });
                }
            }}
        >
            <DialogTrigger asChild>
                <Button
                    variant={plan ? 'outline' : 'default'}
                    size={plan ? 'sm' : 'default'}
                >
                    {plan ? <PenLine /> : <Plus />}{' '}
                    {plan
                        ? 'Edit'
                        : contractMode
                          ? 'New service contract'
                          : 'New plan'}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {plan
                            ? `Editar ${plan.name}`
                            : contractMode
                              ? 'New service contract'
                              : 'New maintenance plan'}
                    </DialogTitle>
                </DialogHeader>
                {!installations ? (
                    <p className="text-sm">Cargando proyectos…</p>
                ) : (
                    <Form
                        action={
                            plan
                                ? `/after-sales/plans/${plan.id}`
                                : '/after-sales/plans'
                        }
                        method={plan ? 'patch' : 'post'}
                        onSuccess={() => setOpen(false)}
                        className="grid gap-4"
                    >
                        <SelectField
                            label="Proyecto"
                            name="installation_id"
                            options={installations.map((i) => [
                                String(i.id),
                                i.project_reference ||
                                    i.site_name ||
                                    `#${i.id}`,
                            ])}
                            value={installationId}
                            onValueChange={setInstallationId}
                        />
                        <Field
                            label="Plan name"
                            name="name"
                            value={plan?.name}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <SelectField
                                label="Service level"
                                name="service_level"
                                value={plan?.service_level ?? 'standard'}
                                options={[
                                    ['standard', 'Estándar'],
                                    ['priority', 'Prioritario'],
                                    ['critical', 'Crítico'],
                                ]}
                            />
                            <SelectField
                                label="Coverage"
                                name="coverage_type"
                                value={plan?.coverage_type ?? 'preventive'}
                                options={[
                                    ['preventive', 'Preventivo'],
                                    ['labour', 'Mano de obra'],
                                    [
                                        'parts_and_labour',
                                        'Piezas y mano de obra',
                                    ],
                                    ['full', 'Cobertura completa'],
                                ]}
                            />
                        </div>
                        {installation?.assets?.length ? (
                            <fieldset className="grid gap-2 rounded-md border p-3">
                                <legend className="px-1 text-sm font-medium">
                                    Covered assets
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {installation.assets.map((asset) => (
                                        <label
                                            key={asset.id}
                                            className="flex items-start gap-2 text-sm"
                                        >
                                            <input
                                                type="checkbox"
                                                name="covered_asset_ids[]"
                                                value={asset.id}
                                                defaultChecked={plan?.covered_assets.some(
                                                    (item) =>
                                                        item.id === asset.id,
                                                )}
                                            />
                                            <span>
                                                {asset.asset_tag} · {asset.name}
                                                <span className="block text-xs text-muted-foreground">
                                                    {label(asset.category)}
                                                </span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        ) : null}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <SelectField
                                label="Technician"
                                name="assigned_user_id"
                                options={[
                                    ['none', 'Unassigned'],
                                    ...users.map((user) => [
                                        String(user.id),
                                        user.name,
                                    ]),
                                ]}
                                value={
                                    plan?.assigned_user
                                        ? String(plan.assigned_user.id)
                                        : 'none'
                                }
                            />
                            <SelectField
                                label="Work template"
                                name="work_order_template_id"
                                options={[
                                    ['none', 'Default checklist'],
                                    ...templates.map((template) => [
                                        String(template.id),
                                        template.name,
                                    ]),
                                ]}
                                value={
                                    plan?.template
                                        ? String(plan.template.id)
                                        : 'none'
                                }
                            />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-4">
                            <Field
                                label="Frequency (months)"
                                name="interval_months"
                                type="number"
                                value={String(plan?.interval_months ?? 12)}
                            />
                            <Field
                                label="Generation lead (days)"
                                name="lead_days"
                                type="number"
                                value={String(plan?.lead_days ?? 14)}
                            />
                            <Field
                                label="Included visits/year"
                                name="included_visits"
                                type="number"
                                value={plan?.included_visits?.toString()}
                            />
                            <Field
                                label="Renewal notice (days)"
                                name="renewal_notice_days"
                                type="number"
                                value={String(plan?.renewal_notice_days ?? 30)}
                            />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Response commitment (minutes)"
                                name="response_minutes"
                                type="number"
                                value={plan?.response_minutes?.toString()}
                            />
                            <Field
                                label="Resolution target (minutes)"
                                name="resolution_minutes"
                                type="number"
                                value={plan?.resolution_minutes?.toString()}
                            />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Inicio"
                                name="starts_on"
                                type="date"
                                value={plan?.starts_on?.slice(0, 10) ?? today()}
                            />
                            <Field
                                label="First due"
                                name="next_due_on"
                                type="date"
                                value={
                                    plan?.next_due_on?.slice(0, 10) ?? today()
                                }
                            />
                            <Field
                                label="Contract ends"
                                name="contract_ends_on"
                                type="date"
                                value={plan?.contract_ends_on?.slice(0, 10)}
                            />
                        </div>
                        <div className="grid gap-4 rounded-md border p-3 sm:grid-cols-3">
                            <SelectField
                                label="Billing frequency"
                                name="billing_frequency_months"
                                value={
                                    plan?.billing_frequency_months
                                        ? String(plan.billing_frequency_months)
                                        : 'none'
                                }
                                options={[
                                    ['none', 'No recurring forecast'],
                                    ['1', 'Monthly'],
                                    ['3', 'Quarterly'],
                                    ['12', 'Anual'],
                                ]}
                            />
                            <Field
                                label="Amount (€)"
                                name="billing_amount"
                                type="number"
                                value={plan?.billing_amount ?? undefined}
                            />
                            <Field
                                label="Next billing forecast"
                                name="next_billing_on"
                                type="date"
                                value={plan?.next_billing_on?.slice(0, 10)}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label>Maintenance scope</Label>
                            <textarea
                                name="scope"
                                defaultValue={plan?.scope ?? ''}
                                className="min-h-24 rounded-md border bg-transparent p-3 text-sm"
                            />
                        </div>
                        <input
                            type="hidden"
                            name="generate_work_order"
                            value="0"
                        />
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                name="generate_work_order"
                                value="1"
                                defaultChecked={
                                    plan?.generate_work_order ?? true
                                }
                            />
                            Generate work order automatically
                        </label>
                        {plan ? (
                            <div className="grid gap-2">
                                <Label>Change note</Label>
                                <textarea
                                    name="change_note"
                                    required
                                    minLength={5}
                                    className="min-h-20 rounded-md border bg-transparent p-3 text-sm"
                                    placeholder="Explain what changed and why…"
                                />
                            </div>
                        ) : null}
                        <Button>{plan ? 'Save changes' : 'Create plan'}</Button>
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

export function PreventiveMaterialsDialog({
    plan,
    products,
}: {
    plan: Plan;
    products?: StockProduct[];
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);

                if (value && !products) {
                    router.reload({ only: ['stockProducts'] });
                }
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    <PackageSearch /> Spares
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Preventive demand · {plan.name}</DialogTitle>
                </DialogHeader>
                <p className="text-sm text-muted-foreground">
                    Forecast only. These quantities do not reserve stock or
                    create purchase documents.
                </p>
                <div className="grid gap-2">
                    {plan.preventive_materials.map((material) => (
                        <div
                            key={material.id}
                            className="flex flex-wrap items-center justify-between gap-3 rounded-md border p-3 text-sm"
                        >
                            <div>
                                <div className="font-medium">
                                    {material.product.name}
                                    {material.product.sku
                                        ? ` · ${material.product.sku}`
                                        : ''}
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {material.quantity_per_visit} per visit ·{' '}
                                    {material.expected_usage_percent}% expected
                                    · minimum stock {material.minimum_stock}
                                </div>
                            </div>
                            <Form
                                action={`/after-sales/plans/${plan.id}/materials/${material.id}`}
                                method="delete"
                            >
                                <input
                                    type="hidden"
                                    name="change_note"
                                    value={`Retirado ${material.product.name} de la previsión del plan.`}
                                />
                                <Button size="sm" variant="ghost">
                                    Remove
                                </Button>
                            </Form>
                        </div>
                    ))}
                    {plan.preventive_materials.length === 0 ? (
                        <Empty text="No preventive materials configured." />
                    ) : null}
                </div>
                {!products ? (
                    <p className="text-sm">Cargando materiales…</p>
                ) : (
                    <Form
                        action={`/after-sales/plans/${plan.id}/materials`}
                        method="post"
                        className="grid gap-4 border-t pt-4"
                    >
                        <SelectField
                            label="Stock product"
                            name="product_id"
                            options={products.map((product) => [
                                String(product.id),
                                `${product.name}${product.sku ? ` · ${product.sku}` : ''} · ${label(product.supply_criticality)}`,
                            ])}
                        />
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field
                                label="Quantity per visit"
                                name="quantity_per_visit"
                                type="number"
                                step="0.001"
                                value="1"
                            />
                            <Field
                                label="Expected usage (%)"
                                name="expected_usage_percent"
                                type="number"
                                step="0.01"
                                value="100"
                            />
                            <Field
                                label="Minimum free stock"
                                name="minimum_stock"
                                type="number"
                                step="0.001"
                                value="0"
                            />
                        </div>
                        <Field label="Operational notes" name="notes" />
                        <div className="grid gap-2">
                            <Label>Change note</Label>
                            <textarea
                                name="change_note"
                                required
                                minLength={5}
                                className="min-h-20 rounded-md border bg-transparent p-3 text-sm"
                                placeholder="Why is this spare expected for the plan?"
                            />
                        </div>
                        <Button disabled={products.length === 0}>
                            Save preventive forecast
                        </Button>
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

export function SlaDialog({ policies }: { policies: SlaPolicy[] }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <ShieldCheck /> SLA policies
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Service-level policies</DialogTitle>
                </DialogHeader>
                <div className="grid gap-2">
                    {policies.map((policy) => (
                        <div
                            key={policy.id}
                            className="rounded border p-3 text-sm"
                        >
                            <div className="font-medium">
                                {policy.name} · {label(policy.priority)}
                            </div>
                            <div className="text-muted-foreground">
                                Response {policy.first_response_minutes} min ·
                                Resolution {policy.resolution_minutes} min ·
                                Escalate {policy.escalation_minutes} min
                            </div>
                        </div>
                    ))}
                </div>
                <Form
                    action="/after-sales/sla-policies"
                    method="post"
                    onSuccess={() => setOpen(false)}
                    className="grid gap-3 border-t pt-4"
                >
                    <Field label="Policy name" name="name" />
                    <SelectField
                        label="Priority"
                        name="priority"
                        options={['low', 'normal', 'high', 'urgent'].map(
                            (priority) => [priority, label(priority)],
                        )}
                    />
                    <div className="grid grid-cols-3 gap-3">
                        <Field
                            label="Response min"
                            name="first_response_minutes"
                            type="number"
                            value="60"
                        />
                        <Field
                            label="Resolution min"
                            name="resolution_minutes"
                            type="number"
                            value="480"
                        />
                        <Field
                            label="Escalation min"
                            name="escalation_minutes"
                            type="number"
                            value="30"
                        />
                    </div>
                    <Button>Create policy</Button>
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export function ServiceCapacityPanel({
    capacity,
}: {
    capacity: ServiceCapacity;
}) {
    return (
        <details className="rounded-lg border">
            <summary className="flex cursor-pointer flex-wrap items-center justify-between gap-3 p-4">
                <span>
                    <span className="font-medium">
                        Recurring service capacity · next 6 weeks
                    </span>
                    <span className="mt-1 block text-xs text-muted-foreground">
                        {capacity.disclaimer}
                    </span>
                </span>
                <span className="flex gap-2">
                    <Badge
                        variant={
                            capacity.summary.projected_overloaded_weeks > 0
                                ? 'destructive'
                                : 'secondary'
                        }
                    >
                        {capacity.summary.projected_overloaded_weeks} overloaded
                        weeks
                    </Badge>
                    <Badge variant="outline">
                        {capacity.summary.unassigned_plans} unassigned plans
                    </Badge>
                </span>
            </summary>
            <div className="overflow-x-auto border-t">
                <table className="w-full min-w-[46rem] text-sm">
                    <thead className="text-left text-xs text-muted-foreground">
                        <tr>
                            <th className="px-4 py-3">Week</th>
                            <th className="px-3 py-3 text-right">Due plans</th>
                            <th className="px-3 py-3 text-right">
                                Forecast demand
                            </th>
                            <th className="px-3 py-3 text-right">
                                Remaining capacity
                            </th>
                            <th className="px-4 py-3 text-right">Risk</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {capacity.weeks.map((week) => (
                            <tr key={week.week_start}>
                                <td className="px-4 py-3 font-medium">
                                    {date(week.week_start)}
                                </td>
                                <td className="px-3 py-3 text-right">
                                    {week.due_plans} · {week.unassigned_plans}{' '}
                                    unassigned
                                </td>
                                <td className="px-3 py-3 text-right">
                                    {minutes(week.uncommitted_service_minutes)}
                                </td>
                                <td className="px-3 py-3 text-right">
                                    {minutes(week.projected_remaining_minutes)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {week.projected_overload_minutes > 0 ? (
                                        <Badge variant="destructive">
                                            {minutes(
                                                week.projected_overload_minutes,
                                            )}{' '}
                                            overload
                                        </Badge>
                                    ) : week.critical_unassigned > 0 ? (
                                        <Badge variant="outline">
                                            {week.critical_unassigned} critical
                                            unassigned
                                        </Badge>
                                    ) : (
                                        <Badge variant="secondary">
                                            Capacity available
                                        </Badge>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}

export function ServiceCommitmentDialog({
    plan,
    canManageBilling,
    canManageCustomers,
}: {
    plan: Plan;
    canManageBilling: boolean;
    canManageCustomers: boolean;
}) {
    const currentCommitment = plan.cycle_commitments.find(
        (commitment) =>
            commitment.status === 'approved' &&
            commitment.maintenance_plan_version === plan.version &&
            commitment.period_starts_on.slice(0, 10) ===
                plan.next_due_on.slice(0, 10),
    );
    const completedCommitment =
        plan.cycle_commitments.reduce<ServiceCycleCommitment | null>(
            (latest, commitment) =>
                commitment.status === 'completed' &&
                (!latest || commitment.id > latest.id)
                    ? commitment
                    : latest,
            null,
        );

    if (currentCommitment) {
        return (
            <div className="flex flex-wrap items-center gap-1">
                <Badge variant="secondary">
                    Capacity approved · v
                    {currentCommitment.maintenance_plan_version}
                </Badge>
                {currentCommitment.work_order ? (
                    <Button size="sm" variant="outline" asChild>
                        <Link
                            href={`/work-orders/${currentCommitment.work_order.id}`}
                        >
                            {currentCommitment.work_order.number}
                        </Link>
                    </Button>
                ) : (
                    <MaterializeServiceCycleDialog
                        commitment={currentCommitment}
                    />
                )}
                {currentCommitment.work_order &&
                currentCommitment.schedule_status !== 'confirmed' ? (
                    <Form
                        action={`/after-sales/commitments/${currentCommitment.id}/schedule/confirm`}
                        method="post"
                    >
                        <Button size="sm">
                            <CalendarClock /> Confirm schedule
                        </Button>
                    </Form>
                ) : currentCommitment.schedule_status === 'confirmed' ? (
                    <Badge variant="outline">Schedule confirmed</Badge>
                ) : null}
                {canManageBilling && currentCommitment.billing?.invoice ? (
                    <Button size="sm" variant="outline" asChild>
                        <Link
                            href={`/sales/${currentCommitment.billing.invoice.id}`}
                        >
                            {currentCommitment.billing.invoice.number}
                        </Link>
                    </Button>
                ) : canManageBilling ? (
                    <RecurringBillingDialog commitment={currentCommitment} />
                ) : null}
                {canManageCustomers ? (
                    <ServiceCommunicationDialog
                        commitment={currentCommitment}
                        plan={plan}
                    />
                ) : null}
            </div>
        );
    }

    return (
        <div className="flex flex-wrap items-center gap-1">
            {completedCommitment?.completion_summary ? (
                <Badge variant="outline">
                    Last service ·{' '}
                    {dateTime(
                        completedCommitment.completion_summary.completed_at,
                    )}{' '}
                    · {completedCommitment.completion_summary.minutes} min ·{' '}
                    {completedCommitment.completion_summary.assets_serviced}{' '}
                    assets
                </Badge>
            ) : null}
            {completedCommitment && canManageBilling ? (
                completedCommitment.billing?.invoice ? (
                    <Button size="sm" variant="outline" asChild>
                        <Link
                            href={`/sales/${completedCommitment.billing.invoice.id}`}
                        >
                            {completedCommitment.billing.invoice.number}
                        </Link>
                    </Button>
                ) : (
                    <RecurringBillingDialog commitment={completedCommitment} />
                )
            ) : null}
            {completedCommitment && canManageCustomers ? (
                <ServiceCommunicationDialog
                    commitment={completedCommitment}
                    plan={plan}
                />
            ) : null}
            <Dialog>
                <DialogTrigger asChild>
                    <Button size="sm" variant="outline">
                        <ShieldCheck /> Approve cycle
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Approve service cycle</DialogTitle>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        This freezes capacity and planned economics for{' '}
                        {plan.name} v{plan.version}. Approval does not create a
                        work order, reserve stock or communicate a date to the
                        customer.
                    </p>
                    <Form
                        action={`/after-sales/plans/${plan.id}/commitments`}
                        method="post"
                        className="grid gap-4"
                    >
                        <input
                            type="hidden"
                            name="plan_version"
                            value={plan.version}
                        />
                        <Field
                            label="Planned travel (km)"
                            name="planned_travel_km"
                            type="number"
                            step="0.01"
                            value="0"
                        />
                        <div className="grid gap-2">
                            <Label>Approval note</Label>
                            <textarea
                                name="approval_note"
                                required
                                minLength={5}
                                className="min-h-24 rounded-md border bg-transparent p-3 text-sm"
                                placeholder="Capacity, responsible technician and assumptions reviewed."
                            />
                        </div>
                        <Button>Approve capacity and economics</Button>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function MaterializeServiceCycleDialog({
    commitment,
}: {
    commitment: ServiceCycleCommitment;
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    <Wrench /> Prepare service
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Prepare recurring service work</DialogTitle>
                </DialogHeader>
                <p className="text-sm text-muted-foreground">
                    Creates one ticket and one work order from the frozen plan
                    version. The date remains internal until it is confirmed.
                </p>
                <Form
                    action={`/after-sales/commitments/${commitment.id}/materialize`}
                    method="post"
                    className="grid gap-4"
                >
                    {({ errors, processing, clearErrors }) => (
                        <>
                            <Field
                                label="Planned start"
                                name="scheduled_start"
                                type="datetime-local"
                                value={`${commitment.period_starts_on.slice(0, 10)}T09:00`}
                            />
                            <div className="grid gap-2">
                                <Label>Planning note</Label>
                                <textarea
                                    name="planning_note"
                                    required
                                    minLength={5}
                                    className="min-h-24 rounded-md border bg-transparent p-3 text-sm"
                                    defaultValue="Revisados el alcance aprobado, la disponibilidad del técnico y la fecha de visita."
                                />
                            </div>
                            <ScheduleWarningReason
                                warnings={errors.schedule_warnings}
                                onPlanChange={() =>
                                    clearErrors('schedule_warnings')
                                }
                            />
                            <Button disabled={processing}>
                                Prepare ticket and work order
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function RecurringBillingDialog({
    commitment,
}: {
    commitment: ServiceCycleCommitment;
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    <CircleDollarSign /> Prepare invoice
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Prepare recurring invoice</DialogTitle>
                </DialogHeader>
                <p className="text-sm text-muted-foreground">
                    Creates one draft for this exact contract version and cycle.
                    A finance user must still review and issue it.
                </p>
                <Form
                    action={`/after-sales/commitments/${commitment.id}/billing`}
                    method="post"
                    className="grid gap-4"
                >
                    <Field
                        label="VAT (%)"
                        name="tax_percent"
                        type="number"
                        step="0.01"
                        value="21"
                    />
                    <Field
                        label="Payment term (days)"
                        name="due_days"
                        type="number"
                        value="30"
                    />
                    <div className="grid gap-2">
                        <Label>Nota</Label>
                        <textarea
                            name="generation_note"
                            required
                            minLength={5}
                            className="min-h-24 rounded-md border bg-transparent p-3 text-sm"
                            defaultValue="Revisado el ciclo aprobado antes de preparar la factura."
                        />
                    </div>
                    <Button>Prepare draft for review</Button>
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ServiceCommunicationDialog({
    commitment,
    plan,
}: {
    commitment: ServiceCycleCommitment;
    plan: Plan;
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    <CalendarClock /> Customer notice
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Governed customer notice</DialogTitle>
                </DialogHeader>
                <p className="text-sm text-muted-foreground">
                    The channel is taken from the customer preference. Drafts
                    remain internal until an authorised user confirms them.
                </p>
                <Form
                    action={`/after-sales/commitments/${commitment.id}/communications`}
                    method="post"
                    className="grid gap-4"
                >
                    <div className="grid gap-2">
                        <Label>Notice type</Label>
                        <select
                            name="type"
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                            defaultValue="maintenance_notice"
                        >
                            <option value="maintenance_notice">
                                Maintenance visit
                            </option>
                            <option value="billing_notice">
                                Billing notice
                            </option>
                        </select>
                    </div>
                    <Field
                        label="Confirmed date and time"
                        name="scheduled_for"
                        type="datetime-local"
                        value={`${commitment.period_starts_on.slice(0, 10)}T09:00`}
                    />
                    <Field
                        label="Subject"
                        name="subject"
                        value={`Próxima visita · ${plan.name}`}
                    />
                    <div className="grid gap-2">
                        <Label>Message</Label>
                        <textarea
                            name="message"
                            required
                            minLength={5}
                            className="min-h-24 rounded-md border bg-transparent p-3 text-sm"
                            defaultValue={`Hemos preparado la próxima visita de ${plan.name}. Le confirmaremos la fecha indicada.`}
                        />
                    </div>
                    <Button>Prepare internal draft</Button>
                </Form>
                {commitment.communications.length > 0 ? (
                    <div className="grid gap-2 border-t pt-4">
                        {commitment.communications.map((communication) => (
                            <div
                                key={communication.id}
                                className="flex items-center justify-between gap-3 text-sm"
                            >
                                <span>
                                    {communication.subject} ·{' '}
                                    {label(communication.channel)} ·{' '}
                                    {dateTime(communication.scheduled_for)}
                                </span>
                                {communication.status === 'draft' ? (
                                    <Form
                                        action={`/after-sales/commitments/${commitment.id}/communications/${communication.id}/confirm`}
                                        method="post"
                                    >
                                        <Button size="sm">Confirm</Button>
                                    </Form>
                                ) : communication.status === 'confirmed' ? (
                                    <Form
                                        action={`/after-sales/commitments/${commitment.id}/communications/${communication.id}/sent`}
                                        method="post"
                                        className="flex items-center gap-2"
                                    >
                                        <Input
                                            name="delivery_note"
                                            required
                                            minLength={5}
                                            aria-label="Nota de envío"
                                            placeholder="Delivery evidence"
                                            className="h-8 w-40"
                                        />
                                        <Button size="sm">Mark sent</Button>
                                    </Form>
                                ) : (
                                    <Badge variant="secondary">Sent</Badge>
                                )}
                            </div>
                        ))}
                    </div>
                ) : null}
            </DialogContent>
        </Dialog>
    );
}

export function ServiceEconomicsPanel({
    economics,
}: {
    economics: ServiceEconomics;
}) {
    if (!economics.summary) {
        return null;
    }

    return (
        <details className="rounded-lg border">
            <summary className="flex cursor-pointer flex-wrap items-center justify-between gap-3 p-4">
                <span>
                    <span className="font-medium">
                        Recurring service cycle economics
                    </span>
                    <span className="mt-1 block text-xs text-muted-foreground">
                        {economics.definition}
                    </span>
                </span>
                <span className="flex gap-2">
                    <Badge variant="secondary">
                        {economics.summary.cycles} approved cycles
                    </Badge>
                    <Badge
                        variant={
                            economics.summary.actual_margin < 0
                                ? 'destructive'
                                : 'outline'
                        }
                    >
                        Actual margin{' '}
                        {currency(economics.summary.actual_margin)}
                    </Badge>
                </span>
            </summary>
            <div className="grid grid-cols-2 gap-px border-t bg-border lg:grid-cols-5">
                <Metric
                    label="Planned revenue"
                    value={currency(economics.summary.planned_revenue)}
                />
                <Metric
                    label="Planned margin"
                    value={currency(economics.summary.planned_margin)}
                />
                <Metric
                    label="Settled revenue"
                    value={currency(economics.summary.settled_revenue)}
                />
                <Metric
                    label="Actual cost"
                    value={currency(economics.summary.actual_cost)}
                />
                <Metric
                    label="Unsettled cycles"
                    value={economics.summary.unsettled_cycles}
                />
            </div>
            {economics.cycles.length > 0 ? (
                <div className="overflow-x-auto border-t">
                    <table className="w-full min-w-[56rem] text-sm">
                        <thead className="text-left text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3">Contract cycle</th>
                                <th className="px-3 py-3 text-right">
                                    Previsto
                                </th>
                                <th className="px-3 py-3 text-right">Real</th>
                                <th className="px-3 py-3 text-right">Margen</th>
                                <th className="px-4 py-3">Approval</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {economics.cycles.map((cycle) => (
                                <tr key={cycle.id}>
                                    <td className="px-4 py-3">
                                        <div className="font-medium">
                                            {cycle.plan} · v{cycle.plan_version}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {cycle.installation ||
                                                'Installation'}{' '}
                                            · {date(cycle.period_starts_on)}–
                                            {date(cycle.period_ends_on)}
                                        </div>
                                    </td>
                                    <td className="px-3 py-3 text-right">
                                        {currency(cycle.planned_revenue)} de
                                        ingresos
                                        <div className="text-xs text-muted-foreground">
                                            {currency(cycle.planned_cost)} de
                                            coste
                                        </div>
                                    </td>
                                    <td className="px-3 py-3 text-right">
                                        {currency(cycle.settled_revenue)}{' '}
                                        facturados
                                        <div className="text-xs text-muted-foreground">
                                            {currency(cycle.actual_cost)} de
                                            coste · {cycle.tickets} incidencias
                                        </div>
                                    </td>
                                    <td
                                        className={`px-3 py-3 text-right font-medium ${cycle.actual_margin < 0 ? 'text-destructive' : ''}`}
                                    >
                                        {currency(cycle.actual_margin)}
                                        <div className="text-xs font-normal text-muted-foreground">
                                            previsto{' '}
                                            {currency(cycle.planned_margin)}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-xs">
                                        {cycle.approved_by || 'System'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : null}
        </details>
    );
}

function Metric({ label, value }: { label: string; value: number | string }) {
    return (
        <div className="border-r p-4 last:border-0">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div className="mt-1 text-2xl font-semibold">{value}</div>
        </div>
    );
}
function SelectField({
    label,
    name,
    options,
    value,
    onValueChange,
}: {
    label: string;
    name: string;
    options: string[][];
    value?: string;
    onValueChange?: (value: string) => void;
}) {
    const id = useId();

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select
                name={name}
                defaultValue={value || options[0]?.[0]}
                onValueChange={onValueChange}
            >
                <SelectTrigger id={id}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {options.map(([id, text]) => (
                        <SelectItem key={id} value={id}>
                            {text}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
function Field({
    label,
    name,
    type = 'text',
    step,
    value,
}: {
    label: string;
    name: string;
    type?: string;
    step?: string;
    value?: string;
}) {
    const id = useId();

    return (
        <div className="grid gap-2">
            <Label htmlFor={id} className="text-xs">
                {label}
            </Label>
            <Input
                id={id}
                name={name}
                type={type}
                step={step}
                defaultValue={value}
            />
        </div>
    );
}
function Empty({ text }: { text: string }) {
    return (
        <div className="py-12 text-center text-sm text-muted-foreground">
            {text}
        </div>
    );
}
