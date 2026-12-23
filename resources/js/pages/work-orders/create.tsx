import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { CrewFields } from '@/components/operations/crew-fields';
import {
    availabilityLabel,
    Card,
    Frame,
    kinds,
} from '@/components/operations/workspace';
import type { Workspace } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { useLiveQuery } from '@/hooks/use-live-query';
import { useLocale } from '@/hooks/use-locale';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import { translate } from '@/i18n';
import { serviceLabel } from '@/lib/business-lines';
import { endAfter } from '@/lib/operations/calendar';
import { companionProblems, savedCrew, userKey } from '@/lib/operations/crew';
import type {
    CrewDecision,
    CrewMember,
    CrewPerson,
    CrewRole,
} from '@/lib/operations/crew';
import { proposedTemplate, readyProblem } from '@/lib/operations/new-order';
import type { Decision, OrderTemplate } from '@/lib/operations/new-order';
import { duration } from '@/lib/operations/team';

type Installation = {
    id: number;
    project_reference: string | null;
    site_name: string | null;
    site_city: string | null;
    customer: string;
    service_type: string;
};
type Props = Omit<Workspace, 'installations'> & {
    installations: Installation[];
    selectedInstallation: number | string | null;
    selectedKind?: string;
    templates: OrderTemplate[];
    crewRoles: CrewRole[];
    crewPeople: CrewPerson[];
};
type Availability = {
    technicians: (Decision & { id: number; name: string })[] | null;
    companions: CrewDecision[] | null;
    vehicles: (Decision & {
        id: number;
        name: string;
        registration: string;
    })[];
};

const shownResults = 20;
const ranking = ['available', 'warning', 'unknown', 'unavailable'];
const installationName = (item: Installation) =>
    item.project_reference ?? item.site_name ?? `#${item.id}`;
const installationPlace = (item: Installation) =>
    [
        item.project_reference ? item.site_name : null,
        item.customer,
        item.site_city,
    ]
        .filter(Boolean)
        .join(' · ');

