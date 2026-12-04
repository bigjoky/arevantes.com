import '@/../css/hr-mobile.css';
import { Head } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarDays,
    Check,
    Download,
    Settings2,
    Trash2,
    X,
} from 'lucide-react';
import InputError from '@/components/input-error';
import Form from '@/components/projects/protected-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import ConfirmSubmit from '@/pages/human-resources/confirm-submit';
import MobileHrNavigation from '@/pages/human-resources/mobile-navigation';
import ProtectedDetails from '@/pages/human-resources/protected-details';

type Balance = {
    type: string;
    name: string;
    accrued: number;
    used: number;
    pending: number;
    available: number;
    requestable: number;
};
type StaffOption = { id: number; name: string; balances: Balance[] };
type Policy = {
    id: number;
    type: string;
    name: string;
    annualAllowanceDays: string;
    accrualMethod: string;
    dayCountMethod: string;
    carryoverLimitDays: string;
    requiresAttachment: boolean;
    isActive: boolean;
};
type LeaveRequest = {
    id: number;
    personId: number;
    personName: string;
    type: string;
    startDate: string;
    endDate: string;
    requestedDays: number;
    status: string;
    notes: string | null;
    decisionNotes: string | null;
    reviewerName: string | null;
    reviewedAt: string | null;
    substitutePersonId: number | null;
    substituteName: string | null;
    attachments: { id: number; name: string }[];
    coverageConflicts: {
        id: number;
        number: string;
        title: string;
        scheduledStart: string | null;
    }[];
};

const selectClass =
    'border-input bg-background h-9 w-full rounded-md border px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]';

