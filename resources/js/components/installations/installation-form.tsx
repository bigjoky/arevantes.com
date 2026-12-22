import { usePage } from '@inertiajs/react';
import { Check, Loader2, MapPin, PlugZap, RefreshCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { FormActions, FormSection } from '@/components/forms/form-layout';
import InputError from '@/components/input-error';
import Form from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import type { ServiceType } from '@/lib/business-lines';
import { Field, SiteFields, TextareaField } from './form-fields';

export type CustomerOption = {
    id: number;
    name: string;
    company_name: string | null;
    email: string | null;
    phone: string | null;
    address_line_1: string | null;
    address_line_2: string | null;
    city: string | null;
    locality: string | null;
    province_state: string | null;
    postal_code: string | null;
    country: string | null;
};

export type RemoteStationOption = {
    id: number;
    provider: 'deye' | 'huawei';
    remote_identifier: string;
    name: string | null;
    address: string | null;
    installation_id: number | null;
};

export type AssigneeOption = {
    id: number;
    name: string;
    role: 'commercial' | 'technician';
};

export type InstallationFormValue = {
    id?: number;
    person_id?: number | null;
    commercial_user_id?: number | null;
    technician_user_id?: number | null;
    service_type?: ServiceType;
    monitoring_provider?: 'deye' | 'huawei' | null;
    remote_station_id?: number | null;
    deye_station_id?: string | null;
    huawei_station_code?: string | null;
    status?: string;
    project_reference?: string | null;
    site_name?: string | null;
    site_address_line_1?: string | null;
    site_street_number?: string | null;
    site_address_line_2?: string | null;
    site_city?: string | null;
    site_locality?: string | null;
    site_province_state?: string | null;
    site_postal_code?: string | null;
    site_country?: string | null;
    cadastral_reference?: string | null;
    cups?: string | null;
    cau?: string | null;
    cie_number?: string | null;
    cie_date?: string | null;
    commissioning_reference?: string | null;
    commissioning_date?: string | null;
    site_latitude?: string | null;
    site_longitude?: string | null;
    site_geocoding_provider?: string | null;
    site_geocoding_place_id?: string | null;
    site_geocoding_osm_type?: string | null;
    site_geocoding_osm_id?: string | null;
    site_geocoding_display_name?: string | null;
    site_geocoding_data?: GeocodingResult | null;
    survey_date?: string | null;
    scheduled_date?: string | null;
    completed_date?: string | null;
    estimated_budget?: string | null;
    system_power_kw?: string | null;
    panel_count?: number | null;
    inverter_brand?: string | null;
    battery_capacity_kwh?: string | null;
    charger_power_kw?: string | null;
    charger_connector_type?: string | null;
    hvac_system_type?: string | null;
    electrical_scope?: string | null;
    electrical_voltage_v?: number | null;
    electrical_phase?: 'single_phase' | 'three_phase' | 'other' | null;
    contracted_power_kw?: string | null;
    electrical_certificate_required?: boolean;
    security_system_type?: string | null;
    security_zones?: number | null;
    security_monitoring_mode?:
        | 'local'
        | 'self_monitored'
        | 'alarm_receiving_centre'
        | 'hybrid'
        | null;
    security_grade?:
        | 'unclassified'
        | 'grade_1'
        | 'grade_2'
        | 'grade_3'
        | 'grade_4'
        | null;
    site_notes?: string | null;
    technical_notes?: string | null;
};

type InstallationFormProps = {
    action: string;
    customers: CustomerOption[];
    remoteStations: RemoteStationOption[];
    assignees: AssigneeOption[];
    installation: InstallationFormValue;
    /** Dates that no work order gives yet. */
    editableDates: string[];
};

const fieldClassName = 'grid gap-2';

export const statusLabels = {
    lead: 'Pendiente',
    survey_booked: 'Visita programada',
    quoted: 'Presupuestado',
    approved: 'Aprobado',
    scheduled: 'Programado',
    in_progress: 'En ejecución',
    completed: 'Finalizado',
    cancelled: 'Cancelado',
};

const dateFields: [
    'survey_date' | 'scheduled_date' | 'completed_date',
    string,
][] = [
    ['survey_date', 'Fecha de visita'],
    ['scheduled_date', 'Inicio programado'],
    ['completed_date', 'Fecha de finalización'],
];

/** Closed by default; its fields are always sent, and it opens when one of them has an error. */
function OptionalSection({
    title,
    description,
    errors,
    children,
}: {
    title: string;
    description: string;
    errors: Record<string, string | undefined>;
    children: ReactNode;
}) {
    const box = useRef<HTMLDetailsElement>(null);
    useEffect(() => {
        const fields = Object.keys(errors);

        if (
            box.current &&
            fields.some((name) =>
                box.current?.querySelector(`[name="${CSS.escape(name)}"]`),
            )
        ) {
            box.current.open = true;
        }
    }, [errors]);

    return (
        <details
            ref={box}
            className="min-w-0 rounded-lg border bg-card p-4 sm:p-5"
        >
            <summary className="cursor-pointer text-sm font-semibold">
                {title}
            </summary>
            <p className="mt-1 max-w-3xl text-xs text-muted-foreground">
                {description}
            </p>
            <div className="mt-4 min-w-0 space-y-4">{children}</div>
        </details>
    );
}

export default function InstallationForm({
    action,
    customers,
    remoteStations,
    assignees,
    installation,
    editableDates,
}: InstallationFormProps) {
    const { locale, t } = useLocale();
    // Without this permission the server hides the amount and keeps the stored one.
    const canSeeBudget = usePage().props.auth.abilities.viewFinance;
    const [serviceType, setServiceType] = useState<ServiceType>(
        installation?.service_type ?? 'solar',
    );
    const [customerId, setCustomerId] = useState(
        installation?.person_id?.toString() ?? 'unassigned',
    );
    const localizedServiceLabels = {
        solar: t.solarInstallation,
        ev_charger: t.evChargingPoint,
        hvac: t.airconClima,
        electrical: t.electricalInstallation,
        security: t.securityInstallation,
    };

    return (
        <Form
            onResetFields={() => {
                setServiceType(installation?.service_type ?? 'solar');
                setCustomerId(
                    installation?.person_id?.toString() ?? 'unassigned',
                );
            }}
            action={action}
            method="patch"
            options={{ preserveScroll: true }}
            className="space-y-6"
        >
            {({ processing, errors }) => (
                <>
                    <FormSection
                        title="Datos del proyecto"
                        description="El estado no se edita aquí: lo mueven las órdenes de trabajo."
                    >
                        <div className={fieldClassName}>
                            <Label htmlFor="person_id">{t.customer}</Label>
                            <Select
                                value={customerId}
                                onValueChange={setCustomerId}
                            >
                                <SelectTrigger
                                    id="person_id"
                                    className="w-full"
                                >
                                    <SelectValue
                                        placeholder={t.selectCustomer}
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="unassigned">
                                        {t.unassignedCustomer}
                                    </SelectItem>
                                    {customers.map((customer) => (
                                        <SelectItem
                                            key={customer.id}
                                            value={customer.id.toString()}
                                        >
                                            {customer.company_name ||
                                                customer.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                name="person_id"
                                value={
                                    customerId === 'unassigned'
                                        ? ''
                                        : customerId
                                }
                            />
                            <InputError message={errors.person_id} />
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <div className={fieldClassName}>
                                <Label htmlFor="service_type">
                                    {t.serviceType}
                                </Label>
                                <Select
                                    name="service_type"
                                    defaultValue={serviceType}
                                    onValueChange={(value) =>
                                        setServiceType(value as ServiceType)
                                    }
                                >
                                    <SelectTrigger
                                        id="service_type"
                                        className="w-full"
                                    >
                                        <SelectValue
                                            placeholder={t.selectService}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(
                                            localizedServiceLabels,
                                        ).map(([value, label]) => (
                                            <SelectItem
                                                key={value}
                                                value={value}
                                            >
                                                {label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.service_type} />
                            </div>

                            <Field
                                id="project_reference"
                                label={t.projectReference}
                                placeholder="FV-2026-001"
                                defaultValue={installation?.project_reference}
                                error={errors.project_reference}
                            />
                            <Field
                                id="site_name"
                                label={t.siteName}
                                placeholder={translate(
                                    'Home, warehouse or community garage',
                                    locale,
                                )}
                                defaultValue={installation?.site_name}
                                error={errors.site_name}
                            />
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <div className={fieldClassName}>
                                <Label htmlFor="commercial_user_id">
                                    {translate('Commercial owner', locale)}
                                </Label>
                                <Select
                                    name="commercial_user_id"
                                    defaultValue={installation?.commercial_user_id?.toString()}
                                >
                                    <SelectTrigger
                                        id="commercial_user_id"
                                        className="w-full"
                                    >
                                        <SelectValue
                                            placeholder={translate(
                                                'Assign commercial',
                                                locale,
                                            )}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {assignees
                                            .filter(
                                                (user) =>
                                                    user.role === 'commercial',
                                            )
                                            .map((user) => (
                                                <SelectItem
                                                    key={user.id}
                                                    value={user.id.toString()}
                                                >
                                                    {user.name}
                                                </SelectItem>
                                            ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errors.commercial_user_id}
                                />
                            </div>
                            <div className={fieldClassName}>
                                <Label htmlFor="technician_user_id">
                                    {translate('Technical owner', locale)}
                                </Label>
                                <Select
                                    name="technician_user_id"
                                    defaultValue={installation?.technician_user_id?.toString()}
                                >
                                    <SelectTrigger
                                        id="technician_user_id"
                                        className="w-full"
                                    >
                                        <SelectValue
                                            placeholder={translate(
                                                'Assign technician',
                                                locale,
                                            )}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {assignees
                                            .filter(
                                                (user) =>
                                                    user.role === 'technician',
                                            )
                                            .map((user) => (
                                                <SelectItem
                                                    key={user.id}
                                                    value={user.id.toString()}
                                                >
                                                    {user.name}
                                                </SelectItem>
                                            ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errors.technician_user_id}
                                />
                            </div>
                        </div>
                    </FormSection>

                    <FormSection
                        title={translate('Site and geolocation', locale)}
                        description={translate(
                            'Enter the postal address first, then confirm the map coordinates.',
                            locale,
                        )}
                    >
                        <SiteFields site={installation} errors={errors} />

                        <GeocodingFields
                            installation={installation}
                            errors={errors}
                        />
                    </FormSection>

                    <OptionalSection
                        title="Ficha técnica"
                        description="Datos propios del tipo de instalación y su monitorización."
                        errors={errors}
                    >
                        <ServiceSpecificFields
                            serviceType={serviceType}
                            installation={installation}
                            remoteStations={remoteStations}
                            errors={errors}
                        />
                    </OptionalSection>

                    <OptionalSection
                        title="Legalización"
                        description="Datos del suministro y de la legalización. Completan los trámites municipales abiertos que los tengan en blanco."
                        errors={errors}
                    >
                        <div className="grid gap-4 md:grid-cols-2">
                            <Field
                                id="cups"
                                label="CUPS"
                                placeholder="ES1234123456789012JY"
                                defaultValue={installation?.cups}
                                error={errors.cups}
                            />
                            <Field
                                id="cau"
                                label={translate(
                                    'Código de autoconsumo (CAU)',
                                    locale,
                                )}
                                defaultValue={installation?.cau}
                                error={errors.cau}
                            />
                            <Field
                                id="cie_number"
                                label={translate('Número del CIE', locale)}
                                defaultValue={installation?.cie_number}
                                error={errors.cie_number}
                            />
                            <Field
                                id="cie_date"
                                label={translate('Fecha del CIE', locale)}
                                type="date"
                                defaultValue={installation?.cie_date}
                                error={errors.cie_date}
                            />
                            <Field
                                id="commissioning_reference"
                                label={translate(
                                    'Registro de puesta en funcionamiento (Junta)',
                                    locale,
                                )}
                                defaultValue={
                                    installation?.commissioning_reference
                                }
                                error={errors.commissioning_reference}
                            />
                            <Field
                                id="commissioning_date"
                                label={translate(
                                    'Fecha de puesta en funcionamiento',
                                    locale,
                                )}
                                type="date"
                                defaultValue={installation?.commissioning_date}
                                error={errors.commissioning_date}
                            />
                        </div>
                    </OptionalSection>

                    {(editableDates.length > 0 || canSeeBudget) && (
                        <OptionalSection
                            title="Fechas y estimación"
                            description="Solo aparecen las fechas que todavía no da ninguna orden de trabajo."
                            errors={errors}
                        >
                            <div className="grid gap-4 md:grid-cols-4">
                                {dateFields
                                    .filter(([id]) =>
                                        editableDates.includes(id),
                                    )
                                    .map(([id, label]) => (
                                        <Field
                                            key={id}
                                            id={id}
                                            label={label}
                                            type="date"
                                            defaultValue={installation[id]}
                                            error={errors[id]}
                                        />
                                    ))}
                                {canSeeBudget && (
                                    <Field
                                        id="estimated_budget"
                                        label={t.budgetEstimate}
                                        type="number"
                                        step="0.01"
                                        placeholder="0.00"
                                        defaultValue={
                                            installation.estimated_budget
                                        }
                                        error={errors.estimated_budget}
                                    />
                                )}
                            </div>
                        </OptionalSection>
                    )}

                    <OptionalSection
                        title="Notas"
                        description="Los datos de acceso, separados de las observaciones técnicas."
                        errors={errors}
                    >
                        <div className="grid gap-4 md:grid-cols-2">
                            <TextareaField
                                id="site_notes"
                                label={t.siteNotes}
                                placeholder={translate(
                                    'Roof access, garage level or machinery room',
                                    locale,
                                )}
                                defaultValue={installation?.site_notes}
                                error={errors.site_notes}
                            />
                            <TextareaField
                                id="technical_notes"
                                label={t.technicalNotes}
                                placeholder={translate(
                                    'Meter location, protections or cable route',
                                    locale,
                                )}
                                defaultValue={installation?.technical_notes}
                                error={errors.technical_notes}
                            />
                        </div>
                    </OptionalSection>

                    <FormActions
                        processing={processing}
                        submitLabel="Guardar cambios"
                        icon={<PlugZap />}
                    />
                </>
            )}
        </Form>
    );
}

type GeocodingResult = {
    provider: 'nominatim';
    place_id: string;
    osm_type: string | null;
    osm_id: string | null;
    latitude: string;
    longitude: string;
    display_name: string | null;
    category: string | null;
    type: string | null;
    importance: number | null;
    bounding_box: string[] | null;
    requested_house_number: string | null;
    house_number_match: boolean;
    address: {
        road: string | null;
        house_number: string | null;
        locality: string | null;
        municipality: string | null;
        province: string | null;
        postal_code: string | null;
        country: string | null;
        country_code: string | null;
    };
};

function GeocodingFields({
    installation,
    errors,
}: {
    installation?: InstallationFormValue;
    errors: Record<string, string | undefined>;
}) {
    const { locale, t } = useLocale();
    const [latitude, setLatitude] = useState(installation?.site_latitude ?? '');
    const [longitude, setLongitude] = useState(
        installation?.site_longitude ?? '',
    );
    const [selected, setSelected] = useState<GeocodingResult | null>(
        installation?.site_geocoding_data ?? null,
    );
    const [results, setResults] = useState<GeocodingResult[]>([]);
    const [searching, setSearching] = useState(false);
    const [message, setMessage] = useState<string | null>(null);

    async function locateAddress(form: HTMLFormElement | null) {
        if (!form) {
            return;
        }

        const data = new FormData(form);
        const query = [
            data.get('site_address_line_1'),
            data.get('site_street_number'),
            data.get('site_address_line_2'),
            data.get('site_locality'),
            data.get('site_city'),
            data.get('site_province_state'),
            data.get('site_postal_code'),
            data.get('site_country'),
        ]
            .filter(Boolean)
            .join(', ');

        setSearching(true);
        setMessage(null);
        setResults([]);

        try {
            const csrfToken = document
                .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.getAttribute('content');
            const response = await fetch('/geocoding/search', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken ?? '',
                },
                body: JSON.stringify({
                    query,
                    language: locale,
                    street: data.get('site_address_line_1'),
                    street_number: data.get('site_street_number'),
                    locality: data.get('site_locality'),
                    municipality: data.get('site_city'),
                    province: data.get('site_province_state'),
                    postal_code: data.get('site_postal_code'),
                    country: data.get('site_country'),
                }),
            });
            const payload = await response.json();

            if (!response.ok) {
                throw new Error(payload.message ?? t.locationSearchError);
            }

            const matches = payload.results as GeocodingResult[];
            setResults(matches);

            if (matches.length === 1) {
                selectResult(matches[0]);
            } else if (matches.length === 0) {
                setMessage(t.locationNotFound);
            }
        } catch (error) {
            setMessage(
                error instanceof Error ? error.message : t.locationSearchError,
            );
        } finally {
            setSearching(false);
        }
    }

    function selectResult(result: GeocodingResult) {
        setSelected(result);
        setLatitude(result.latitude);
        setLongitude(result.longitude);
        setResults([]);
        setMessage(
            result.requested_house_number && !result.house_number_match
                ? t.streetLevelMatch
                : t.locationFound,
        );
    }

    return (
        <div className="space-y-3 border-y py-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <Label>{t.mapCoordinates}</Label>
                    {selected?.display_name && (
                        <div className="mt-1 max-w-3xl text-sm text-muted-foreground">
                            <p>{selected.display_name}</p>
                            {selected.requested_house_number && (
                                <p
                                    className={
                                        selected.house_number_match
                                            ? 'mt-1 text-xs text-green-700 dark:text-emerald-300'
                                            : 'mt-1 text-xs text-amber-700 dark:text-amber-300'
                                    }
                                >
                                    {selected.house_number_match
                                        ? `${t.numberConfirmed}: ${selected.address.house_number}`
                                        : `${t.numberNotConfirmed}: ${selected.requested_house_number}`}
                                </p>
                            )}
                        </div>
                    )}
                </div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={searching}
                    onClick={(event) => locateAddress(event.currentTarget.form)}
                >
                    {searching ? (
                        <Loader2 className="animate-spin" />
                    ) : (
                        <MapPin />
                    )}
                    {searching ? t.locatingAddress : t.locateAddress}
                </Button>
            </div>

            {results.length > 1 && (
                <div className="grid gap-2" role="list">
                    {results.map((result) => (
                        <button
                            key={`${result.osm_type}-${result.osm_id}-${result.place_id}`}
                            type="button"
                            className="rounded-md border px-3 py-2 text-left text-sm hover:bg-muted"
                            onClick={() => selectResult(result)}
                        >
                            <span className="block">{result.display_name}</span>
                            {result.requested_house_number && (
                                <span
                                    className={
                                        result.house_number_match
                                            ? 'mt-1 block text-xs text-green-700 dark:text-emerald-300'
                                            : 'mt-1 block text-xs text-amber-700 dark:text-amber-300'
                                    }
                                >
                                    {result.house_number_match
                                        ? `${t.numberConfirmed}: ${result.address.house_number}`
                                        : `${t.numberNotConfirmed}: ${result.requested_house_number}`}
                                </span>
                            )}
                        </button>
                    ))}
                </div>
            )}

            {message && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    {selected && (
                        <Check className="size-4 text-green-600 dark:text-emerald-300" />
                    )}
                    {message}
                </p>
            )}

            <div className="grid gap-4 md:grid-cols-2">
                <div className={fieldClassName}>
                    <Label htmlFor="site_latitude">Latitude</Label>
                    <Input
                        id="site_latitude"
                        name="site_latitude"
                        type="number"
                        min="-90"
                        max="90"
                        step="0.0000001"
                        placeholder="37.8882"
                        value={latitude}
                        onChange={(event) => setLatitude(event.target.value)}
                    />
                    <InputError message={errors.site_latitude} />
                </div>
                <div className={fieldClassName}>
                    <Label htmlFor="site_longitude">Longitude</Label>
                    <Input
                        id="site_longitude"
                        name="site_longitude"
                        type="number"
                        min="-180"
                        max="180"
                        step="0.0000001"
                        placeholder="-4.7794"
                        value={longitude}
                        onChange={(event) => setLongitude(event.target.value)}
                    />
                    <InputError message={errors.site_longitude} />
                </div>
            </div>

            {selected && (
                <>
                    <input
                        type="hidden"
                        name="site_geocoding_provider"
                        value={selected.provider}
                    />
                    <input
                        type="hidden"
                        name="site_geocoding_place_id"
                        value={selected.place_id}
                    />
                    <input
                        type="hidden"
                        name="site_geocoding_osm_type"
                        value={selected.osm_type ?? ''}
                    />
                    <input
                        type="hidden"
                        name="site_geocoding_osm_id"
                        value={selected.osm_id ?? ''}
                    />
                    <input
                        type="hidden"
                        name="site_geocoding_display_name"
                        value={selected.display_name ?? ''}
                    />
                    <input
                        type="hidden"
                        name="site_geocoding_data"
                        value={JSON.stringify(selected)}
                    />
                </>
            )}

            <p className="text-xs text-muted-foreground">
                Data ©{' '}
                <a
                    href="https://www.openstreetmap.org/copyright"
                    target="_blank"
                    rel="noreferrer"
                    className="underline underline-offset-2"
                >
                    OpenStreetMap contributors
                </a>
                , ODbL 1.0
            </p>
        </div>
    );
}

function ServiceSpecificFields({
    serviceType,
    installation,
    remoteStations,
    errors,
}: {
    serviceType: ServiceType;
    installation?: InstallationFormValue;
    remoteStations: RemoteStationOption[];
    errors: Record<string, string | undefined>;
}) {
    const { locale, t } = useLocale();
    const [monitoringProvider, setMonitoringProvider] = useState(
        installation?.monitoring_provider ?? 'none',
    );
    const [remoteStationId, setRemoteStationId] = useState(
        installation?.remote_station_id?.toString() ?? 'none',
    );
    const [stationOptions, setStationOptions] = useState(remoteStations);
    const [stationsRefreshing, setStationsRefreshing] = useState(false);
    const [stationsMessage, setStationsMessage] = useState<string | null>(null);
    const providerStations = stationOptions.filter(
        (station) => station.provider === monitoringProvider,
    );

    async function refreshStations() {
        if (monitoringProvider === 'none') {
            return;
        }

        setStationsRefreshing(true);
        setStationsMessage(null);

        try {
            const response = await fetch('/remote-stations/refresh', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        document
                            .querySelector('meta[name="csrf-token"]')
                            ?.getAttribute('content') ?? '',
                },
                body: JSON.stringify({
                    provider: monitoringProvider,
                    installation_id: installation?.id ?? null,
                }),
            });
            const data = (await response.json()) as {
                stations?: RemoteStationOption[];
                message?: string;
            };

            if (!response.ok || !data.stations) {
                throw new Error(
                    data.message ||
                        translate('Unable to refresh stations.', locale),
                );
            }

            setStationOptions((current) => [
                ...current.filter(
                    (station) => station.provider !== monitoringProvider,
                ),
                ...data.stations!,
            ]);
            setStationsMessage(
                `${data.stations.length} ${translate('stations available.', locale)}`,
            );
        } catch (error) {
            setStationsMessage(
                error instanceof Error
                    ? error.message
                    : translate('Unable to refresh stations.', locale),
            );
        } finally {
            setStationsRefreshing(false);
        }
    }

    if (serviceType === 'solar') {
        return (
            <div className="grid gap-4 md:grid-cols-4">
                <div className={fieldClassName}>
                    <Label htmlFor="monitoring_provider">
                        {t.monitoringProvider}
                    </Label>
                    <Select
                        value={monitoringProvider}
                        onValueChange={(value) => {
                            setMonitoringProvider(value);
                            setRemoteStationId('none');
                        }}
                    >
                        <SelectTrigger
                            id="monitoring_provider"
                            className="w-full"
                        >
                            <SelectValue placeholder={t.selectProvider} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">
                                {t.noMonitoring}
                            </SelectItem>
                            <SelectItem value="huawei">
                                Huawei FusionSolar
                            </SelectItem>
                            <SelectItem value="deye">Deye Cloud</SelectItem>
                        </SelectContent>
                    </Select>
                    <input
                        type="hidden"
                        name="monitoring_provider"
                        value={
                            monitoringProvider === 'none'
                                ? ''
                                : monitoringProvider
                        }
                    />
                    <InputError message={errors.monitoring_provider} />
                </div>
                <div className={fieldClassName}>
                    <div className="flex items-center justify-between gap-2">
                        <Label htmlFor="remote_station_id">
                            {t.remoteStation}
                        </Label>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            className="size-7"
                            title={translate(
                                'Refresh available stations',
                                locale,
                            )}
                            disabled={
                                monitoringProvider === 'none' ||
                                stationsRefreshing
                            }
                            onClick={refreshStations}
                        >
                            <RefreshCw
                                className={
                                    stationsRefreshing ? 'animate-spin' : ''
                                }
                            />
                        </Button>
                    </div>
                    <Select
                        value={remoteStationId}
                        disabled={monitoringProvider === 'none'}
                        onValueChange={setRemoteStationId}
                    >
                        <SelectTrigger
                            id="remote_station_id"
                            className="w-full"
                        >
                            <SelectValue placeholder={t.selectRemoteStation} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">
                                {t.noRemoteStation}
                            </SelectItem>
                            {providerStations.map((station) => (
                                <SelectItem
                                    key={station.id}
                                    value={station.id.toString()}
                                >
                                    {station.name || station.remote_identifier}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <input
                        type="hidden"
                        name="remote_station_id"
                        value={
                            remoteStationId === 'none' ? '' : remoteStationId
                        }
                    />
                    <InputError message={errors.remote_station_id} />
                    <p className="text-xs text-muted-foreground">
                        {stationsMessage ||
                            translate(
                                'Available stations update automatically every 5 minutes.',
                                locale,
                            )}
                    </p>
                </div>
                <Field
                    id="system_power_kw"
                    label={t.systemKw}
                    type="number"
                    step="0.01"
                    placeholder="5.50"
                    defaultValue={installation?.system_power_kw}
                    error={errors.system_power_kw}
                />
                <Field
                    id="panel_count"
                    label={t.panelCount}
                    type="number"
                    step="1"
                    placeholder="12"
                    defaultValue={installation?.panel_count?.toString()}
                    error={errors.panel_count}
                />
                <Field
                    id="inverter_brand"
                    label={t.inverterBrand}
                    placeholder="Huawei, Fronius, SolarEdge..."
                    defaultValue={installation?.inverter_brand}
                    error={errors.inverter_brand}
                />
                <Field
                    id="battery_capacity_kwh"
                    label={t.batteryKwh}
                    type="number"
                    step="0.01"
                    placeholder="10.00"
                    defaultValue={installation?.battery_capacity_kwh}
                    error={errors.battery_capacity_kwh}
                />
            </div>
        );
    }

    if (serviceType === 'ev_charger') {
        return (
            <div className="grid gap-4 md:grid-cols-2">
                <Field
                    id="charger_power_kw"
                    label={t.chargerKw}
                    type="number"
                    step="0.01"
                    placeholder="7.40"
                    defaultValue={installation?.charger_power_kw}
                    error={errors.charger_power_kw}
                />
                <Field
                    id="charger_connector_type"
                    label={t.chargerConnector}
                    placeholder={translate('Type 2 or CCS', locale)}
                    defaultValue={installation?.charger_connector_type}
                    error={errors.charger_connector_type}
                />
            </div>
        );
    }

    if (serviceType === 'hvac') {
        return (
            <Field
                id="hvac_system_type"
                label={t.climaSystem}
                placeholder={translate('Split, ducted or aerothermal', locale)}
                defaultValue={installation?.hvac_system_type}
                error={errors.hvac_system_type}
            />
        );
    }

    if (serviceType === 'electrical') {
        return (
            <div className="grid gap-4 md:grid-cols-2">
                <Field
                    id="electrical_scope"
                    label={t.electricalScope}
                    placeholder={translate(
                        'Panel upgrade, wiring or certification',
                        locale,
                    )}
                    defaultValue={installation?.electrical_scope}
                    error={errors.electrical_scope}
                />
                <Field
                    id="electrical_voltage_v"
                    label={t.electricalVoltage}
                    type="number"
                    step="1"
                    placeholder="230"
                    defaultValue={installation?.electrical_voltage_v?.toString()}
                    error={errors.electrical_voltage_v}
                />
                <SelectField
                    id="electrical_phase"
                    label={t.electricalPhase}
                    defaultValue={installation?.electrical_phase ?? ''}
                    options={[
                        ['single_phase', t.singlePhase],
                        ['three_phase', t.threePhase],
                        ['other', t.other],
                    ]}
                    error={errors.electrical_phase}
                />
                <Field
                    id="contracted_power_kw"
                    label={t.contractedPower}
                    type="number"
                    step="0.01"
                    placeholder="5.75"
                    defaultValue={installation?.contracted_power_kw}
                    error={errors.contracted_power_kw}
                />
                <label className="flex items-center gap-3 rounded-md border p-3 text-sm">
                    <input
                        type="hidden"
                        name="electrical_certificate_required"
                        value="0"
                    />
                    <input
                        type="checkbox"
                        name="electrical_certificate_required"
                        value="1"
                        defaultChecked={
                            installation?.electrical_certificate_required
                        }
                        className="size-4"
                    />
                    {t.electricalCertificateRequired}
                </label>
            </div>
        );
    }

    return (
        <div className="grid gap-4 md:grid-cols-2">
            <Field
                id="security_system_type"
                label={t.securitySystemType}
                placeholder={translate(
                    'Intrusion alarm, CCTV or access control',
                    locale,
                )}
                defaultValue={installation?.security_system_type}
                error={errors.security_system_type}
            />
            <Field
                id="security_zones"
                label={t.securityZones}
                type="number"
                step="1"
                placeholder="8"
                defaultValue={installation?.security_zones?.toString()}
                error={errors.security_zones}
            />
            <SelectField
                id="security_monitoring_mode"
                label={t.securityMonitoringMode}
                defaultValue={installation?.security_monitoring_mode ?? ''}
                options={[
                    ['local', t.localAlarm],
                    ['self_monitored', t.selfMonitored],
                    ['alarm_receiving_centre', t.alarmReceivingCentre],
                    ['hybrid', t.hybridMonitoring],
                ]}
                error={errors.security_monitoring_mode}
            />
            <SelectField
                id="security_grade"
                label={t.securityGrade}
                defaultValue={installation?.security_grade ?? ''}
                options={[
                    ['unclassified', t.unclassified],
                    ['grade_1', 'Grade 1'],
                    ['grade_2', 'Grade 2'],
                    ['grade_3', 'Grade 3'],
                    ['grade_4', 'Grade 4'],
                ]}
                error={errors.security_grade}
            />
        </div>
    );
}

function SelectField({
    id,
    label,
    defaultValue,
    options,
    error,
}: {
    id: string;
    label: string;
    defaultValue: string;
    options: Array<readonly [string, string]>;
    error?: string;
}) {
    return (
        <div className={fieldClassName}>
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                name={id}
                defaultValue={defaultValue}
                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                <option value="">—</option>
                {options.map(([value, optionLabel]) => (
                    <option key={value} value={value}>
                        {optionLabel}
                    </option>
                ))}
            </select>
            <InputError message={error} />
        </div>
    );
}