export default function Create(data: Props) {
    const { locale } = useLocale();
    const titleFor = (template: OrderTemplate | undefined, kind: string) =>
        translate(template?.title ?? kinds[kind], locale);
    const [installation, setInstallation] = useState<Installation | null>(
        data.installations.find(
            (item) => String(item.id) === String(data.selectedInstallation),
        ) ?? null,
    );
    const [firstTemplate] = useState(() =>
        proposedTemplate(
            data.templates,
            installation?.service_type,
            data.selectedKind || 'installation',
        ),
    );
    const form = useForm({
        installation_id: String(installation?.id ?? ''),
        assigned_user_id: '',
        crew: [] as CrewMember[],
        vehicle_id: '',
        vehicle_required: false,
        title: titleFor(firstTemplate, data.selectedKind || 'installation'),
        kind: data.selectedKind || 'installation',
        work_order_template_id: String(firstTemplate?.id ?? ''),
        scheduled_start: '',
        scheduled_end: '',
        instructions: '',
        schedule_warning_reason: '',
    });
    const values = form.data;
    // What the person writes is never replaced by a proposal.
    const [ownTitle, setOwnTitle] = useState(false);
    const [ownEnd, setOwnEnd] = useState(false);
    const [search, setSearch] = useState('');

    const template = data.templates.find(
        (item) => String(item.id) === values.work_order_template_id,
    );
    const choices = data.templates.filter(
        (item) =>
            item.kind === values.kind &&
            (!item.service_type ||
                item.service_type === installation?.service_type),
    );
    const plan = (
        next: Partial<typeof values>,
        chosen: OrderTemplate | undefined,
    ) => {
        const merged = {
            ...values,
            ...next,
            work_order_template_id: String(chosen?.id ?? ''),
        };

        form.setData({
            ...merged,
            title: ownTitle ? values.title : titleFor(chosen, merged.kind),
            scheduled_end: ownEnd
                ? values.scheduled_end
                : endAfter(
                      values.scheduled_start,
                      chosen?.estimated_duration_minutes,
                  ),
        });
    };
    // Whoever stops being in charge leaves the team, as when an order is reassigned.
    const putInCharge = (id: string) =>
        form.setData({
            ...values,
            assigned_user_id: id,
            crew: values.crew.filter(
                (member) => member.key !== userKey(values.assigned_user_id),
            ),
        });
    const choose = (item: Installation) => {
        setInstallation(item);
        setSearch('');
        plan(
            { installation_id: String(item.id) },
            proposedTemplate(data.templates, item.service_type, values.kind),
        );
    };

    const found = useLiveQuery<{ installations: Installation[] }>(
        !installation && (search.trim() || data.selectedInstallation)
            ? `/work-orders/create?${new URLSearchParams({ q: search.trim() })}`
            : null,
    );
    const results = found.data?.installations ?? data.installations;

    const dated = !!values.scheduled_start && !!values.scheduled_end;
    const query = new URLSearchParams({
        starts_at: values.scheduled_start,
        ends_at: values.scheduled_end,
        installation_id: values.installation_id,
        kind: values.kind,
        work_order_template_id: values.work_order_template_id,
        all_technicians: data.canAssign ? '1' : '0',
        with_vehicle: values.vehicle_id || values.vehicle_required ? '1' : '0',
    });
    const availability = useLiveQuery<Availability>(
        dated && installation
            ? `/operations/vehicles/availability?${query}`
            : null,
    );
    const decisions = availability.data;
    const technicians = data.users
        .map((user) => ({
            ...user,
            decision: decisions?.technicians?.find(
                (item) => item.id === user.id,
            ),
        }))
        .sort(
            (a, b) =>
                ranking.indexOf(a.decision?.status ?? 'available') -
                ranking.indexOf(b.decision?.status ?? 'available'),
        );
    const vehicleDecision = (id: number | string) =>
        decisions?.vehicles.find((item) => String(item.id) === String(id));
    const technician = decisions?.technicians?.find(
        (item) => String(item.id) === values.assigned_user_id,
    );
    const vehicle = vehicleDecision(values.vehicle_id);
    const responsibleId = Number(values.assigned_user_id) || null;
    const team = companionProblems(
        values.crew,
        userKey(responsibleId),
        decisions?.companions,
    );
    const serverWarnings = (form.errors as Record<string, string>)
        .schedule_warnings;
    const needsReason =
        !!serverWarnings ||
        team.warnings.length > 0 ||
        ['warning', 'unknown'].includes(technician?.status ?? '');
    const problem = readyProblem({
        installation: !!installation,
        start: values.scheduled_start,
        end: values.scheduled_end,
        technicianId: values.assigned_user_id,
        technician,
        vehicleId: values.vehicle_id,
        vehicleRequired: values.vehicle_required,
        vehicle,
        crew: values.crew.length > 0,
        crewBlocked: team.blocked.length > 0,
        checked: !!decisions,
    });
    const errors = [
        ...new Set(
            Object.entries(form.errors)
                .filter(([key]) => key !== 'schedule_warnings')
                .map(([, error]) => error),
        ),
    ];
    const protection = useOperationsFormProtection(() => form);

    return (
        <Frame
            title="Nueva orden de trabajo"
            description="Tres pasos: qué instalación, qué trabajo, y cuándo y quién."
        >
            {protection.confirmation}
            <form
                className="ops-new-order"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (problem || !protection.beginSubmit()) {
                        return;
                    }

                    form.transform((current) => ({
                        ...current,
                        crew: savedCrew(current.crew, userKey(responsibleId)),
                        schedule_warning_reason: needsReason
                            ? current.schedule_warning_reason
                            : '',
                    }));
                    form.post('/work-orders', {
                        onSuccess: () => protection.saved(),
                        onFinish: protection.finishSubmit,
                    });
                }}
            >
                <Card title="1. Instalación y tipo de trabajo">
                    {installation ? (
                        <div className="ops-chosen">
                            <div>
                                <strong translate="no">
                                    {installationName(installation)}
                                </strong>
                                <span>{installationPlace(installation)}</span>
                                <span>
                                    {serviceLabel(installation.service_type)}
                                </span>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    setInstallation(null);
                                    form.setData('installation_id', '');
                                }}
                            >
                                Cambiar instalación
                            </Button>
                        </div>
                    ) : (
                        <>
                            <label>
                                <span>Buscar instalación</span>
                                <input
                                    type="search"
                                    autoComplete="off"
                                    placeholder="Referencia, nombre, cliente o ciudad"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            event.preventDefault();
                                        }
                                    }}
                                />
                            </label>
                            <div
                                className="ops-results"
                                aria-busy={found.loading}
                            >
                                {results.slice(0, shownResults).map((item) => (
                                    <button
                                        key={item.id}
                                        type="button"
                                        onClick={() => choose(item)}
                                    >
                                        <strong translate="no">
                                            {installationName(item)}
                                        </strong>
                                        <span>{installationPlace(item)}</span>
                                    </button>
                                ))}
                            </div>
                            {found.loading && <p role="status">Buscando…</p>}
                            {found.failed && (
                                <p role="alert">
                                    No se pudo buscar. Vuelve a intentarlo.
                                </p>
                            )}
                            {!found.loading && results.length === 0 && (
                                <p>
                                    {search.trim()
                                        ? 'Ninguna instalación coincide con la búsqueda.'
                                        : 'No hay instalaciones disponibles para ti.'}
                                </p>
                            )}
                            {results.length > shownResults && (
                                <p>
                                    Hay más instalaciones. Escribe para
                                    encontrar la tuya.
                                </p>
                            )}
                        </>
                    )}
                    <fieldset className="ops-options">
                        <legend>Tipo de trabajo</legend>
                        {data.kinds.map((kind) => (
                            <label key={kind}>
                                <input
                                    type="radio"
                                    name="kind"
                                    checked={values.kind === kind}
                                    onChange={() =>
                                        plan(
                                            { kind },
                                            proposedTemplate(
                                                data.templates,
                                                installation?.service_type,
                                                kind,
                                            ),
                                        )
                                    }
                                />
                                <span>{kinds[kind]}</span>
                            </label>
                        ))}
                    </fieldset>
                </Card>

                <Card title="2. Plantilla y título">
                    {!installation ? (
                        <p>Elige primero la instalación.</p>
                    ) : (
                        <>
                            <label>
                                <span>Plantilla</span>
                                <select
                                    value={values.work_order_template_id}
                                    onChange={(event) =>
                                        plan(
                                            {},
                                            data.templates.find(
                                                (item) =>
                                                    String(item.id) ===
                                                    event.target.value,
                                            ),
                                        )
                                    }
                                >
                                    {!proposedTemplate(
                                        data.templates,
                                        installation.service_type,
                                        values.kind,
                                    ) && (
                                        <option value="">
                                            Sin plantilla: lista de tareas
                                            general
                                        </option>
                                    )}
                                    {choices.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            {template && (
                                <p className="ops-facts">
                                    <Fact label="Duración">
                                        {duration(
                                            template.estimated_duration_minutes,
                                        )}
                                    </Fact>
                                    <Fact label="Tareas">
                                        {template.tasks_count}
                                    </Fact>
                                    <Fact label="Pruebas">
                                        {template.evidence_count}
                                    </Fact>
                                    <Fact label="Documentos">
                                        {template.documents_count}
                                    </Fact>
                                    {template.skills.length > 0 && (
                                        <Fact label="Habilidades necesarias">
                                            {template.skills
                                                .map((skill) =>
                                                    translate(skill, locale),
                                                )
                                                .join(', ')}
                                        </Fact>
                                    )}
                                </p>
                            )}
                            <label>
                                <span>Título</span>
                                <input
                                    required
                                    maxLength={255}
                                    value={values.title}
                                    onChange={(event) => {
                                        setOwnTitle(event.target.value !== '');
                                        form.setData(
                                            'title',
                                            event.target.value,
                                        );
                                    }}
                                />
                            </label>
                            <label>
                                <span>Instrucciones (opcional)</span>
                                <textarea
                                    value={values.instructions}
                                    onChange={(event) =>
                                        form.setData(
                                            'instructions',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                        </>
                    )}
                </Card>

                <Card title="3. Cuándo y quién">
                    {!installation ? (
                        <p>Elige primero la instalación.</p>
                    ) : (
                        <>
                            <p>
                                Puedes crearla sin fecha y planificarla después
                                en el calendario.
                            </p>
                            <div className="ops-pair">
                                <label>
                                    <span>Inicio previsto</span>
                                    <input
                                        type="datetime-local"
                                        value={values.scheduled_start}
                                        onChange={(event) =>
                                            form.setData({
                                                ...values,
                                                scheduled_start:
                                                    event.target.value,
                                                scheduled_end: ownEnd
                                                    ? values.scheduled_end
                                                    : endAfter(
                                                          event.target.value,
                                                          template?.estimated_duration_minutes,
                                                      ),
                                            })
                                        }
                                    />
                                </label>
                                <label>
                                    <span>Fin previsto</span>
                                    <input
                                        type="datetime-local"
                                        value={values.scheduled_end}
                                        onChange={(event) => {
                                            setOwnEnd(
                                                event.target.value !== '',
                                            );
                                            form.setData(
                                                'scheduled_end',
                                                event.target.value,
                                            );
                                        }}
                                    />
                                </label>
                            </div>
                            {availability.loading && (
                                <p role="status">Comprobando disponibilidad…</p>
                            )}
                            {availability.failed && (
                                <p role="alert">
                                    <span>
                                        No se pudo comprobar la disponibilidad.
                                    </span>{' '}
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={availability.retry}
                                    >
                                        Reintentar
                                    </Button>
                                </p>
                            )}
                            {data.users.length > 0 ? (
                                <fieldset
                                    className="ops-options ops-people"
                                    aria-busy={availability.loading}
                                >
                                    <legend>Técnico responsable</legend>
                                    <label>
                                        <input
                                            type="radio"
                                            name="technician"
                                            checked={!values.assigned_user_id}
                                            onChange={() => putInCharge('')}
                                        />
                                        <span>Sin asignar</span>
                                    </label>
                                    {technicians.map(
                                        ({ id, name, decision }) => (
                                            <label key={id}>
                                                <input
                                                    type="radio"
                                                    name="technician"
                                                    checked={
                                                        values.assigned_user_id ===
                                                        String(id)
                                                    }
                                                    disabled={
                                                        decision?.status ===
                                                            'unavailable' &&
                                                        values.assigned_user_id !==
                                                            String(id)
                                                    }
                                                    onChange={() =>
                                                        putInCharge(String(id))
                                                    }
                                                />
                                                <span translate="no">
                                                    {name}
                                                </span>
                                                {decision && (
                                                    <Status
                                                        decision={decision}
                                                    />
                                                )}
                                            </label>
                                        ),
                                    )}
                                </fieldset>
                            ) : (
                                <p>
                                    Administración asignará el técnico desde el
                                    calendario.
                                </p>
                            )}
                            {data.canAssign && (
                                <fieldset className="ops-crew-block">
                                    <legend>Equipo y funciones</legend>
                                    <p>
                                        Añade a las demás personas que van y
                                        marca lo que hace cada una.
                                    </p>
                                    <CrewFields
                                        responsible={
                                            data.users.find(
                                                (user) =>
                                                    user.id === responsibleId,
                                            ) ?? null
                                        }
                                        people={data.crewPeople}
                                        roles={data.crewRoles}
                                        value={values.crew}
                                        onChange={(crew) =>
                                            form.setData('crew', crew)
                                        }
                                        decisions={decisions?.companions}
                                    />
                                </fieldset>
                            )}
                            <label>
                                <span>Vehículo</span>
                                <select
                                    value={values.vehicle_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'vehicle_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Sin vehículo</option>
                                    {data.vehicles.map((item) => {
                                        const status = vehicleDecision(
                                            item.id,
                                        )?.status;

                                        return (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {[
                                                    item.registration,
                                                    item.name,
                                                    status &&
                                                        translate(
                                                            availabilityLabel(
                                                                status,
                                                            ),
                                                            locale,
                                                        ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </option>
                                        );
                                    })}
                                </select>
                            </label>
                            {vehicle && <Status decision={vehicle} />}
                            <label className="ops-check">
                                <input
                                    type="checkbox"
                                    checked={values.vehicle_required}
                                    onChange={(event) =>
                                        form.setData(
                                            'vehicle_required',
                                            event.target.checked,
                                        )
                                    }
                                />{' '}
                                <span>
                                    Este trabajo no se puede hacer sin vehículo
                                </span>
                            </label>
                            {needsReason && (
                                <div className="ops-warning">
                                    <span role="alert">
                                        {serverWarnings ||
                                            [
                                                ...([
                                                    'warning',
                                                    'unknown',
                                                ].includes(
                                                    technician?.status ?? '',
                                                )
                                                    ? [technician!]
                                                    : []),
                                                ...team.warnings,
                                            ]
                                                .map(
                                                    (item) =>
                                                        `${item.name}: ${item.issues.join(' ')}`,
                                                )
                                                .join(' ')}
                                    </span>
                                    <label>
                                        <span>
                                            Motivo para planificar igualmente
                                        </span>
                                        <input
                                            required
                                            maxLength={1000}
                                            value={
                                                values.schedule_warning_reason
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'schedule_warning_reason',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>
                            )}
                        </>
                    )}
                </Card>
                {errors.map((error) => (
                    <p key={error} role="alert">
                        {error}
                    </p>
                ))}
                <div className="ops-dialog-actions">
                    <Button disabled={form.processing || !!problem}>
                        Crear orden de trabajo
                    </Button>
                    <Button asChild variant="outline">
                        <Link href="/work-orders">Cancelar</Link>
                    </Button>
                    {problem && installation && (
                        <span role="status">{problem}</span>
                    )}
                </div>
            </form>
        </Frame>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <span>
            <span>{label}</span>
            {': '}
            <strong>{children}</strong>
        </span>
    );
}

function Status({ decision }: { decision: Decision }) {
    return (
        <span className="ops-decision" data-status={decision.status}>
            <strong>{availabilityLabel(decision.status)}</strong>
            {decision.issues.map((issue) => (
                <span key={issue}>{issue}</span>
            ))}
        </span>
    );
}
