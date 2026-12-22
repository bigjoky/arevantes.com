import { Head, Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { Panel, date, money } from '@/components/billing/workspace';
import { CompanyLine, State, YearSelect } from '@/components/fiscal/shared';
import type { FiscalContext } from '@/components/fiscal/shared';
import { PageHeader, PageShell } from '@/components/page-shell';
import '@/../css/fiscal.css';

type Props = FiscalContext & {
    models: {
        code: string;
        name: string;
        obligation: string | null;
        reason: string | null;
        status: string;
        filedOn: string | null;
        amount: string | null;
        deadline: string | null;
        deadlineCondition: string | null;
        check: { differences: number; unchecked: number } | null;
        href: string | null;
    }[];
    withholding: string;
};

const obligations: Record<string, string> = {
    obliged: 'Hay que presentarlo',
    not_obliged: 'No hay que presentarlo',
    exonerated: 'Exonerado',
};
const unknown: Record<string, string> = {
    census_not_reviewed: 'Revisa los datos censales para saber si te aplica',
    regime_or_territory_not_modelled:
        'La aplicación no cubre este régimen o territorio',
    design_not_available:
        'El modelo de este ejercicio todavía no está disponible',
    erp_incomplete: 'Se sabrá al cerrar el año y revisar todas las facturas',
};

export default function FiscalModels(p: Props) {
    return (
        <PageShell className="fiscal-workspace">
            <Head title="Otros modelos" />
            <PageHeader
                secondaryNavigation={null}
                breadcrumbs={[
                    { title: 'Fiscal', href: '/fiscal' },
                    { title: 'Otros modelos', href: '/fiscal/modelos' },
                ]}
                title="Otros modelos"
                description="Declaraciones anuales. El 303 está en IVA."
                metadata={<CompanyLine company={p.company} />}
                actions={<YearSelect year={p.year} years={p.years} />}
            />
            <div className="fiscal-three">
                {p.models.map((model) => (
                    <article className="fiscal-model" key={model.code}>
                        <FileText aria-hidden />
                        <div>
                            <strong>
                                Modelo {model.code} · {p.year}
                            </strong>
                            <span>{model.name}</span>
                            <State value={model.status} />
                            {model.obligation && (
                                <small>
                                    {obligations[model.obligation] ??
                                        unknown[model.reason ?? ''] ??
                                        'No se sabe si te aplica'}
                                </small>
                            )}
                            {model.status !== 'filed' && (
                                <small>
                                    {model.deadline
                                        ? `Plazo: hasta el ${date(model.deadline)}${model.deadlineCondition ? ', si el ejercicio es el año natural' : ''}`
                                        : 'Plazo no disponible en la aplicación'}
                                </small>
                            )}
                            {model.amount !== null && (
                                <small>
                                    Resultado guardado: {money(model.amount)}
                                </small>
                            )}
                            {model.filedOn && (
                                <small>
                                    Presentado el {date(model.filedOn)}
                                </small>
                            )}
                            {model.check && (
                                <small>
                                    {model.check.differences > 0
                                        ? `${model.check.differences} datos no coinciden con la aplicación`
                                        : model.check.unchecked > 0
                                          ? 'Sin diferencias en lo que se ha podido comprobar'
                                          : 'Coincide con la aplicación'}
                                </small>
                            )}
                            {model.href && (
                                <Link href={model.href}>
                                    Abrir el modelo {model.code}
                                </Link>
                            )}
                        </div>
                    </article>
                ))}
            </div>
            {Number(p.withholding) !== 0 && (
                <Panel title="Retenciones">
                    <p className="fiscal-note">
                        Tus gastos de {p.year} incluyen {money(p.withholding)}{' '}
                        de retenciones. La aplicación no prepara los modelos 111
                        y 115: gestiónalos con tu asesoría.
                    </p>
                </Panel>
            )}
        </PageShell>
    );
}
