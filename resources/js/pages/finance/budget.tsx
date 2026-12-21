import '@/../css/finance-mobile.css';
import '@/../css/finance.css';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Plus, Target, WalletCards } from 'lucide-react';
import { useState } from 'react';
import { Panel } from '@/components/billing/workspace';
import { financeLabel } from '@/components/finance/labels';
import Form from '@/components/finance/protected-form';
import { PageShell, PageHeader } from '@/components/page-shell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
type Due = {
    id: number;
    kind?: string;
    number: string;
    party: string;
    due_date: string | null;
    days_overdue: number;
    status: string;
    outstanding: number;
    payment_batch?: {
        id: number;
        number: string;
        status: string;
    } | null;
    collection_action?: {
        status: string;
        resolution_reason: string | null;
        assigned_to: number | null;
        assignee: string | null;
        contacted_on: string | null;
        promised_on: string | null;
        promised_amount: number | null;
        next_action_on: string | null;
        resolved_at: string | null;
        notes: string | null;
        events: {
            id: number;
            event_type: string;
            status_from: string | null;
            status_to: string | null;
            promised_on: string | null;
            promised_amount: number | null;
            next_action_on: string | null;
            notes: string | null;
            occurred_at: string;
            creator: string | null;
        }[];
    } | null;
};
type BudgetPeriod = {
    status: 'draft' | 'approved';
    currentRevision: number;
    approvedBy: string | null;
    approvedAt: string | null;
    reopenedAt: string | null;
    reopenReason: string | null;
    configuredValues: number;
    requiredValues: number;
    versions: {
        id: number;
        revision: number;
        approvedBy: string | null;
        approvedAt: string;
        approvalNotes: string | null;
        operatingResult: number;
        cashNet: number;
    }[];
};
type Flow = {
    month: string;
    net: number;
    budgetNet: number;
};
type Performance = {
    month: string;
    result: number;
    budgetResult: number;
};
type ForecastItem = {
    id: number;
    direction: 'in' | 'out';
    category: string;
    financial_category: {
        id: number;
        code: string;
        name: string;
        reporting_group: string;
    } | null;
    description: string;
    amount: string;
    baseline_amount: string | null;
    due_on: string;
    baseline_due_on: string | null;
    probability: number;
    recurrence: string | null;
    status: string;
    actual_amount: string | null;
    settled_on: string | null;
    settlement_notes: string | null;
    settler: { name: string } | null;
};
type Budget = {
    id: number;
    month: number;
    category: string;
    financial_category_id: number | null;
    financial_category: {
        id: number;
        code: string;
        name: string;
        reporting_group: string;
    } | null;
    amount: string;
};
type BudgetAlert = {
    key: string;
    type: 'operating' | 'cash' | 'liquidity' | 'concentration';
    month: number | null;
    monthLabel: string | null;
    severity: 'warning' | 'critical';
    variance: number;
    variancePercent: number | null;
    message: string;
    actionId: number | null;
    status: 'open' | 'in_review' | 'resolved';
    assignedTo: number | null;
    assignee: string | null;
    notes: string | null;
    resolvedAt: string | null;
    href?: string | null;
};
type PaymentBatch = {
    id: number;
    number: string;
    planned_on: string;
    status: string;
    total: number;
    account: { name: string } | null;
    exporter: { name: string } | null;
    exported_at: string | null;
    export_sha256: string | null;
    executor: { name: string } | null;
    executed_at: string | null;
    reconciled_at: string | null;
    item_count: number;
    items: {
        id: number;
        kind: 'invoice' | 'expense';
        payable_id: number;
        number: string;
        party: string;
        amount: number;
        payment_registered: boolean;
        reconciled: boolean;
    }[];
};
type FinanceUser = { id: number; name: string };
type FinancialCategory = {
    id: number;
    code: string;
    name: string;
    reportingGroup: 'revenue' | 'costs' | 'cash_in' | 'cash_out';
};
type FinancialTaxonomyItem = FinancialCategory & {
    isSystem: boolean;
    isActive: boolean;
    usageCount: number;
};
type CategoryAccount = {
    id: number;
    code: string;
    name: string;
    type: 'income' | 'expense';
    financial_category_id: number | null;
};
type TaxonomyComparison = {
    rows: {
        id: number;
        code: string;
        name: string;
        reportingGroup: FinancialCategory['reportingGroup'];
        isActive: boolean;
        budget: number;
        forecast: number;
        actual: number;
        budgetVariance: number;
        forecastVariance: number;
        actualHref: string;
    }[];
    selectedCategory: FinancialCategory | null;
    evidence: {
        id: string;
        date: string;
        reference: string;
        description: string;
        amount: number;
        href: string | null;
    }[];
};

const sections = [
    ['avisos', 'Avisos'],
    ['presupuesto', 'Presupuesto anual'],
    ['remesas', 'Remesas de pago'],
    ['categorias', 'Categorías'],
];
const batchStatus: Record<string, string> = {
    draft: 'Pendiente de aprobar',
    approved: 'Aprobada',
    exported: 'Fichero SEPA generado',
    paid: 'Pagada',
    reconciled: 'Conciliada',
    cancelled: 'Anulada',
};
const periodStatus: Record<string, string> = {
    draft: 'Borrador',
    approved: 'Aprobado',
};
const groupLabels: Record<string, string> = {
    revenue: 'Ingresos',
    costs: 'Gastos',
    cash_in: 'Entradas de caja',
    cash_out: 'Salidas de caja',
};
const alertStatus: Record<string, string> = {
    open: 'Abierto',
    in_review: 'En revisión',
    resolved: 'Resuelto',
};

