import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Empty, Panel, date } from '@/components/billing/workspace';
import { CompanyLine, State, YearSelect } from '@/components/fiscal/shared';
import type { FiscalContext } from '@/components/fiscal/shared';
import { PageHeader, PageShell } from '@/components/page-shell';
import ProjectDialog, {
    ProjectDialogContent,
} from '@/components/projects/protected-dialog';
import Form from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import {
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import '@/../css/fiscal.css';

type Props = FiscalContext & {
    census: {
        current: boolean;
        supported: boolean;
        settings: Record<string, string> | null;
        author: string | null;
        source_reference: string | null;
    };
    rates: {
        id: number;
        name: string;
        rate: string;
        kind: string;
        is_active: boolean;
        is_default: boolean;
    }[];
    fiscalYears: {
        id: number;
        year: number;
        starts_on: string;
        ends_on: string;
        status: string;
    }[];
    calendar: { loaded: boolean; available: boolean; official: string };
    capabilities: {
        manageTax: boolean;
        manageCensus: boolean;
        manageYears: boolean;
    };
};

const configNames: Record<string, string> = {
    model303: 'Presenta el modelo 303',
    vat_regime: 'Régimen de IVA',
    periodicity: 'Periodicidad',
    territory: 'Territorio',
    cash_accounting: 'Criterio de caja',
    cash_recipient: 'Compra a empresas en criterio de caja',
    prorrata: 'Prorrata',
    redeme: 'Devolución mensual (REDEME)',
    sii: 'Suministro inmediato (SII)',
};
const configValues: Record<string, string> = {
    unknown: 'Pendiente de revisar',
    yes: 'Sí',
    no: 'No',
    general: 'General',
    simplified: 'Simplificado',
    mixed: 'Mixto',
    quarterly: 'Trimestral',
    monthly: 'Mensual',
    common: 'Común',
    foral: 'Foral',
    none: 'Sin prorrata',
    special: 'Especial',
};
const kinds: Record<string, string> = {
    vat: 'IVA',
    exempt: 'Exento',
    withholding: 'Retención',
};
const percent = (value: string) =>
    `${new Intl.NumberFormat('es-ES', { maximumFractionDigits: 2 }).format(Number(value))} %`;

export default function FiscalSettings(p: Props) {
    return (
        <PageShell className="fiscal-workspace">
            <Head title="Ajustes de Fiscal" />
            <PageHeader
                secondaryNavigation={null}
                breadcrumbs={[
                    { title: 'Fiscal', href: '/fiscal' },
                    { title: 'Ajustes', href: '/fiscal/ajustes' },
                ]}
                title="Ajustes de Fiscal"
                description="Datos censales, tipos de IVA, ejercicios y calendario."
                metadata={<CompanyLine company={p.company} />}
                actions={<YearSelect year={p.year} years={p.years} />}
            />
            <div className="fiscal-two">
                <Panel
                    title={`Datos censales ${p.year}`}
                    action={
                        p.capabilities.manageCensus && (
                            <Link
                                href={`/company-fiscal/census?year=${p.year}`}
                            >
                                Revisar
                            </Link>
                        )
                    }
                >
                    <p className="fiscal-note">
                        {!p.census.current
                            ? 'Pendientes de revisar. Sin ellos no se puede preparar el 303.'
                            : p.census.supported
                              ? 'Revisados y vigentes.'
                              : 'Revisados, pero la aplicación no prepara el 303 con esta configuración.'}
                    </p>
                    <dl className="fiscal-dl">
                        {Object.entries(configNames).map(([key, label]) => (
                            <div key={key}>
                                <dt>{label}</dt>
                                <dd>
                                    {configValues[
                                        p.census.settings?.[key] ?? 'unknown'
                                    ] ?? 'Pendiente de revisar'}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {p.census.author && (
                        <p className="fiscal-note">
                            Última revisión: {p.census.author}
                            {p.census.source_reference
                                ? ` · ${p.census.source_reference}`
                                : ''}
                        </p>
                    )}
                </Panel>
                <Panel
                    title="Tipos de impuesto"
                    action={p.capabilities.manageTax && <NewRate />}
                >
                    {p.rates.length ? (
                        <dl className="fiscal-dl">
                            {p.rates.map((rate) => (
                                <div key={rate.id}>
                                    <dt>
                                        {rate.name}
                                        {rate.name.includes(
                                            kinds[rate.kind] ?? rate.kind,
                                        )
                                            ? ''
                                            : ` · ${kinds[rate.kind] ?? rate.kind}`}
                                        {rate.is_default
                                            ? ' · Predeterminado'
                                            : ''}
                                        {rate.is_active ? '' : ' · Inactivo'}
                                    </dt>
                                    <dd>{percent(rate.rate)}</dd>
                                </div>
                            ))}
                        </dl>
                    ) : (
                        <Empty>No hay tipos configurados.</Empty>
                    )}
                </Panel>
                <Panel
                    title="Ejercicios"
                    action={
                        p.capabilities.manageYears && (
                            <Link href="/company-fiscal">Gestionar</Link>
                        )
                    }
                >
                    {p.fiscalYears.length ? (
                        <dl className="fiscal-dl">
                            {p.fiscalYears.map((year) => (
                                <div key={year.id}>
                                    <dt>
                                        {year.year} · {date(year.starts_on)} –{' '}
                                        {date(year.ends_on)}
                                    </dt>
                                    <dd>
                                        <State value={year.status} />
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    ) : (
                        <Empty>No existen ejercicios configurados.</Empty>
                    )}
                </Panel>
                <Panel title={`Calendario fiscal ${p.year}`}>
                    <p className="fiscal-note">
                        {p.calendar.loaded
                            ? 'Los plazos oficiales de este año están cargados.'
                            : p.calendar.available
                              ? 'Cárgalos para ver el plazo del 303 y lo que queda por pagar en Tesorería.'
                              : 'La aplicación todavía no tiene los plazos de este año. Consulta las fechas en la AEAT.'}
                    </p>
                    {!p.calendar.loaded &&
                        p.calendar.available &&
                        p.capabilities.manageCensus && (
                            <Button
                                className="my-3"
                                onClick={() =>
                                    router.post(
                                        '/fiscal/calendario',
                                        { year: p.year },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Cargar plazos de {p.year}
                            </Button>
                        )}
                    <a
                        href={p.calendar.official}
                        target="_blank"
                        rel="noreferrer"
                    >
                        Calendario de la AEAT ↗
                    </a>
                </Panel>
            </div>
        </PageShell>
    );
}

function NewRate() {
    return (
        <ProjectDialog>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    <Plus />
                    Nuevo tipo de IVA
                </Button>
            </DialogTrigger>
            <ProjectDialogContent>
                <DialogHeader>
                    <DialogTitle>Nuevo tipo de IVA</DialogTitle>
                </DialogHeader>
                <Form action="/fiscal/tax-rates" method="post">
                    {({ errors, processing }) => (
                        <div className="fiscal-form">
                            <label>
                                Nombre
                                <Input name="name" required maxLength={100} />
                            </label>
                            <label>
                                Porcentaje
                                <Input
                                    name="rate"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    required
                                />
                            </label>
                            <input type="hidden" name="kind" value="vat" />
                            <p>Las facturas ya registradas no cambian.</p>
                            {Object.values(errors).map((error, index) => (
                                <p role="alert" key={index}>
                                    {error}
                                </p>
                            ))}
                            <Button disabled={processing}>Guardar</Button>
                        </div>
                    )}
                </Form>
            </ProjectDialogContent>
        </ProjectDialog>
    );
}
