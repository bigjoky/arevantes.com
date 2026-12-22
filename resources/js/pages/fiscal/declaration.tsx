import { Head, Link } from '@inertiajs/react';
import { FileCheck2 } from 'lucide-react';
import { Panel, money, date } from '@/components/billing/workspace';
import { State } from '@/components/fiscal/shared';
import { PageShell, PageHeader } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import '@/../css/fiscal.css';
type Props = {
    year: number;
    declaration: {
        id: number;
        model: string;
        period: string;
        from: string;
        to: string;
        status: string;
        amount: string;
        preparedAt: string | null;
        filedOn: string | null;
        reference: string | null;
        evidence: boolean;
        receiptHref: string | null;
    };
    summary: {
        outputVat: string | null;
        inputVat: string | null;
        paid: string | null;
        calculationVersion: string | null;
        hasSnapshot: boolean;
    };
    capabilities: { manageTax: boolean };
    manageHref: string;
};
export default function Declaration(p: Props) {
    const d = p.declaration;

    return (
        <PageShell className="fiscal-workspace">
            <Head title={`Modelo ${d.model} · ${d.period}`} />
            <PageHeader
                secondaryNavigation={null}
                title={`Modelo ${d.model} · ${d.period}`}
                description="Resultado guardado, presentación y justificante."
                breadcrumbs={[
                    { title: 'Fiscal', href: '/fiscal' },
                    d.model === '303'
                        ? { title: 'IVA', href: `/tax?year=${p.year}` }
                        : {
                              title: 'Otros modelos',
                              href: `/fiscal/modelos?year=${p.year}`,
                          },
                    {
                        title: d.period,
                        href: `/fiscal/declaraciones/${d.model}/${d.id}`,
                    },
                ]}
                actions={
                    <Button asChild variant="outline">
                        <Link href={p.manageHref}>
                            {p.capabilities.manageTax
                                ? 'Abrir y gestionar'
                                : 'Abrir'}
                        </Link>
                    </Button>
                }
            />
            <div className="fiscal-two">
                <Panel title="Resultado">
                    <dl className="fiscal-dl">
                        <div>
                            <dt>Modelo</dt>
                            <dd>{d.model}</dd>
                        </div>
                        <div>
                            <dt>Periodo</dt>
                            <dd>
                                {date(d.from)} – {date(d.to)}
                            </dd>
                        </div>
                        <div>
                            <dt>Estado</dt>
                            <dd>
                                <State value={d.status} />
                            </dd>
                        </div>
                        <div>
                            <dt>Preparado el</dt>
                            <dd>{date(d.preparedAt)}</dd>
                        </div>
                        <div>
                            <dt>Resultado</dt>
                            <dd>{money(d.amount)}</dd>
                        </div>
                        {p.summary.outputVat !== null && (
                            <>
                                <div>
                                    <dt>IVA repercutido</dt>
                                    <dd>{money(p.summary.outputVat)}</dd>
                                </div>
                                <div>
                                    <dt>IVA deducible</dt>
                                    <dd>{money(p.summary.inputVat)}</dd>
                                </div>
                                <div>
                                    <dt>Pagado</dt>
                                    <dd>{money(p.summary.paid)}</dd>
                                </div>
                            </>
                        )}
                    </dl>
                </Panel>
                <Panel title="Presentación y justificante">
                    <FileCheck2 className="fiscal-icon" />
                    <dl className="fiscal-dl">
                        <div>
                            <dt>Presentado el</dt>
                            <dd>{date(d.filedOn)}</dd>
                        </div>
                        <div>
                            <dt>Referencia</dt>
                            <dd>{d.reference ?? 'Sin referencia'}</dd>
                        </div>
                        <div>
                            <dt>Justificante</dt>
                            <dd>
                                {d.evidence
                                    ? 'Guardado y sin cambios'
                                    : 'Falta o ha cambiado'}
                            </dd>
                        </div>
                    </dl>
                    {d.receiptHref && (
                        <a href={d.receiptHref}>Descargar justificante</a>
                    )}
                </Panel>
            </div>
            <details className="fiscal-note">
                <summary>Detalle técnico</summary>
                <p>
                    Versión del cálculo:{' '}
                    {p.summary.calculationVersion ?? 'no registrada'} · Copia
                    del cálculo:{' '}
                    {p.summary.hasSnapshot ? 'guardada' : 'no disponible'}
                </p>
            </details>
        </PageShell>
    );
}
