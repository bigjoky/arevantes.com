import { Link } from '@inertiajs/react';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import { date, money } from './types';

export type Costs = {
    has_actuals?: boolean;
    planned_revenue: number;
    planned_cost: number;
    planned_margin: number;
    planned_margin_percent: number | null;
    committed_purchase_cost: number;
    committed_margin: number;
    committed_margin_percent: number | null;
    actual_revenue: number;
    billed_gross: number;
    collected_cash: number;
    outstanding_cash: number;
    actual_material_cost: number;
    actual_labour_cost: number;
    supplier_service_cost: number;
    direct_expenses: number;
    actual_cost: number;
    actual_margin: number;
    actual_margin_percent: number | null;
    quality?: { score: number; issues: string[] };
    sources?: { quote: { id: number; number: string; url: string } | null };
};
export type Advance = {
    estimated_budget: string | null;
    status: string | null;
    cleared_at: string | null;
};
const advanceStates: Record<string, string> = {
    not_required: 'No requerido',
    pending: 'Pendiente',
    partial: 'Cobrado en parte',
    cleared: 'Cobrado',
};

function Figures({ items }: { items: [string, string, string?][] }) {
    return (
        <dl className="projects-costs">
            {items.map(([label, value, detail]) => (
                <div key={label}>
                    <dt>{label}</dt>
                    <dd>{value}</dd>
                    {detail && (
                        <p className="mt-1 text-xs text-muted-foreground">
                            {detail}
                        </p>
                    )}
                </div>
            ))}
        </dl>
    );
}

export default function ProjectCosts({
    costs,
    advance,
}: {
    costs: Costs;
    advance?: Advance;
}) {
    const { locale } = useLocale();
    const amount = (value: number | null | undefined) =>
        money(Number(value ?? 0));
    const margin = (value: number, percent: number | null) =>
        amount(value) + (percent === null ? '' : ` · ${percent} %`);
    const issues = costs.quality?.issues || [];

    return (
        <div className="grid min-w-0 gap-3">
            <section className="projects-panel">
                <h2>Facturas y cobros</h2>
                <Figures
                    items={[
                        ['Facturado con impuestos', amount(costs.billed_gross)],
                        ['Cobrado', amount(costs.collected_cash)],
                        ['Pendiente de cobro', amount(costs.outstanding_cash)],
                    ]}
                />
                {advance && (
                    <p className="projects-source">
                        {[
                            advance.status &&
                                `Anticipo: ${(advanceStates[advance.status] || advance.status).toLowerCase()}`,
                            advance.cleared_at &&
                                `confirmado el ${date(advance.cleared_at)}`,
                            advance.estimated_budget !== null &&
                                `Importe estimado: ${money(advance.estimated_budget)}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                )}
                {costs.sources?.quote && (
                    <Link href={costs.sources.quote.url}>
                        Ver presupuesto {costs.sources.quote.number}
                    </Link>
                )}
            </section>
            <section className="projects-panel">
                <h2>Margen</h2>
                <Figures
                    items={[
                        [
                            'Margen previsto',
                            margin(
                                costs.planned_margin,
                                costs.planned_margin_percent,
                            ),
                            `${amount(costs.planned_revenue)} de ingreso · ${amount(costs.planned_cost)} de coste`,
                        ],
                        [
                            'Margen comprometido',
                            margin(
                                costs.committed_margin,
                                costs.committed_margin_percent,
                            ),
                            `Incluye ${amount(costs.committed_purchase_cost)} de compras abiertas`,
                        ],
                        [
                            'Margen real',
                            margin(
                                costs.actual_margin,
                                costs.actual_margin_percent,
                            ),
                            `${amount(costs.actual_revenue)} facturado sin impuestos · ${amount(costs.actual_cost)} de coste`,
                        ],
                    ]}
                />
            </section>
            <section className="projects-panel">
                <h2>Costes reales</h2>
                {costs.actual_cost === 0 ? (
                    <p>No hay costes reales registrados.</p>
                ) : (
                    <Figures
                        items={[
                            [
                                'Material consumido',
                                amount(costs.actual_material_cost),
                            ],
                            ['Mano de obra', amount(costs.actual_labour_cost)],
                            [
                                'Servicios de proveedores',
                                amount(costs.supplier_service_cost),
                            ],
                            ['Gastos directos', amount(costs.direct_expenses)],
                        ]}
                    />
                )}
            </section>
            {issues.length > 0 && (
                <section className="projects-panel">
                    <h2>Datos que requieren revisión</h2>
                    <ul className="projects-cost-quality">
                        {issues.map((issue) => (
                            <li key={issue}>{translate(issue, locale)}</li>
                        ))}
                    </ul>
                </section>
            )}
            <p className="projects-source">
                Fuentes: presupuesto, consumos, horas, compras, facturación y
                gastos registrados.
            </p>
        </div>
    );
}
