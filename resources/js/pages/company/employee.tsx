import { Form, Head, Link, router } from '@inertiajs/react';
import { CircleAlert, CircleCheck, Plus } from 'lucide-react';
import { useState } from 'react';
import { Empty, Panel, Pagination, date } from '@/components/billing/workspace';
import type { Page } from '@/components/billing/workspace';
import { ContractTownFields } from '@/components/human-resources/contract-town-fields';
import { LeaveCalendar } from '@/components/human-resources/leave-calendar';
import type { LeaveCalendarData } from '@/components/human-resources/leave-calendar';
import { ProfileForm } from '@/components/operations/profile-form';
import type { Profile } from '@/components/operations/profile-form';
import type { SkillOption } from '@/components/operations/skill-checklist';
import { PageHeader, PageShell, PageTabs } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { label, State, size } from './common';
import type { Employee } from './common';
import '@/../css/company.css';
type Props = {
    employee: Employee;
    tab: string;
    canSensitive: boolean;
    documents: Page<{
        id: number;
        title: string;
        category: string;
        mime: string;
        size: number;
        expires: string | null;
        href: string;
    }>;
    history: Page<{
        id: number;
        date: string;
        actor: string | null;
        fields: string[];
    }>;
    leave: Page<{ id: number; start: string; end: string; status: string }>;
    planning: Planning;
    calendar: LeaveCalendarData | null;
    departments: { id: number; name: string }[];
    workCenters: { id: number; name: string }[];
    fingerprint: string;
    returnFilters: Record<string, string | number>;
};
type Planning = {
    user: { id: number; name: string; role: string } | null;
    profile: Profile | null;
    checks: {
        key: string;
        ok: boolean;
        optional?: boolean;
        title: string;
        detail: string;
    }[];
    leave: { id: number; start: string; end: string; status: string }[];
    holidays: string[];
    linkableUsers: { id: number; name: string; role: string }[];
    skillOptions: SkillOption[];
    canEditProfile: boolean;
    canManageAccess: boolean;
};
export default function CompanyEmployee(p: Props) {
    const [editing, setEditing] = useState(false);
    const e = p.employee;
    const back =
        '/company/staff?' +
        new URLSearchParams(
            Object.entries(p.returnFilters).map(([k, v]) => [
                k.replace('return_', ''),
                String(v),
            ]),
        );
    const query = new URLSearchParams(
        Object.entries(p.returnFilters).map(([k, v]) => [k, String(v)]),
    );

    return (
        <>
            <Head title={e.name} />
            <PageShell mode="full" className="company-workspace">
                <PageHeader
                    title={e.name}
                    description={`${e.job ?? 'Puesto sin registrar'} · ${e.department ?? 'Departamento sin registrar'}`}
                    secondaryNavigation={null}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={back}>Volver a personal</Link>
                            </Button>
                            <Button onClick={() => setEditing(!editing)}>
                                Editar ficha laboral
                            </Button>
                        </>
                    }
                />
                <div>
                    <State value={e.status} />
                </div>
                <PageTabs>
                    {[
                        ['summary', 'Resumen'],
                        ['planning', 'Planificación'],
                        ['calendar', 'Calendario y vacaciones'],
                        ['contracts', 'Contratación'],
                        ['training', 'Formación'],
                        ['absences', 'Ausencias'],
                        ['documents', 'Documentos'],
                        ['history', 'Historial'],
                    ].map(([id, title]) => (
                        <Link
                            className={p.tab === id ? 'active' : ''}
                            key={id}
                            href={`${e.href}?${query}&tab=${id}`}
                        >
                            {title}
                        </Link>
                    ))}
                </PageTabs>
                {editing ? (
                    <Panel title="Editar información profesional">
                        <EmploymentForm
                            employee={e}
                            departments={p.departments}
                            workCenters={p.workCenters}
                            fingerprint={p.fingerprint}
                        />
                    </Panel>
                ) : p.tab === 'planning' ? (
                    <PlanningTab
                        planning={p.planning}
                        employeeId={e.id}
                        onEditEmployment={() => setEditing(true)}
                    />
                ) : p.tab === 'calendar' && p.calendar ? (
                    <Panel title="Calendario laboral y vacaciones">
                        <LeaveCalendar
                            calendar={p.calendar}
                            onYear={(year) =>
                                router.reload({
                                    data: { calendar_year: year },
                                    only: ['calendar'],
                                })
                            }
                        />
                    </Panel>
                ) : ['summary', 'contracts'].includes(p.tab) ? (
                    <div className="company-grid">
                        {p.tab === 'summary' && (
                            <PlanningSummary
                                planning={p.planning}
                                href={`${e.href}?${query}&tab=planning`}
                            />
                        )}
                        <Panel title="Información profesional">
                            <dl className="company-description">
                                {[
                                    ['Número de empleado', e.number],
                                    ['Puesto', e.job],
                                    ['Departamento', e.department],
                                    ['Contrato', label(e.type)],
                                    ['Fecha de incorporación', date(e.start)],
                                    ['Fin de contrato', date(e.end)],
                                    [
                                        'Municipio de contratación',
                                        e.contract_town?.name ??
                                            'El del centro de trabajo',
                                    ],
                                    [
                                        'Fin del periodo de prueba',
                                        date(e.probation),
                                    ],
                                    [
                                        'Centro de trabajo',
                                        e.location ?? 'Almacén principal',
                                    ],
                                ].map(([key, value]) => (
                                    <div key={key}>
                                        <dt>{key}</dt>
                                        <dd>{value ?? '—'}</dd>
                                    </div>
                                ))}
                            </dl>
                        </Panel>
                        <Panel title="Administración de la ficha">
                            <p>
                                La ficha laboral no crea una cuenta de acceso al
                                ERP.
                            </p>
                            {p.canSensitive && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={`/human-resources/employees/${e.id}`}
                                    >
                                        Abrir expediente autorizado
                                    </Link>
                                </Button>
                            )}
                            <p className="company-note">
                                Los datos personales, retributivos y médicos
                                requieren permisos específicos.
                            </p>
                        </Panel>
                    </div>
                ) : p.tab === 'history' ? (
                    <Panel title="Historial contractual">
                        {p.history.data.map((h) => (
                            <div className="company-record" key={h.id}>
                                <span>{date(h.date)}</span>
                                <span>
                                    {h.actor ?? 'Usuario no disponible'}
                                </span>
                                <span>
                                    {h.fields.length
                                        ? 'Información profesional modificada'
                                        : 'Actualización administrativa'}
                                </span>
                            </div>
                        ))}
                        <Pagination page={p.history} noun="cambios" />
                        {!p.history.total && (
                            <Empty>
                                No hay cambios contractuales registrados.
                            </Empty>
                        )}
                    </Panel>
                ) : p.tab === 'absences' ? (
                    <Panel title="Ausencias administrativas">
                        {p.leave.data.map((l) => (
                            <div className="company-record" key={l.id}>
                                <span>
                                    {date(l.start)} — {date(l.end)}
                                </span>
                                <State value={l.status} />
                            </div>
                        ))}
                        <Pagination page={p.leave} noun="ausencias" />
                        {!p.leave.total && (
                            <Empty>No hay ausencias registradas.</Empty>
                        )}
                        <p className="company-note">
                            Los motivos y documentos médicos no se muestran en
                            esta vista.
                        </p>
                    </Panel>
                ) : (
                    <Panel
                        title={
                            p.tab === 'training'
                                ? 'Acreditaciones documentales'
                                : 'Documentación laboral'
                        }
                    >
                        {p.documents.data.map((d) => (
                            <div className="company-record" key={d.id}>
                                <a href={d.href}>{d.title}</a>
                                <span>
                                    {label(d.category)} · {size(d.size)}
                                </span>
                                <span>{date(d.expires)}</span>
                            </div>
                        ))}
                        {!p.documents.total && (
                            <Empty>
                                No hay documentos autorizados para consultar.
                            </Empty>
                        )}
                        <Pagination page={p.documents} noun="documentos" />
                        <p className="company-note">
                            La gestión de documentos y los datos sensibles se
                            mantienen en el expediente autorizado.
                        </p>
                    </Panel>
                )}
            </PageShell>
        </>
    );
}
function blocking(planning: Planning) {
    return planning.checks.filter((c) => !c.ok && !c.optional);
}
function PlanningSummary({
    planning,
    href,
}: {
    planning: Planning;
    href: string;
}) {
    const missing = blocking(planning);

    return (
        <Panel title="Planificación de instalaciones">
            {missing.length ? (
                <p className="flex items-start gap-2">
                    <CircleAlert className="mt-0.5 size-4 shrink-0 text-destructive" />
                    <span>
                        No se le puede planificar todavía. Falta:{' '}
                        {missing.map((c) => c.title.toLowerCase()).join(', ')}.
                    </span>
                </p>
            ) : (
                <p className="flex items-start gap-2">
                    <CircleCheck className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                    <span>Listo para recibir instalaciones.</span>
                </p>
            )}
            <Button variant="outline" asChild>
                <Link href={href}>Ver horario y disponibilidad</Link>
            </Button>
        </Panel>
    );
}
function PlanningTab({
    planning,
    employeeId,
    onEditEmployment,
}: {
    planning: Planning;
    employeeId: number;
    onEditEmployment: () => void;
}) {
    const missing = blocking(planning);

    return (
        <div className="grid gap-4">
            <Panel
                title={
                    missing.length
                        ? `Faltan ${missing.length} dato(s) para poder planificarle`
                        : 'Listo para planificar instalaciones'
                }
            >
                <p className="company-note">
                    Estos son todos los requisitos que comprueba la
                    planificación de órdenes de trabajo. Corrígelos aquí mismo.
                </p>
                {planning.checks.map((c) => (
                    <div className="company-record" key={c.key}>
                        <span className="flex items-center gap-2 font-medium">
                            {c.ok ? (
                                <CircleCheck className="size-4 shrink-0 text-emerald-600" />
                            ) : (
                                <CircleAlert
                                    className={`size-4 shrink-0 ${c.optional ? 'text-amber-600' : 'text-destructive'}`}
                                />
                            )}
                            {c.title}
                        </span>
                        <span>{c.detail}</span>
                        <span>
                            {c.key === 'employment' && !c.ok && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={onEditEmployment}
                                >
                                    Editar ficha laboral
                                </Button>
                            )}
                            {(c.key === 'schedule' ||
                                c.key === 'available' ||
                                c.key === 'skills') &&
                                !c.ok &&
                                planning.user &&
                                planning.canEditProfile && (
                                    <a
                                        className="text-sm underline"
                                        href="#horario"
                                    >
                                        Configurar abajo
                                    </a>
                                )}
                        </span>
                    </div>
                ))}
            </Panel>

            {!planning.user && (
                <Panel title="Vincular usuario del ERP">
                    {planning.canManageAccess ? (
                        <>
                            {planning.linkableUsers.length > 0 && (
                                <Form
                                    action={`/staff/${employeeId}/access/link`}
                                    method="post"
                                    className="company-edit-form"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <label>
                                                Usuario existente sin vincular
                                                <select name="user_id" required>
                                                    <option value="">
                                                        Seleccionar
                                                    </option>
                                                    {planning.linkableUsers.map(
                                                        (u) => (
                                                            <option
                                                                key={u.id}
                                                                value={u.id}
                                                            >
                                                                {u.name} (
                                                                {u.role})
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                            {errors.user_id && (
                                                <p
                                                    role="alert"
                                                    className="text-destructive"
                                                >
                                                    {errors.user_id}
                                                </p>
                                            )}
                                            <Button disabled={processing}>
                                                Vincular usuario
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                            <p className="company-note">
                                ¿No tiene usuario?{' '}
                                <Link
                                    className="underline"
                                    href={`/staff/${employeeId}`}
                                >
                                    Crear acceso al ERP
                                </Link>
                                .
                            </p>
                        </>
                    ) : (
                        <p>
                            Pide a un administrador de accesos que vincule su
                            usuario del ERP. Hasta entonces no se le puede
                            configurar el horario.
                        </p>
                    )}
                </Panel>
            )}

            {planning.user && (
                <div id="horario">
                    {planning.canEditProfile ? (
                        <Panel title="Horario y disponibilidad">
                            <ProfileForm
                                user={{
                                    ...planning.user,
                                    field_service_profile: planning.profile,
                                }}
                                skillOptions={planning.skillOptions}
                            />
                        </Panel>
                    ) : (
                        <Panel title="Horario y disponibilidad">
                            <p>
                                Necesitas permiso de gestión de instalaciones
                                para modificar el horario.
                            </p>
                        </Panel>
                    )}
                </div>
            )}

            <Panel title="Ausencias y festivos que bloquean fechas">
                {planning.leave.map((l) => (
                    <div className="company-record" key={l.id}>
                        <span>
                            {date(l.start)} — {date(l.end)}
                        </span>
                        <State value={l.status} />
                    </div>
                ))}
                {!planning.leave.length && (
                    <Empty>No hay ausencias próximas.</Empty>
                )}
                {planning.holidays.length > 0 && (
                    <p className="company-note">
                        Festivos en los próximos 60 días:{' '}
                        {planning.holidays.map((h) => date(h)).join(', ')}.
                    </p>
                )}
                <Button variant="outline" asChild>
                    <Link href="/human-resources/leave">
                        Registrar o resolver ausencias
                    </Link>
                </Button>
            </Panel>
        </div>
    );
}
export function NewEmployee({
    departments,
    workCenters,
}: {
    departments: { id: number; name: string }[];
    workCenters: { id: number; name: string }[];
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button>
                    <Plus />
                    Nuevo empleado
                </Button>
            </DialogTrigger>
            <DialogContent className="company-workspace company-dialog max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Nuevo empleado</DialogTitle>
                </DialogHeader>
                <EmploymentForm
                    departments={departments}
                    workCenters={workCenters}
                />
            </DialogContent>
        </Dialog>
    );
}
function EmploymentForm({
    employee,
    departments,
    workCenters,
    fingerprint,
}: {
    employee?: Employee;
    departments: { id: number; name: string }[];
    workCenters: { id: number; name: string }[];
    fingerprint?: string;
}) {
    return (
        <Form
            action={
                employee ? `/company/staff/${employee.id}` : '/company/staff'
            }
            method={employee ? 'put' : 'post'}
            className="company-edit-form"
        >
            {({ errors, processing }) => (
                <>
                    {fingerprint && (
                        <input
                            type="hidden"
                            name="expected_fingerprint"
                            value={fingerprint}
                        />
                    )}
                    {!employee && (
                        <>
                            <label>
                                Nombre
                                <Input
                                    name="first_name"
                                    required
                                    maxLength={100}
                                />
                            </label>
                            <label>
                                Apellidos
                                <Input name="last_name" maxLength={100} />
                            </label>
                        </>
                    )}
                    <label>
                        Número de empleado
                        <Input
                            name="employee_number"
                            required={!employee}
                            defaultValue={employee?.number ?? ''}
                        />
                    </label>
                    <label>
                        Puesto
                        <Input
                            name="job_title"
                            defaultValue={employee?.job ?? ''}
                        />
                    </label>
                    <label>
                        Departamento
                        <select
                            name="department_id"
                            defaultValue={employee?.department_id ?? ''}
                        >
                            <option value="">Sin departamento</option>
                            {departments.map((d) => (
                                <option key={d.id} value={d.id}>
                                    {d.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Tipo de contrato
                        <select
                            name="employment_type"
                            required
                            defaultValue={employee?.type ?? ''}
                        >
                            <option value="">Seleccionar</option>
                            {[
                                'permanent',
                                'temporary',
                                'internship',
                                'contractor',
                            ].map((v) => (
                                <option value={v} key={v}>
                                    {label(v)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Estado
                        <select
                            name="status"
                            required
                            defaultValue={employee?.status ?? ''}
                        >
                            <option value="">Seleccionar</option>
                            {['active', 'on_leave', 'ended'].map((v) => (
                                <option key={v} value={v}>
                                    {label(v)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Fecha de incorporación
                        <Input
                            name="start_date"
                            type="date"
                            defaultValue={employee?.start ?? ''}
                        />
                    </label>
                    <label>
                        Fin de contrato
                        <Input
                            name="end_date"
                            type="date"
                            defaultValue={employee?.end ?? ''}
                        />
                    </label>
                    <label>
                        Centro de trabajo
                        <select
                            name="work_center_id"
                            defaultValue={employee?.work_center_id ?? ''}
                        >
                            <option value="">Almacén principal</option>
                            {workCenters.map((center) => (
                                <option key={center.id} value={center.id}>
                                    {center.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <ContractTownFields town={employee?.contract_town} />
                    <label>
                        Fecha efectiva del cambio
                        <Input name="change_effective_date" type="date" />
                    </label>
                    <label>
                        Motivo del cambio
                        <Input name="change_reason" maxLength={255} />
                    </label>
                    {Object.entries(errors).map(([k, v]) => (
                        <p role="alert" key={k} className="text-destructive">
                            {v}
                        </p>
                    ))}
                    <Button disabled={processing}>Guardar ficha laboral</Button>
                </>
            )}
        </Form>
    );
}