export default function FinanceBudget({
    year,
    cashFlow,
    performance,
    payables,
    forecastItems,
    budgets,
    budgetPeriod,
    budgetSummary,
    budgetAlerts,
    alertSettings,
    comparison,
    paymentBatches,
    bankAccounts,
    financeUsers,
    financialCategories,
    financialTaxonomy,
    categoryAccounts,
    taxonomyComparison,
    planningRequestId,
    can,
}: {
    year: number;
    cashFlow: Flow[];
    performance: Performance[];
    payables: Due[];
    forecastItems: ForecastItem[];
    budgets: Budget[];
    budgetPeriod: BudgetPeriod;
    budgetSummary: {
        result: number;
        actualResult: number;
        variance: number;
        cashNet: number;
        actualCashNet: number;
        cashVariance: number;
    };
    budgetAlerts: BudgetAlert[];
    alertSettings: {
        operatingVariancePercent: number;
        cashVariancePercent: number;
        liquidityBufferAmount: number;
        customerConcentrationPercent: number;
    };
    comparison: {
        previousYear: number;
        result: number;
        revenueChange: number | null;
        resultChange: number | null;
    };
    paymentBatches: PaymentBatch[];
    bankAccounts: { id: number; name: string; iban: string | null }[];
    financeUsers: FinanceUser[];
    financialCategories: FinancialCategory[];
    financialTaxonomy: FinancialTaxonomyItem[];
    categoryAccounts?: CategoryAccount[];
    taxonomyComparison: TaxonomyComparison;
    planningRequestId: number | null;
    can: {
        manageTreasury: boolean;
        manageAccounting: boolean;
        approvePayments: boolean;
        approveBudgets: boolean;
    };
}) {
    const activeBudgetAlerts = budgetAlerts.filter(
        (alert) => alert.status !== 'resolved',
    ).length;
    const plannable = payables.filter((item) => !item.payment_batch);

    return (
        <PageShell className="finance-workspace">
            <Head title="Presupuesto" />
            <PageHeader
                title="Presupuesto"
                description={`Presupuesto anual frente a real, remesas de pago y avisos financieros · ${year}`}
                breadcrumbs={[
                    { title: 'Finanzas', href: '/finance' },
                    { title: 'Presupuesto', href: '/finance?area=budget' },
                ]}
                actions={<ExportMenu year={year} />}
            />
            <nav
                className="finance-tabs"
                aria-label="Secciones del presupuesto"
            >
                {sections.map(([id, label]) => (
                    <a key={id} href={`#${id}`}>
                        {label}
                    </a>
                ))}
            </nav>
            {planningRequestId && (
                <Panel
                    title={`Partidas previstas de la solicitud de planificación #${planningRequestId}`}
                    action={
                        <Link href="/finance?area=forecasts">
                            Ver en Previsiones
                        </Link>
                    }
                >
                    {forecastItems.length === 0 ? (
                        <p>Esta solicitud no generó partidas en {year}.</p>
                    ) : (
                        forecastItems.map((item) => (
                            <div
                                className="finance-movement-card"
                                key={item.id}
                            >
                                <strong>{item.description}</strong>
                                <span>
                                    {date(item.due_on)} ·{' '}
                                    {item.direction === 'in' ? '+' : '−'}
                                    {money(Number(item.amount))} ·{' '}
                                    {item.financial_category?.name ??
                                        item.category}
                                </span>
                            </div>
                        ))
                    )}
                </Panel>
            )}
            <section id="avisos">
                <span id="financial-alerts" />
                <Panel
                    title={`Avisos financieros · ${activeBudgetAlerts} ${activeBudgetAlerts === 1 ? 'abierto' : 'abiertos'}`}
                >
                    {budgetAlerts.length === 0 && (
                        <p>
                            No hay avisos: el presupuesto, la caja y la
                            concentración de clientes están dentro de los
                            límites configurados.
                        </p>
                    )}
                    {budgetAlerts.map((alert) => (
                        <div
                            key={alert.key}
                            className={`finance-movement-card ${alert.status === 'resolved' ? 'opacity-70' : ''}`}
                        >
                            <strong>
                                {alert.monthLabel
                                    ? `${alert.monthLabel} · `
                                    : ''}
                                {alert.message}
                            </strong>
                            <span>
                                {alertStatus[alert.status] ?? alert.status} ·{' '}
                                {money(alert.variance)}
                                {alert.variancePercent !== null
                                    ? alert.type === 'concentration'
                                        ? ` · ${alert.variancePercent} % de la cartera`
                                        : ` · ${alert.variancePercent} % desfavorable`
                                    : ' · frente al colchón de liquidez'}
                                {alert.assignee ? ` · ${alert.assignee}` : ''}
                            </span>
                            {alert.notes && (
                                <small>
                                    {alert.notes}
                                    {alert.resolvedAt
                                        ? ` · Resuelto ${dateTime(alert.resolvedAt)}`
                                        : ''}
                                </small>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {alert.month !== null && (
                                    <Button variant="ghost" size="sm" asChild>
                                        <a
                                            href={`#budget-month-${alert.month}`}
                                        >
                                            Ver el mes
                                        </a>
                                    </Button>
                                )}
                                {alert.href && (
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link href={alert.href}>
                                            Ver cliente
                                        </Link>
                                    </Button>
                                )}
                            </div>
                            {can.manageTreasury && (
                                <Form
                                    action="/finance/alerts"
                                    method="patch"
                                    className="finance-form md:grid-cols-[9rem_12rem_1fr_auto]"
                                >
                                    <input
                                        type="hidden"
                                        name="year"
                                        value={year}
                                    />
                                    <input
                                        type="hidden"
                                        name="alert_key"
                                        value={alert.key}
                                    />
                                    <label>
                                        Estado
                                        <select
                                            name="status"
                                            className={nativeSelectClass}
                                            defaultValue={alert.status}
                                        >
                                            <option value="open">
                                                Abierto
                                            </option>
                                            <option value="in_review">
                                                En revisión
                                            </option>
                                            <option value="resolved">
                                                Resuelto
                                            </option>
                                        </select>
                                    </label>
                                    <label>
                                        Responsable
                                        <select
                                            name="assigned_to"
                                            className={nativeSelectClass}
                                            defaultValue={
                                                alert.assignedTo ?? ''
                                            }
                                        >
                                            <option value="">
                                                Sin asignar
                                            </option>
                                            {financeUsers.map((user) => (
                                                <option
                                                    key={user.id}
                                                    value={user.id}
                                                >
                                                    {user.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label>
                                        Nota de seguimiento
                                        <Input
                                            name="notes"
                                            minLength={3}
                                            maxLength={2000}
                                            defaultValue={alert.notes ?? ''}
                                            placeholder="Causa y siguiente paso"
                                            required
                                        />
                                    </label>
                                    <div className="flex items-end">
                                        <Button variant="outline">
                                            Guardar
                                        </Button>
                                    </div>
                                </Form>
                            )}
                        </div>
                    ))}
                </Panel>
            </section>
            <section id="presupuesto">
                <Panel title="Presupuesto anual">
                    <div className="p-4">
                        <div className="mb-3 flex items-center justify-between gap-3">
                            <div className="flex items-center gap-2">
                                <Target className="size-4 text-muted-foreground" />
                                <h2 className="font-semibold">
                                    Presupuesto frente a real
                                </h2>
                            </div>
                            <Badge
                                variant={
                                    budgetPeriod.status === 'approved'
                                        ? 'default'
                                        : 'outline'
                                }
                            >
                                {periodStatus[budgetPeriod.status] ??
                                    budgetPeriod.status}
                                {budgetPeriod.currentRevision > 0 &&
                                    ` · v${budgetPeriod.currentRevision}`}
                            </Badge>
                        </div>
                        <div className="grid gap-x-8 border-y text-sm sm:grid-cols-2">
                            <Total
                                label="Resultado previsto"
                                value={budgetSummary.result}
                            />
                            <Total
                                label="Resultado real"
                                value={budgetSummary.actualResult}
                            />
                            <Total
                                label="Desviación del resultado"
                                value={budgetSummary.variance}
                                strong
                            />
                            <Total
                                label={
                                    <>Resultado de {comparison.previousYear}</>
                                }
                                value={comparison.result}
                            />
                            <Total
                                label="Caja neta prevista"
                                value={budgetSummary.cashNet}
                            />
                            <Total
                                label="Caja neta real"
                                value={budgetSummary.actualCashNet}
                            />
                            <Total
                                label="Desviación de caja"
                                value={budgetSummary.cashVariance}
                                strong
                            />
                        </div>
                        <p className="mt-3 text-sm text-muted-foreground">
                            Ingresos frente al año anterior:{' '}
                            {comparison.revenueChange === null
                                ? 'sin datos del año anterior'
                                : `${comparison.revenueChange}%`}
                            {' · '}
                            {'Resultado frente al año anterior:'}{' '}
                            {comparison.resultChange === null
                                ? 'sin datos del año anterior'
                                : `${comparison.resultChange}%`}
                        </p>
                        <BudgetGovernance
                            year={year}
                            period={budgetPeriod}
                            canApprove={can.approveBudgets}
                        />
                        {budgetPeriod.status === 'approved' && (
                            <p className="mt-3 text-sm font-medium text-muted-foreground">
                                El presupuesto está aprobado y bloqueado.
                                Reábrelo para cambiar importes.
                            </p>
                        )}
                        {can.manageTreasury &&
                            budgetPeriod.status === 'draft' && (
                                <BudgetForm
                                    year={year}
                                    budgets={budgets}
                                    performance={performance}
                                    cashFlow={cashFlow}
                                    alertSettings={alertSettings}
                                    alertCount={budgetAlerts.length}
                                    financialCategories={financialCategories}
                                />
                            )}
                    </div>
                </Panel>
            </section>
            <section id="remesas">
                <Panel title="Pagos pendientes para remesar">
                    {plannable.length === 0 ? (
                        <p>No hay facturas ni gastos pendientes sin remesa.</p>
                    ) : (
                        <div className="finance-table-scroll">
                            <table className="finance-bank-table">
                                <thead>
                                    <tr>
                                        <th>Documento</th>
                                        <th>Proveedor</th>
                                        <th>Vence</th>
                                        <th>Pendiente</th>
                                        {can.manageTreasury && <th>Acción</th>}
                                    </tr>
                                </thead>
                                <tbody>
                                    {plannable.map((item) => (
                                        <tr key={`${item.kind}-${item.id}`}>
                                            <td data-label="Documento">
                                                <Link
                                                    href={
                                                        item.kind === 'expense'
                                                            ? `/expenses/${item.id}`
                                                            : `/purchases/${item.id}`
                                                    }
                                                >
                                                    {item.number}
                                                </Link>
                                            </td>
                                            <td data-label="Proveedor">
                                                {item.party || '—'}
                                            </td>
                                            <td data-label="Vence">
                                                {item.due_date
                                                    ? date(item.due_date)
                                                    : 'Sin fecha'}
                                                {item.days_overdue > 0 && (
                                                    <small>
                                                        Vencido hace{' '}
                                                        {item.days_overdue} días
                                                    </small>
                                                )}
                                            </td>
                                            <td data-label="Pendiente">
                                                {money(item.outstanding)}
                                            </td>
                                            {can.manageTreasury && (
                                                <td data-label="Acción">
                                                    <PaymentPlanForm
                                                        item={item}
                                                        accounts={bankAccounts}
                                                    />
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
                <Panel title="Remesas de pago">
                    {paymentBatches.length === 0 ? (
                        <p>Aún no hay remesas preparadas.</p>
                    ) : (
                        <div className="finance-table-scroll">
                            <table className="finance-bank-table">
                                <thead>
                                    <tr>
                                        <th>Remesa</th>
                                        <th>Fecha prevista</th>
                                        <th>Cuenta</th>
                                        <th>Estado</th>
                                        <th>Total</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {paymentBatches.map((batch) => (
                                        <tr key={batch.id}>
                                            <td data-label="Remesa">
                                                <details>
                                                    <summary>
                                                        {batch.number} ·{' '}
                                                        {batch.item_count}{' '}
                                                        {batch.item_count === 1
                                                            ? 'documento'
                                                            : 'documentos'}
                                                    </summary>
                                                    {batch.items.map((item) => (
                                                        <small key={item.id}>
                                                            {item.number} ·{' '}
                                                            {item.party} ·{' '}
                                                            {money(item.amount)}
                                                            {item.reconciled
                                                                ? ' · conciliado'
                                                                : item.payment_registered
                                                                  ? ' · pagado'
                                                                  : ''}
                                                        </small>
                                                    ))}
                                                </details>
                                            </td>
                                            <td data-label="Fecha prevista">
                                                {date(batch.planned_on)}
                                            </td>
                                            <td data-label="Cuenta">
                                                {batch.account?.name || '—'}
                                            </td>
                                            <td data-label="Estado">
                                                {batchStatus[batch.status] ??
                                                    batch.status}
                                                {batch.exporter &&
                                                    batch.exported_at && (
                                                        <small>
                                                            Fichero de{' '}
                                                            {
                                                                batch.exporter
                                                                    .name
                                                            }{' '}
                                                            ·{' '}
                                                            {date(
                                                                batch.exported_at,
                                                            )}
                                                        </small>
                                                    )}
                                                {batch.executor && (
                                                    <small>
                                                        {batch.executor.name}
                                                        {batch.reconciled_at
                                                            ? ` · conciliada ${date(batch.reconciled_at)}`
                                                            : batch.executed_at
                                                              ? ` · pagada ${date(batch.executed_at)}`
                                                              : ''}
                                                    </small>
                                                )}
                                            </td>
                                            <td data-label="Total">
                                                {money(batch.total)}
                                            </td>
                                            <td data-label="Acciones">
                                                <div className="flex flex-wrap gap-2">
                                                    {can.approvePayments &&
                                                        batch.status ===
                                                            'draft' && (
                                                            <Form
                                                                action={`/finance/payment-batches/${batch.id}/approve`}
                                                                method="post"
                                                            >
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                >
                                                                    Aprobar
                                                                </Button>
                                                            </Form>
                                                        )}
                                                    {can.approvePayments &&
                                                        batch.status ===
                                                            'approved' && (
                                                            <Form
                                                                action={`/finance/payment-batches/${batch.id}/sepa`}
                                                                method="post"
                                                            >
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                >
                                                                    Generar
                                                                    fichero SEPA
                                                                </Button>
                                                            </Form>
                                                        )}
                                                    {can.approvePayments &&
                                                        [
                                                            'exported',
                                                            'paid',
                                                            'reconciled',
                                                        ].includes(
                                                            batch.status,
                                                        ) && (
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                asChild
                                                            >
                                                                <a
                                                                    href={`/finance/payment-batches/${batch.id}/sepa`}
                                                                >
                                                                    Descargar
                                                                    SEPA
                                                                </a>
                                                            </Button>
                                                        )}
                                                    {can.approvePayments &&
                                                        batch.status ===
                                                            'exported' && (
                                                            <Form
                                                                action={`/finance/payment-batches/${batch.id}/execute`}
                                                                method="post"
                                                                onSubmit={(
                                                                    event,
                                                                ) => {
                                                                    if (
                                                                        !window.confirm(
                                                                            '¿Confirmas que el banco ha pagado la remesa completa?',
                                                                        )
                                                                    ) {
                                                                        event.preventDefault();
                                                                    }
                                                                }}
                                                            >
                                                                <input
                                                                    type="hidden"
                                                                    name="paid_on"
                                                                    value={today()}
                                                                />
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                >
                                                                    Confirmar
                                                                    pago
                                                                </Button>
                                                            </Form>
                                                        )}
                                                    {can.manageTreasury &&
                                                        [
                                                            'draft',
                                                            'approved',
                                                        ].includes(
                                                            batch.status,
                                                        ) && (
                                                            <Form
                                                                action={`/finance/payment-batches/${batch.id}/cancel`}
                                                                method="post"
                                                            >
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                >
                                                                    Anular
                                                                </Button>
                                                            </Form>
                                                        )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
            </section>
            <section id="categorias" className="space-y-5">
                <FinancialTaxonomyPanel
                    items={financialTaxonomy}
                    canManage={can.manageAccounting}
                />
                <CategoryAccountsPanel
                    accounts={categoryAccounts}
                    categories={financialCategories}
                    canManage={can.manageAccounting}
                />
                <TaxonomyComparisonPanel
                    comparison={taxonomyComparison}
                    year={year}
                />
            </section>
        </PageShell>
    );
}

function ExportMenu({ year }: { year: number }) {
    const exports = [
        ['cash', 'Movimientos de caja'],
        ['vat', 'Registro de IVA'],
        ['receivables', 'Facturas por cobrar'],
        ['payables', 'Facturas por pagar'],
        ['budget', 'Importes del presupuesto'],
    ];

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline">
                    <Download /> Exportar
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {exports.map(([type, label]) => (
                    <DropdownMenuItem key={type} asChild>
                        <a href={`/finance/export?type=${type}&year=${year}`}>
                            {label}
                        </a>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function PaymentPlanForm({
    item,
    accounts,
}: {
    item: Due;
    accounts: { id: number; name: string; iban: string | null }[];
}) {
    return (
        <details className="relative inline-block text-left">
            <summary className="cursor-pointer text-sm font-medium underline underline-offset-2">
                Preparar pago
            </summary>
            <Form
                action="/finance/payment-batches"
                method="post"
                className="absolute right-0 z-20 mt-2 grid w-64 gap-3 border bg-background p-4 shadow-lg"
            >
                <input
                    type="hidden"
                    name="payables[0]"
                    value={`${item.kind === 'expense' ? 'expense' : 'invoice'}:${item.id}`}
                />
                <Field label="Fecha de pago">
                    <Input
                        name="planned_on"
                        type="date"
                        defaultValue={today()}
                        required
                    />
                </Field>
                <Field label="Cuenta bancaria">
                    <select
                        name="bank_account_id"
                        className={nativeSelectClass}
                    >
                        <option value="">Elegir más tarde</option>
                        {accounts.map((account) => (
                            <option key={account.id} value={account.id}>
                                {account.name}
                                {account.iban ? '' : ' · sin IBAN'}
                            </option>
                        ))}
                    </select>
                </Field>
                <Button size="sm">
                    <WalletCards /> Preparar {money(item.outstanding)}
                </Button>
            </Form>
        </details>
    );
}
function FinancialTaxonomyPanel({
    items,
    canManage,
}: {
    items: FinancialTaxonomyItem[];
    canManage: boolean;
}) {
    return (
        <details className="rounded-lg border">
            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3">
                <div>
                    <div className="font-semibold">Categorías financieras</div>
                    <div className="text-sm text-muted-foreground">
                        {items.filter((item) => item.isActive).length}{' '}
                        categorías activas, comunes al presupuesto, las
                        previsiones y la contabilidad.
                    </div>
                </div>
                <Badge variant="outline">{items.length} categorías</Badge>
            </summary>
            <div className="grid gap-5 border-t p-4 lg:grid-cols-[1fr_1.4fr]">
                <div className="overflow-x-auto rounded-md border">
                    <table className="w-full min-w-[34rem] text-sm">
                        <thead>
                            <tr className="border-b bg-muted/40 text-left text-muted-foreground">
                                <th className="px-3 py-2">Categoría</th>
                                <th className="px-3 py-2">Grupo</th>
                                <th className="px-3 py-2 text-right">Usos</th>
                                <th className="px-3 py-2 text-right">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((item) => (
                                <tr
                                    key={item.id}
                                    className="border-b last:border-0"
                                >
                                    <td
                                        data-label={financeLabel('Categoría')}
                                        className="px-3 py-2"
                                    >
                                        <div className="font-medium">
                                            {item.name}
                                        </div>
                                    </td>
                                    <td
                                        data-label={financeLabel('Grupo')}
                                        className="px-3 py-2"
                                    >
                                        {groupLabels[item.reportingGroup]}
                                    </td>
                                    <td
                                        data-label={financeLabel('Usos')}
                                        className="px-3 py-2 text-right"
                                    >
                                        {item.usageCount}
                                    </td>
                                    <td
                                        data-label={financeLabel('Estado')}
                                        className="px-3 py-2 text-right"
                                    >
                                        {canManage && !item.isSystem ? (
                                            <Form
                                                action={`/finance/categories/${item.id}`}
                                                method="patch"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="name"
                                                    value={item.name}
                                                />
                                                <input
                                                    type="hidden"
                                                    name="is_active"
                                                    value={
                                                        item.isActive
                                                            ? '0'
                                                            : '1'
                                                    }
                                                />
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                >
                                                    {item.isActive
                                                        ? 'Desactivar'
                                                        : 'Activar'}
                                                </Button>
                                            </Form>
                                        ) : (
                                            <Badge
                                                variant={
                                                    item.isActive
                                                        ? 'outline'
                                                        : 'secondary'
                                                }
                                            >
                                                {item.isSystem
                                                    ? 'Del sistema'
                                                    : 'Inactiva'}
                                            </Badge>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {canManage && (
                    <Form
                        action="/finance/categories"
                        method="post"
                        resetOnSuccess
                        className="grid content-start gap-3 sm:grid-cols-2"
                    >
                        <Field label="Nombre">
                            <Input name="name" maxLength={255} required />
                        </Field>
                        <Field label="Grupo">
                            <select
                                name="reporting_group"
                                className={nativeSelectClass}
                            >
                                <option value="revenue">Ingresos</option>
                                <option value="costs">Gastos</option>
                                <option value="cash_in">
                                    Entradas de caja
                                </option>
                                <option value="cash_out">
                                    Salidas de caja
                                </option>
                            </select>
                        </Field>
                        <div className="flex items-end">
                            <Button className="w-full">
                                <Plus /> Crear categoría
                            </Button>
                        </div>
                        <p className="text-xs text-muted-foreground sm:col-span-2">
                            Al desactivar una categoría se conserva todo su
                            histórico.
                        </p>
                    </Form>
                )}
            </div>
        </details>
    );
}
function CategoryAccountsPanel({
    accounts,
    categories,
    canManage,
}: {
    accounts?: CategoryAccount[];
    categories: FinancialCategory[];
    canManage: boolean;
}) {
    const [search, setSearch] = useState('');
    const [categoryId, setCategoryId] = useState('');
    const [saving, setSaving] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const text = search.trim().toLowerCase();
    const visible = (accounts ?? []).filter(
        (account) =>
            (!categoryId ||
                String(account.financial_category_id) === categoryId) &&
            (!text ||
                `${account.code} ${account.name}`.toLowerCase().includes(text)),
    );
    const options = (type: CategoryAccount['type']) =>
        categories.filter(
            (category) =>
                category.reportingGroup ===
                (type === 'income' ? 'revenue' : 'costs'),
        );
    const move = (account: CategoryAccount, value: string) =>
        router.patch(
            `/finance/categories/accounts/${account.id}`,
            { financial_category_id: value },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setSaving(account.id);
                    setError(null);
                },
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onSuccess: () => router.reload({ only: ['categoryAccounts'] }),
                onFinish: () => setSaving(null),
            },
        );

    return (
        <details
            className="rounded-lg border"
            id="reparto-cuentas"
            onToggle={(event) => {
                if (event.currentTarget.open && !accounts) {
                    router.reload({ only: ['categoryAccounts'] });
                }
            }}
        >
            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3">
                <div>
                    <div className="font-semibold">Reparto de cuentas</div>
                    <div className="text-sm text-muted-foreground">
                        Qué cuentas contables suma cada categoría de ingresos y
                        gastos.
                    </div>
                </div>
                <Badge variant="outline">
                    {canManage ? 'Editable' : 'Solo lectura'}
                </Badge>
            </summary>
            <div className="space-y-4 border-t p-4">
                <p className="text-sm text-muted-foreground">
                    Cambiar una cuenta mueve también sus subcuentas y afecta a
                    todos los años. Los asientos no se modifican.
                </p>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Buscar cuenta">
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Código o nombre"
                        />
                    </Field>
                    <Field label="Categoría">
                        <select
                            className={nativeSelectClass}
                            value={categoryId}
                            onChange={(event) =>
                                setCategoryId(event.target.value)
                            }
                        >
                            <option value="">Todas</option>
                            {[...options('income'), ...options('expense')].map(
                                (category) => (
                                    <option
                                        key={category.id}
                                        value={category.id}
                                    >
                                        {category.name}
                                    </option>
                                ),
                            )}
                        </select>
                    </Field>
                </div>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                {!accounts ? (
                    <p className="text-sm text-muted-foreground">
                        Cargando cuentas…
                    </p>
                ) : visible.length === 0 ? (
                    <Empty text="Ninguna cuenta coincide con la búsqueda." />
                ) : (
                    <ul className="max-h-[32rem] divide-y overflow-y-auto rounded-md border">
                        {visible.map((account) => (
                            <li
                                key={account.id}
                                className="grid items-center gap-2 px-3 py-2 text-sm sm:grid-cols-[minmax(0,1fr)_16rem]"
                            >
                                <span>
                                    <strong>{account.code}</strong>{' '}
                                    <span>{account.name}</span>
                                </span>
                                <select
                                    aria-label={`Categoría de la cuenta ${account.code}`}
                                    className={nativeSelectClass}
                                    value={account.financial_category_id ?? ''}
                                    disabled={!canManage || saving !== null}
                                    onChange={(event) =>
                                        move(account, event.target.value)
                                    }
                                >
                                    {account.financial_category_id === null && (
                                        <option value="">Sin categoría</option>
                                    )}
                                    {options(account.type).map((category) => (
                                        <option
                                            key={category.id}
                                            value={category.id}
                                        >
                                            {category.name}
                                        </option>
                                    ))}
                                </select>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </details>
    );
}
function TaxonomyComparisonPanel({
    year,
    comparison,
}: {
    year: number;
    comparison: TaxonomyComparison;
}) {
    return (
        <section className="space-y-4" id="taxonomy-comparison">
            <div>
                <h2 className="font-semibold">
                    Real, presupuesto y previsión por categoría
                </h2>
                <p className="text-sm text-muted-foreground">
                    Los ingresos y gastos salen de la contabilidad. La caja suma
                    los cobros y pagos registrados y los movimientos del banco
                    ya contabilizados; lo pagado con tarjeta cuenta cuando se
                    paga su recibo.
                </p>
            </div>
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full min-w-[64rem] text-sm">
                    <thead>
                        <tr className="border-b bg-muted/40 text-left text-muted-foreground">
                            <th className="px-3 py-2">Categoría</th>
                            <th className="px-3 py-2">Grupo</th>
                            <th className="px-3 py-2 text-right">
                                Presupuesto
                            </th>
                            <th className="px-3 py-2 text-right">Previsión</th>
                            <th className="px-3 py-2 text-right">Real</th>
                            <th className="px-3 py-2 text-right">
                                Real − presupuesto
                            </th>
                            <th className="px-3 py-2 text-right">
                                Real − previsión
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {comparison.rows.map((row) => (
                            <tr key={row.id} className="border-b last:border-0">
                                <td
                                    data-label={financeLabel('Categoría')}
                                    className="px-3 py-2"
                                >
                                    <div className="font-medium">
                                        {row.name}
                                    </div>
                                </td>
                                <td
                                    data-label={financeLabel('Grupo')}
                                    className="px-3 py-2"
                                >
                                    {groupLabels[row.reportingGroup]}
                                </td>
                                <td
                                    data-label={financeLabel('Presupuesto')}
                                    className="px-3 py-2 text-right"
                                >
                                    {money(row.budget)}
                                </td>
                                <td
                                    data-label={financeLabel('Previsión')}
                                    className="px-3 py-2 text-right"
                                >
                                    {money(row.forecast)}
                                </td>
                                <td
                                    data-label={financeLabel('Real')}
                                    className="px-3 py-2 text-right font-semibold"
                                >
                                    <Link
                                        href={row.actualHref}
                                        className="underline underline-offset-2"
                                    >
                                        {money(row.actual)}
                                    </Link>
                                </td>
                                <td
                                    data-label={financeLabel(
                                        'Real − presupuesto',
                                    )}
                                    className={`px-3 py-2 text-right ${taxonomyVarianceIsAdverse(row.reportingGroup, row.budgetVariance) ? 'text-destructive' : ''}`}
                                >
                                    {money(row.budgetVariance)}
                                </td>
                                <td
                                    data-label={financeLabel(
                                        'Real − previsión',
                                    )}
                                    className={`px-3 py-2 text-right ${taxonomyVarianceIsAdverse(row.reportingGroup, row.forecastVariance) ? 'text-destructive' : ''}`}
                                >
                                    {money(row.forecastVariance)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {comparison.selectedCategory && (
                <div id="taxonomy-evidence" className="rounded-lg border">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                        <div>
                            <h3 className="font-semibold">
                                Detalle · {comparison.selectedCategory.name}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Los 200 movimientos más recientes, como máximo,
                                de {year}.
                            </p>
                        </div>
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={`/finance?area=budget&year=${year}#taxonomy-comparison`}
                            >
                                Cerrar detalle
                            </Link>
                        </Button>
                    </div>
                    <div className="max-h-96 overflow-auto">
                        <table className="w-full min-w-[42rem] text-sm">
                            <thead className="sticky top-0 bg-background">
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="px-3 py-2">Fecha</th>
                                    <th className="px-3 py-2">Referencia</th>
                                    <th className="px-3 py-2">Origen</th>
                                    <th className="px-3 py-2 text-right">
                                        Importe
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {comparison.evidence.map((item) => (
                                    <tr key={item.id} className="border-b">
                                        <td
                                            data-label={financeLabel('Fecha')}
                                            className="px-3 py-2"
                                        >
                                            {date(item.date)}
                                        </td>
                                        <td
                                            data-label={financeLabel(
                                                'Referencia',
                                            )}
                                            className="px-3 py-2 font-medium"
                                        >
                                            {item.href ? (
                                                <Link
                                                    href={item.href}
                                                    className="underline underline-offset-2"
                                                >
                                                    {item.reference}
                                                </Link>
                                            ) : (
                                                item.reference
                                            )}
                                        </td>
                                        <td
                                            data-label={financeLabel('Origen')}
                                            className="px-3 py-2"
                                        >
                                            {item.description}
                                        </td>
                                        <td
                                            data-label={financeLabel('Importe')}
                                            className="px-3 py-2 text-right font-medium"
                                        >
                                            {money(item.amount)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {comparison.evidence.length === 0 && (
                            <Empty text="Esta categoría no tiene movimientos de caja este año." />
                        )}
                    </div>
                </div>
            )}
        </section>
    );
}
function BudgetGovernance({
    year,
    period,
    canApprove,
}: {
    year: number;
    period: BudgetPeriod;
    canApprove: boolean;
}) {
    const complete = period.configuredValues === period.requiredValues;

    return (
        <div className="mt-4 border-y py-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span className="font-medium">
                        {period.configuredValues}/{period.requiredValues}{' '}
                        importes rellenados
                    </span>
                    {period.approvedAt && (
                        <span className="ml-2 text-muted-foreground">
                            Última aprobación: {dateTime(period.approvedAt)}
                            {period.approvedBy ? ` · ${period.approvedBy}` : ''}
                        </span>
                    )}
                </div>
                {!complete && period.status === 'draft' && (
                    <Badge variant="outline">
                        {period.requiredValues - period.configuredValues}{' '}
                        importes por rellenar
                    </Badge>
                )}
            </div>
            {period.reopenedAt && period.reopenReason && (
                <p className="mt-2 text-xs text-muted-foreground">
                    Reabierto el {dateTime(period.reopenedAt)} ·{' '}
                    {period.reopenReason}
                </p>
            )}
            {period.versions.length > 0 && (
                <details className="mt-3 border-t pt-3">
                    <summary className="cursor-pointer font-medium">
                        Versiones aprobadas ({period.versions.length})
                    </summary>
                    <div className="mt-2 divide-y border-y">
                        {period.versions.map((version) => (
                            <div
                                key={version.id}
                                className="grid gap-2 py-3 sm:grid-cols-[auto_1fr_auto_auto_auto] sm:items-center"
                            >
                                <Badge variant="outline">
                                    v{version.revision}
                                </Badge>
                                <div className="min-w-0">
                                    <p>
                                        {dateTime(version.approvedAt)}
                                        {version.approvedBy
                                            ? ` · ${version.approvedBy}`
                                            : ''}
                                    </p>
                                    {version.approvalNotes && (
                                        <p className="truncate text-xs text-muted-foreground">
                                            {version.approvalNotes}
                                        </p>
                                    )}
                                </div>
                                <span className="text-muted-foreground">
                                    Resultado {money(version.operatingResult)}
                                </span>
                                <span className="text-muted-foreground">
                                    Caja {money(version.cashNet)}
                                </span>
                                <Button variant="ghost" size="sm" asChild>
                                    <a
                                        href={`/finance/budgets/${year}/versions/${version.id}/export`}
                                    >
                                        <Download /> CSV
                                    </a>
                                </Button>
                            </div>
                        ))}
                    </div>
                </details>
            )}
            {canApprove && period.status === 'draft' && (
                <Form
                    action={`/finance/budgets/${year}/approve`}
                    method="post"
                    className="mt-3 grid gap-3 border-t pt-3 sm:grid-cols-[10rem_1fr_auto]"
                >
                    <Field label={<>Para confirmar, escribe {year}</>}>
                        <Input
                            name="confirmation"
                            placeholder={String(year)}
                            required
                        />
                    </Field>
                    <Field label="Notas de la aprobación">
                        <Input
                            name="approval_notes"
                            placeholder="Hipótesis y alcance aprobados"
                        />
                    </Field>
                    <div className="flex items-end">
                        <Button disabled={!complete}>Aprobar y bloquear</Button>
                    </div>
                </Form>
            )}
            {canApprove && period.status === 'approved' && (
                <Form
                    action={`/finance/budgets/${year}/reopen`}
                    method="post"
                    className="mt-3 grid gap-3 border-t pt-3 sm:grid-cols-[1fr_auto]"
                >
                    <Field label="Motivo de la reapertura">
                        <Input
                            name="reopen_reason"
                            minLength={5}
                            placeholder="Explica por qué debe cambiar el presupuesto aprobado"
                            required
                        />
                    </Field>
                    <div className="flex items-end">
                        <Button variant="outline">Reabrir presupuesto</Button>
                    </div>
                </Form>
            )}
        </div>
    );
}
function BudgetForm({
    year,
    budgets,
    performance,
    cashFlow,
    alertSettings,
    alertCount,
    financialCategories,
}: {
    year: number;
    budgets: Budget[];
    performance: Performance[];
    cashFlow: Flow[];
    alertSettings: {
        operatingVariancePercent: number;
        cashVariancePercent: number;
        liquidityBufferAmount: number;
        customerConcentrationPercent: number;
    };
    alertCount: number;
    financialCategories: FinancialCategory[];
}) {
    const [reportingGroup, setReportingGroup] =
        useState<FinancialCategory['reportingGroup']>('revenue');
    const categories = financialCategories.filter(
        (category) => category.reportingGroup === reportingGroup,
    );

    return (
        <div className="mt-4 space-y-3 border-y py-3">
            <Form
                action="/finance/budgets"
                method="post"
                className="grid gap-3 sm:grid-cols-5"
            >
                <input type="hidden" name="year" value={year} />
                <Field label="Mes">
                    <select
                        name="month"
                        className={nativeSelectClass}
                        defaultValue={new Date().getMonth() + 1}
                    >
                        {Array.from(
                            { length: 12 },
                            (_, index) => index + 1,
                        ).map((month) => (
                            <option key={month} value={month}>
                                {monthLabel(month)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Grupo">
                    <select
                        name="category"
                        className={nativeSelectClass}
                        value={reportingGroup}
                        onChange={(event) =>
                            setReportingGroup(
                                event.target
                                    .value as FinancialCategory['reportingGroup'],
                            )
                        }
                    >
                        <option value="revenue">Ingresos</option>
                        <option value="costs">Gastos</option>
                        <option value="cash_in">Entradas de caja</option>
                        <option value="cash_out">Salidas de caja</option>
                    </select>
                </Field>
                <Field label="Categoría">
                    <select
                        key={reportingGroup}
                        name="financial_category_id"
                        className={nativeSelectClass}
                        defaultValue={categories[0]?.id}
                        required
                    >
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Importe">
                    <Input
                        name="amount"
                        type="number"
                        min="0"
                        step="0.01"
                        required
                    />
                </Field>
                <div className="flex items-end">
                    <Button className="w-full">
                        <Target /> Guardar
                    </Button>
                </div>
            </Form>
            <Form
                action="/finance/budgets/copy"
                method="post"
                className="grid gap-3 border-t pt-3 sm:grid-cols-[1fr_1fr_auto]"
            >
                <input type="hidden" name="source_year" value={year - 1} />
                <input type="hidden" name="target_year" value={year} />
                <Field label={<>Ajuste en % sobre {year - 1}</>}>
                    <Input
                        name="adjustment_percent"
                        type="number"
                        min="-100"
                        max="1000"
                        step="0.1"
                        defaultValue="0"
                        required
                    />
                </Field>
                <label className="flex items-end gap-2 pb-2 text-sm">
                    <input type="checkbox" name="overwrite" value="1" />
                    Sustituir los importes que ya existan
                </label>
                <div className="flex items-end">
                    <Button variant="outline">Copiar el año anterior</Button>
                </div>
            </Form>
            <Form
                action="/finance/budgets/import"
                method="post"
                encType="multipart/form-data"
                className="grid gap-3 border-t pt-3 sm:grid-cols-[1fr_1fr_auto]"
            >
                <input type="hidden" name="year" value={year} />
                <Field label="Presupuesto en CSV">
                    <Input
                        name="budget_file"
                        type="file"
                        accept=".csv,text/csv"
                        required
                    />
                </Field>
                <label className="flex items-end gap-2 pb-2 text-sm">
                    <input type="checkbox" name="overwrite" value="1" />
                    Sustituir los importes que ya existan
                </label>
                <div className="flex flex-wrap items-end gap-2">
                    <Button variant="outline" asChild>
                        <a
                            href={`/finance/export?type=budget_template&year=${year}`}
                        >
                            <Download /> Plantilla
                        </a>
                    </Button>
                    <Button>Importar CSV</Button>
                </div>
            </Form>
            <Form
                action="/finance/alert-settings"
                method="patch"
                className="grid gap-3 border-t pt-3 sm:grid-cols-2 xl:grid-cols-5"
            >
                <Field label="Avisar si el resultado se desvía más de (%)">
                    <Input
                        name="operating_variance_alert_percent"
                        type="number"
                        min="0.1"
                        max="1000"
                        step="0.1"
                        defaultValue={alertSettings.operatingVariancePercent}
                        required
                    />
                </Field>
                <Field label="Avisar si la caja se desvía más de (%)">
                    <Input
                        name="cash_variance_alert_percent"
                        type="number"
                        min="0.1"
                        max="1000"
                        step="0.1"
                        defaultValue={alertSettings.cashVariancePercent}
                        required
                    />
                </Field>
                <Field label="Colchón mínimo de liquidez">
                    <Input
                        name="liquidity_buffer_amount"
                        type="number"
                        min="0"
                        step="0.01"
                        defaultValue={alertSettings.liquidityBufferAmount}
                        required
                    />
                </Field>
                <Field label="Avisar si un cliente concentra más de (%)">
                    <Input
                        name="customer_concentration_alert_percent"
                        type="number"
                        min="1"
                        max="100"
                        step="0.1"
                        defaultValue={
                            alertSettings.customerConcentrationPercent
                        }
                        required
                    />
                </Field>
                <div className="flex items-end">
                    <Button variant="outline" className="w-full">
                        Guardar avisos
                    </Button>
                </div>
            </Form>
            <details className="border-t pt-3 text-sm" open={alertCount > 0}>
                <summary className="cursor-pointer font-medium">
                    Desviación mes a mes · {budgets.length} importes rellenados
                </summary>
                <div className="mt-3 overflow-x-auto">
                    <table className="w-full min-w-[42rem] text-xs">
                        <thead>
                            <tr className="border-b text-left text-muted-foreground">
                                <th className="py-2">Mes</th>
                                <th className="text-right">
                                    Resultado previsto
                                </th>
                                <th className="text-right">Resultado real</th>
                                <th className="text-right">Desviación</th>
                                <th className="text-right">Caja prevista</th>
                                <th className="text-right">Caja real</th>
                                <th className="text-right">Desviación</th>
                            </tr>
                        </thead>
                        <tbody>
                            {performance.map((month, index) => (
                                <tr
                                    key={month.month}
                                    id={`budget-month-${index + 1}`}
                                    className="border-b last:border-0"
                                >
                                    <td
                                        data-label={financeLabel('Mes')}
                                        className="py-2 font-medium"
                                    >
                                        {month.month}
                                    </td>
                                    <td
                                        data-label={financeLabel(
                                            'Resultado previsto',
                                        )}
                                        className="text-right"
                                    >
                                        {money(month.budgetResult)}
                                    </td>
                                    <td
                                        data-label={financeLabel(
                                            'Resultado real',
                                        )}
                                        className="text-right"
                                    >
                                        {money(month.result)}
                                    </td>
                                    <td
                                        data-label={financeLabel('Desviación')}
                                        className="text-right"
                                    >
                                        {money(
                                            month.result - month.budgetResult,
                                        )}
                                    </td>
                                    <td
                                        data-label={financeLabel(
                                            'Caja prevista',
                                        )}
                                        className="text-right"
                                    >
                                        {money(cashFlow[index].budgetNet)}
                                    </td>
                                    <td
                                        data-label={financeLabel('Caja real')}
                                        className="text-right"
                                    >
                                        {money(cashFlow[index].net)}
                                    </td>
                                    <td
                                        data-label={financeLabel('Desviación')}
                                        className="text-right"
                                    >
                                        {money(
                                            cashFlow[index].net -
                                                cashFlow[index].budgetNet,
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
            {budgets.length > 0 && (
                <details className="border-t pt-3 text-sm">
                    <summary className="cursor-pointer font-medium">
                        Ver o quitar importes rellenados
                    </summary>
                    <div className="mt-3 grid gap-2 sm:grid-cols-2">
                        {budgets.map((budget) => (
                            <div
                                key={budget.id}
                                className="flex items-center justify-between gap-3 border-b py-2"
                            >
                                <span>
                                    {monthLabel(budget.month)} ·{' '}
                                    {groupLabels[budget.category]} ·{' '}
                                    {money(Number(budget.amount))}
                                </span>
                                <Form
                                    action={`/finance/budgets/${budget.id}`}
                                    method="delete"
                                >
                                    <Button size="sm" variant="ghost">
                                        Quitar
                                    </Button>
                                </Form>
                            </div>
                        ))}
                    </div>
                </details>
            )}
        </div>
    );
}
function Field({
    label,
    children,
}: {
    label: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <label className="grid gap-1.5 text-sm">
            <Label>{label}</Label>
            {children}
        </label>
    );
}
function Total({
    label,
    value,
    strong = false,
}: {
    label: React.ReactNode;
    value: number;
    strong?: boolean;
}) {
    return (
        <div
            className={`flex justify-between gap-3 border-b py-3 last:border-0 ${strong ? 'font-semibold' : ''}`}
        >
            <span>{label}</span>
            <span>{money(value)}</span>
        </div>
    );
}
function taxonomyVarianceIsAdverse(
    group: FinancialCategory['reportingGroup'],
    variance: number,
) {
    return ['revenue', 'cash_in'].includes(group) ? variance < 0 : variance > 0;
}
function Empty({ text }: { text: string }) {
    return (
        <div className="py-10 text-center text-sm text-muted-foreground">
            {text}
        </div>
    );
}
const money = (v: number, currency = 'EUR') =>
    new Intl.NumberFormat(document.documentElement.lang, {
        style: 'currency',
        currency,
    }).format(v);
const monthLabel = (month: number) =>
    new Intl.DateTimeFormat(document.documentElement.lang, {
        month: 'short',
    }).format(new Date(2024, month - 1, 1));
const nativeSelectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
const today = () => new Date().toISOString().slice(0, 10);
const date = (v: string) =>
    new Intl.DateTimeFormat(document.documentElement.lang, {
        dateStyle: 'medium',
    }).format(new Date(`${v.slice(0, 10)}T12:00:00`));
const dateTime = (v: string) =>
    new Intl.DateTimeFormat(document.documentElement.lang, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(v));