export default function Leave({
    staff,
    requests,
    policies,
}: {
    staff: StaffOption[];
    requests: LeaveRequest[];
    policies: Policy[];
}) {
    return (
        <>
            <Head title="Ausencias" />
            <div className="hr-mobile-workspace flex flex-1 flex-col gap-8 p-4">
                <MobileHrNavigation />
                <header>
                    <h1 className="text-xl font-semibold">Ausencias</h1>
                    <p className="text-sm text-muted-foreground">
                        Registra vacaciones, bajas y permisos, y conserva su
                        estado de aprobación.
                    </p>
                </header>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Settings2 className="size-4" /> Políticas y devengo
                        </CardTitle>
                        <CardDescription>
                            Días anuales, forma de devengo, arrastre y
                            justificantes exigidos.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                        {policies.map((policy) => (
                            <ProtectedDetails
                                key={policy.id}
                                className="rounded-lg border p-3"
                            >
                                <summary className="cursor-pointer font-medium">
                                    {policy.name}
                                    {!policy.isActive ? (
                                        <Badge
                                            variant="secondary"
                                            className="ml-2"
                                        >
                                            Inactiva
                                        </Badge>
                                    ) : null}
                                </summary>
                                <Form
                                    action={`/human-resources/leave/policies/${policy.id}`}
                                    method="put"
                                    className="mt-4 grid gap-3"
                                >
                                    {({ processing }) => (
                                        <>
                                            <Input
                                                name="name"
                                                defaultValue={policy.name}
                                            />
                                            <Label>Días anuales</Label>
                                            <Input
                                                name="annual_allowance_days"
                                                type="number"
                                                step="0.5"
                                                defaultValue={
                                                    policy.annualAllowanceDays
                                                }
                                            />
                                            <Label>Devengo</Label>
                                            <select
                                                name="accrual_method"
                                                className={selectClass}
                                                defaultValue={
                                                    policy.accrualMethod
                                                }
                                            >
                                                <option value="annual">
                                                    Anual
                                                </option>
                                                <option value="monthly">
                                                    Mensual
                                                </option>
                                                <option value="none">
                                                    Sin saldo
                                                </option>
                                            </select>
                                            <Label>Cómputo de días</Label>
                                            <select
                                                name="day_count_method"
                                                className={selectClass}
                                                defaultValue={
                                                    policy.dayCountMethod
                                                }
                                            >
                                                <option value="working_days">
                                                    Laborables
                                                </option>
                                                <option value="calendar_days">
                                                    Naturales
                                                </option>
                                            </select>
                                            <Label>Límite de arrastre</Label>
                                            <Input
                                                name="carryover_limit_days"
                                                type="number"
                                                step="0.5"
                                                defaultValue={
                                                    policy.carryoverLimitDays
                                                }
                                            />
                                            <label className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="hidden"
                                                    name="requires_attachment"
                                                    value="0"
                                                />
                                                <input
                                                    type="checkbox"
                                                    name="requires_attachment"
                                                    value="1"
                                                    defaultChecked={
                                                        policy.requiresAttachment
                                                    }
                                                />
                                                Exige justificante
                                            </label>
                                            <label className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="hidden"
                                                    name="is_active"
                                                    value="0"
                                                />
                                                <input
                                                    type="checkbox"
                                                    name="is_active"
                                                    value="1"
                                                    defaultChecked={
                                                        policy.isActive
                                                    }
                                                />
                                                Política activa
                                            </label>
                                            <Button
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Guardar política
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </ProtectedDetails>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Saldos y compromisos</CardTitle>
                        <CardDescription>
                            Saldo devengado, solicitudes aprobadas y días
                            pendientes por persona.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {staff.map((person) => (
                            <div
                                key={person.id}
                                className="rounded-lg border p-4"
                            >
                                <div className="font-medium">{person.name}</div>
                                <div className="mt-3 grid gap-2">
                                    {person.balances.map((balance) => (
                                        <div
                                            key={balance.type}
                                            className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 text-sm"
                                        >
                                            <span>{balance.name}</span>
                                            <span className="font-medium tabular-nums">
                                                {balance.requestable} días
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {balance.used} usados ·{' '}
                                                {balance.pending} pendientes
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {balance.accrued} devengados
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <div className="grid gap-6 xl:grid-cols-[22rem_minmax(0,1fr)]">
                    <Card>
                        <CardHeader>
                            <CardTitle>Nueva solicitud</CardTitle>
                            <CardDescription>
                                El número de días se calcula de forma inclusiva.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Form
                                action="/human-resources/leave"
                                method="post"
                                resetOnSuccess
                                className="grid gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="leave-person">
                                                Persona
                                            </Label>
                                            <select
                                                id="leave-person"
                                                name="person_id"
                                                className={selectClass}
                                                defaultValue=""
                                                required
                                            >
                                                <option value="" disabled>
                                                    Selecciona una persona
                                                </option>
                                                {staff.map((person) => (
                                                    <option
                                                        key={person.id}
                                                        value={person.id}
                                                    >
                                                        {person.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={errors.person_id}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="leave-attachment">
                                                Justificante protegido
                                            </Label>
                                            <Input
                                                id="leave-attachment"
                                                name="attachment"
                                                type="file"
                                                accept=".pdf,.jpg,.jpeg,.png"
                                            />
                                            <InputError
                                                message={errors.attachment}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="leave-type">
                                                Motivo
                                            </Label>
                                            <select
                                                id="leave-type"
                                                name="type"
                                                className={selectClass}
                                                defaultValue="vacation"
                                            >
                                                <option value="vacation">
                                                    Vacaciones
                                                </option>
                                                <option value="sick">
                                                    Baja médica
                                                </option>
                                                <option value="personal">
                                                    Permiso personal
                                                </option>
                                                <option value="other">
                                                    Otro
                                                </option>
                                            </select>
                                        </div>
                                        <div className="grid grid-cols-2 gap-3">
                                            <div className="grid gap-2">
                                                <Label htmlFor="leave-start">
                                                    Desde
                                                </Label>
                                                <Input
                                                    id="leave-start"
                                                    name="start_date"
                                                    type="date"
                                                    required
                                                />
                                                <InputError
                                                    message={errors.start_date}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="leave-end">
                                                    Hasta
                                                </Label>
                                                <Input
                                                    id="leave-end"
                                                    name="end_date"
                                                    type="date"
                                                    required
                                                />
                                                <InputError
                                                    message={errors.end_date}
                                                />
                                            </div>
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="leave-notes">
                                                Observaciones
                                            </Label>
                                            <Textarea
                                                id="leave-notes"
                                                name="notes"
                                                rows={4}
                                            />
                                        </div>
                                        <Button
                                            disabled={
                                                processing || !staff.length
                                            }
                                        >
                                            Crear solicitud
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>

                    <div className="grid gap-4">
                        {requests.map((request) => (
                            <Card key={request.id}>
                                <CardHeader>
                                    <div className="flex flex-wrap items-start justify-between gap-4">
                                        <div>
                                            <CardTitle className="flex items-center gap-2">
                                                <CalendarDays className="size-4" />
                                                {request.personName}
                                            </CardTitle>
                                            <CardDescription>
                                                {typeLabel(request.type)} ·{' '}
                                                {formatDate(request.startDate)}–
                                                {formatDate(request.endDate)} ·{' '}
                                                {request.requestedDays}{' '}
                                                {request.requestedDays === 1
                                                    ? 'día'
                                                    : 'días'}
                                            </CardDescription>
                                        </div>
                                        <Badge
                                            variant={statusVariant(
                                                request.status,
                                            )}
                                        >
                                            {statusLabel(request.status)}
                                        </Badge>
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {request.notes ? (
                                        <p className="text-sm">
                                            {request.notes}
                                        </p>
                                    ) : null}
                                    {request.reviewerName ? (
                                        <p className="text-xs text-muted-foreground">
                                            Revisado por {request.reviewerName}
                                            {request.decisionNotes
                                                ? ` · ${request.decisionNotes}`
                                                : ''}
                                        </p>
                                    ) : null}
                                    {request.attachments.map((attachment) => (
                                        <Button
                                            key={attachment.id}
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={`/human-resources/leave/${request.id}/attachments/${attachment.id}`}
                                            >
                                                <Download /> {attachment.name}
                                            </a>
                                        </Button>
                                    ))}
                                    {request.coverageConflicts.length ? (
                                        <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-500/40 dark:bg-amber-950/30 dark:text-amber-100">
                                            <div className="flex items-center gap-2 font-medium">
                                                <AlertTriangle className="size-4" />
                                                Falta de cobertura
                                            </div>
                                            <p className="mt-1">
                                                {
                                                    request.coverageConflicts
                                                        .length
                                                }{' '}
                                                {request.coverageConflicts
                                                    .length === 1
                                                    ? 'orden programada queda'
                                                    : 'órdenes programadas quedan'}{' '}
                                                afectada. Asigna una sustitución
                                                antes de aprobar.
                                            </p>
                                            <ul className="mt-2 list-disc pl-5">
                                                {request.coverageConflicts.map(
                                                    (order) => (
                                                        <li key={order.id}>
                                                            {order.number} ·{' '}
                                                            {order.title}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </div>
                                    ) : null}
                                    {request.substituteName ? (
                                        <p className="text-sm">
                                            Sustitución:{' '}
                                            {request.substituteName}
                                        </p>
                                    ) : null}
                                    {request.status === 'pending' ? (
                                        <div className="flex flex-wrap gap-2 border-t pt-4">
                                            <DecisionForm
                                                requestId={request.id}
                                                status="approved"
                                                label="Aprobar"
                                                icon={<Check />}
                                                staff={staff.filter(
                                                    (person) =>
                                                        person.id !==
                                                        request.personId,
                                                )}
                                                needsSubstitute={
                                                    request.coverageConflicts
                                                        .length > 0
                                                }
                                            />
                                            <DecisionForm
                                                requestId={request.id}
                                                status="rejected"
                                                label="Rechazar"
                                                icon={<X />}
                                                variant="outline"
                                            />
                                            <Form
                                                action={`/human-resources/leave/${request.id}`}
                                                method="delete"
                                            >
                                                <ConfirmSubmit
                                                    size="sm"
                                                    variant="ghost"
                                                >
                                                    <Trash2 />
                                                    Eliminar
                                                </ConfirmSubmit>
                                            </Form>
                                        </div>
                                    ) : null}
                                </CardContent>
                            </Card>
                        ))}
                        {!requests.length ? (
                            <Card>
                                <CardContent className="py-12 text-center text-sm text-muted-foreground">
                                    No hay solicitudes de ausencia.
                                </CardContent>
                            </Card>
                        ) : null}
                    </div>
                </div>
            </div>
        </>
    );
}

function DecisionForm({
    requestId,
    status,
    label,
    icon,
    variant = 'default',
    staff = [],
    needsSubstitute = false,
}: {
    requestId: number;
    status: 'approved' | 'rejected';
    label: string;
    icon: React.ReactNode;
    variant?: 'default' | 'outline';
    staff?: StaffOption[];
    needsSubstitute?: boolean;
}) {
    return (
        <Form
            action={`/human-resources/leave/${requestId}`}
            method="put"
            className="flex flex-wrap gap-2"
        >
            {({ errors }) => (
                <>
                    <input type="hidden" name="status" value={status} />
                    {status === 'approved' && needsSubstitute ? (
                        <div>
                            <select
                                name="substitute_person_id"
                                className={selectClass}
                                defaultValue=""
                                required
                            >
                                <option value="" disabled>
                                    Selecciona sustitución
                                </option>
                                {staff.map((person) => (
                                    <option key={person.id} value={person.id}>
                                        {person.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.substitute_person_id} />
                        </div>
                    ) : null}
                    <ConfirmSubmit size="sm" variant={variant}>
                        {icon}
                        {label}
                    </ConfirmSubmit>
                </>
            )}
        </Form>
    );
}

function typeLabel(type: string) {
    return (
        {
            vacation: 'Vacaciones',
            sick: 'Baja médica',
            personal: 'Permiso personal',
            other: 'Otro',
        }[type] ?? type
    );
}

function statusLabel(status: string) {
    return (
        {
            pending: 'Pendiente',
            approved: 'Aprobada',
            rejected: 'Rechazada',
            cancelled: 'Cancelada',
        }[status] ?? status
    );
}

function statusVariant(status: string): 'default' | 'secondary' | 'outline' {
    if (status === 'approved') {
        return 'default';
    }

    if (status === 'pending') {
        return 'secondary';
    }

    return 'outline';
}

function formatDate(value: string) {
    return new Intl.DateTimeFormat('es-ES', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(value));
}
