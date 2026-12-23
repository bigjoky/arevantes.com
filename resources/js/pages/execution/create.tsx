import '../../../css/projects-mobile.css';
import { Head, Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { FormActions, FormSection } from '@/components/forms/form-layout';
import InputError from '@/components/input-error';
import { Field, SiteFields } from '@/components/installations/form-fields';
import type { SiteValue } from '@/components/installations/form-fields';
import { ScheduleWarningReason } from '@/components/operations/schedule-warning-reason';
import { PageHeader, PageShell } from '@/components/page-shell';
import Form from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import { serviceLabels } from '@/lib/business-lines';

type Site = SiteValue & { site_name?: string | null };
type Props = {
    quotes:
        | {
              id: number;
              number: string;
              service_type: string | null;
              customer: string | null;
              site: Site;
          }[]
        | null;
    selectedQuoteId: number | null;
    selectedCustomerId: number | null;
    customers: { id: number; name: string; site: Site }[];
    assignees: { id: number; name: string; role: string }[];
    canWaiveTechnical: boolean;
};
const selectClass =
    'h-9 w-full max-w-none! rounded-md border border-input bg-transparent px-3 md:text-sm!';

function Choice({
    id,
    label,
    error,
    hint,
    children,
    ...props
}: React.ComponentProps<'select'> & {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            <select id={id} className={selectClass} {...props}>
                {children}
            </select>
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

export default function CreateProject({
    quotes,
    selectedQuoteId,
    selectedCustomerId,
    customers,
    assignees,
    canWaiveTechnical,
}: Props) {
    const { locale } = useLocale();
    const userId = usePage().props.auth.user?.id;
    const siteBox = useRef<HTMLDivElement>(null);
    const [quoteId, setQuoteId] = useState(selectedQuoteId);
    const [customerId, setCustomerId] = useState(selectedCustomerId);
    const quote = quotes?.find((item) => item.id === quoteId);
    const [service, setService] = useState(quote?.service_type ?? 'solar');
    const [site, setSite] = useState<{ value?: Site; version: number }>({
        value:
            quote?.site ??
            customers.find((item) => item.id === selectedCustomerId)?.site,
        version: 0,
    });
    const [requiresTechnical, setRequiresTechnical] = useState(true);
    const [alreadyCompleted, setAlreadyCompleted] = useState(false);
    const fillSite = (value?: Site) =>
        setSite((current) => ({ value, version: current.version + 1 }));
    const chooseQuote = (id: number | null) => {
        const next = quotes?.find((item) => item.id === id);
        setQuoteId(id);
        setAlreadyCompleted(false);
        setService(next?.service_type ?? service);
        fillSite(
            next?.site ??
                customers.find((item) => item.id === customerId)?.site,
        );
    };
    const chooseCustomer = (id: number | null) => {
        const typed =
            siteBox.current?.querySelector<HTMLInputElement>(
                '[name="site_address_line_1"]',
            )?.value ?? '';
        setCustomerId(id);

        // An address already typed by hand is not replaced by the one of the customer.
        if (!typed || typed === (site.value?.site_address_line_1 ?? '')) {
            fillSite(customers.find((item) => item.id === id)?.site);
        }
    };
    const asId = (value: string) => (value ? Number(value) : null);
    const technicians = assignees.filter((user) =>
        quote ? user.role !== 'commercial' : user.role === 'technician',
    );
    const commercials = assignees.filter((user) => user.role === 'commercial');

    return (
        <>
            <Head title="Nuevo proyecto" />
            <PageShell className="projects-workspace">
                <PageHeader
                    title="Nuevo proyecto"
                    description="Lo imprescindible para empezar. La referencia se asigna sola y el resto se completa en la ficha."
                    breadcrumbs={[
                        { title: 'Proyectos', href: '/execution/projects' },
                        {
                            title: 'Nuevo proyecto',
                            href: '/execution/projects/create',
                        },
                    ]}
                    secondaryNavigation={null}
                    actions={
                        <Button variant="outline" asChild>
                            <Link href="/execution/projects">Cancelar</Link>
                        </Button>
                    }
                />
                <Form
                    action={
                        quote ? `/quotes/${quote.id}/project` : '/installations'
                    }
                    method="post"
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors, clearErrors }) => (
                        <>
                            <FormSection title="Origen y cliente">
                                <div className="grid gap-4 md:grid-cols-2">
                                    {quotes && (
                                        <Choice
                                            id="project_quote"
                                            label="Presupuesto aceptado"
                                            value={quoteId ?? ''}
                                            onChange={(event) =>
                                                chooseQuote(
                                                    asId(event.target.value),
                                                )
                                            }
                                            hint={
                                                quotes.length
                                                    ? 'Con presupuesto, el proyecto hereda cliente, importe y materiales.'
                                                    : 'No hay presupuestos aceptados pendientes de proyecto.'
                                            }
                                        >
                                            <option value="">
                                                Sin presupuesto
                                            </option>
                                            {quotes.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                    data-i18n-exempt="user-content"
                                                >
                                                    {[
                                                        item.number,
                                                        item.customer,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </option>
                                            ))}
                                        </Choice>
                                    )}
                                    {quote ? (
                                        <div className="grid content-start gap-2 text-sm">
                                            <span className="font-medium">
                                                Cliente
                                            </span>
                                            <span data-i18n-exempt="user-content">
                                                {quote.customer || '—'}
                                            </span>
                                        </div>
                                    ) : (
                                        <Choice
                                            id="person_id"
                                            name="person_id"
                                            label="Cliente"
                                            value={customerId ?? ''}
                                            onChange={(event) =>
                                                chooseCustomer(
                                                    asId(event.target.value),
                                                )
                                            }
                                            error={errors.person_id}
                                        >
                                            <option value="">
                                                Sin cliente asignado
                                            </option>
                                            {customers.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                    data-i18n-exempt="user-content"
                                                >
                                                    {item.name}
                                                </option>
                                            ))}
                                        </Choice>
                                    )}
                                    <Choice
                                        id="service_type"
                                        label="Tipo de instalación"
                                        value={service}
                                        disabled={!!quote?.service_type}
                                        onChange={(event) =>
                                            setService(event.target.value)
                                        }
                                        error={errors.service_type}
                                    >
                                        {Object.entries(serviceLabels).map(
                                            ([key, label]) => (
                                                <option key={key} value={key}>
                                                    {translate(label, locale)}
                                                </option>
                                            ),
                                        )}
                                    </Choice>
                                    <input
                                        type="hidden"
                                        name="service_type"
                                        value={service}
                                    />
                                </div>
                            </FormSection>
                            <FormSection title="Emplazamiento">
                                <div
                                    ref={siteBox}
                                    key={site.version}
                                    className="space-y-4"
                                >
                                    <Field
                                        id="site_name"
                                        label="Nombre del emplazamiento"
                                        defaultValue={site.value?.site_name}
                                        error={errors.site_name}
                                    />
                                    <SiteFields
                                        site={site.value}
                                        errors={errors}
                                    />
                                </div>
                            </FormSection>
                            <FormSection title="Equipo y primera visita">
                                <div className="grid gap-4 md:grid-cols-2">
                                    {!quote && (
                                        <Choice
                                            id="commercial_user_id"
                                            name="commercial_user_id"
                                            label="Comercial"
                                            defaultValue={
                                                commercials.find(
                                                    (user) =>
                                                        user.id === userId,
                                                )?.id ?? ''
                                            }
                                            error={errors.commercial_user_id}
                                        >
                                            <option value="">
                                                Sin asignar
                                            </option>
                                            {commercials.map((user) => (
                                                <option
                                                    key={user.id}
                                                    value={user.id}
                                                    data-i18n-exempt="user-content"
                                                >
                                                    {user.name}
                                                </option>
                                            ))}
                                        </Choice>
                                    )}
                                    <Choice
                                        id="technician_user_id"
                                        name="technician_user_id"
                                        label="Técnico"
                                        defaultValue=""
                                        error={
                                            errors.technician_user_id ??
                                            errors.assigned_user_id
                                        }
                                    >
                                        <option value="">Sin asignar</option>
                                        {technicians.map((user) => (
                                            <option
                                                key={user.id}
                                                value={user.id}
                                                data-i18n-exempt="user-content"
                                            >
                                                {user.name}
                                            </option>
                                        ))}
                                    </Choice>
                                    {alreadyCompleted ? (
                                        <Field
                                            id="completed_date"
                                            label="Fecha de finalización"
                                            type="date"
                                            required
                                            error={errors.completed_date}
                                        />
                                    ) : (
                                        <Field
                                            id="scheduled_at"
                                            label="Visita técnica (opcional)"
                                            type="datetime-local"
                                            error={
                                                errors.scheduled_at ??
                                                errors.scheduled_start ??
                                                errors.scheduled_end
                                            }
                                        />
                                    )}
                                </div>
                                {!quote && (
                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            name="already_completed"
                                            value="1"
                                            checked={alreadyCompleted}
                                            onChange={(event) =>
                                                setAlreadyCompleted(
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        La instalación ya estaba terminada antes
                                        de registrarla aquí
                                    </label>
                                )}
                                {quote && canWaiveTechnical && (
                                    <>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={requiresTechnical}
                                                onChange={(event) =>
                                                    setRequiresTechnical(
                                                        event.target.checked,
                                                    )
                                                }
                                            />
                                            Requiere visita o ingeniería
                                            validada antes de ejecutar la
                                            instalación
                                        </label>
                                        <input
                                            type="hidden"
                                            name="technical_validation_required"
                                            value={requiresTechnical ? 1 : 0}
                                        />
                                        {!requiresTechnical && (
                                            <Field
                                                id="technical_validation_reason"
                                                label="Motivo de la dispensa técnica"
                                                required
                                                error={
                                                    errors.technical_validation_reason
                                                }
                                            />
                                        )}
                                    </>
                                )}
                                <ScheduleWarningReason
                                    warnings={errors.schedule_warnings}
                                    onPlanChange={() =>
                                        clearErrors('schedule_warnings')
                                    }
                                />
                            </FormSection>
                            <FormActions
                                processing={processing}
                                submitLabel="Crear proyecto"
                                icon={<Plus />}
                            />
                        </>
                    )}
                </Form>
            </PageShell>
        </>
    );
}
