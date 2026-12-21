import '@/../css/finance-mobile.css';
import '@/../css/finance.css';
import { Head, Link } from '@inertiajs/react';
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
    promise_breached?: boolean;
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
    in: number;
    out: number;
    net: number;
    forecastIn: number;
    forecastOut: number;
    budgetIn: number;
    budgetOut: number;
    budgetNet: number;
};
type Performance = {
    month: string;
    revenue: number;
    costs: number;
    result: number;
    budgetRevenue: number;
    budgetCosts: number;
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
        revenue: number;
        costs: number;
        result: number;
        actualResult: number;
        variance: number;
        cashIn: number;
        cashOut: number;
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
        revenue: number;
        costs: number;
        result: number;
        revenueChange: number | null;
        resultChange: number | null;
    };
    paymentBatches: PaymentBatch[];
    bankAccounts: { id: number; name: string; iban: string | null }[];
    financeUsers: FinanceUser[];
    financialCategories: FinancialCategory[];
    financialTaxonomy: FinancialTaxonomyItem[];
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
                    title={`Avisos financieros · ${activeBudgetAlerts} abiertos`}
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
                    <div>
                        <div className="mb-3 flex items-center justify-between gap-3">
                            <div className="flex items-center gap-2">
                                <Target className="size-4 text-muted-foreground" />
                                <h2 className="font-semibold">
                                    Budget and comparison
                                </h2>
                            </div>
                            <Badge
                                variant={
                                    budgetPeriod.status === 'approved'
                                        ? 'default'
                                        : 'outline'
                                }
                            >
                                {budgetPeriod.status}
                                {budgetPeriod.currentRevision > 0 &&
                                    ` · R${budgetPeriod.currentRevision}`}
                            </Badge>
                        </div>
                        <div className="grid grid-cols-2 border-y text-sm">
                            <Total
                                label="Budget result"
                                value={budgetSummary.result}
                            />
                            <Total
                                label="Actual result"
                                value={budgetSummary.actualResult}
                            />
                            <Total
                                label="Budget variance"
                                value={budgetSummary.variance}
                                strong
                            />
                            <Total
                                label={`${comparison.previousYear} result`}
                                value={comparison.result}
                            />
                            <Total
                                label="Budget cash net"
                                value={budgetSummary.cashNet}
                            />
                            <Total
                                label="Actual cash net"
                                value={budgetSummary.actualCashNet}
                            />
                            <Total
                                label="Cash budget variance"
                                value={budgetSummary.cashVariance}
                                strong
                            />
                        </div>
                        <p className="mt-3 text-sm text-muted-foreground">
                            Revenue vs prior year:{' '}
                            {comparison.revenueChange === null
                                ? 'no baseline'
                                : `${comparison.revenueChange}%`}
                            {' · '}Result change:{' '}
                            {comparison.resultChange === null
                                ? 'no baseline'
                                : `${comparison.resultChange}%`}
                        </p>
                        <BudgetGovernance
                            year={year}
                            period={budgetPeriod}
                            canApprove={can.approveBudgets}
                        />
                        {budgetPeriod.status === 'approved' && (
                            <p className="mt-3 text-sm font-medium text-muted-foreground">
                                This annual budget is locked. Reopen it before
                                changing values.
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
        ['cash', 'Cash movements'],
        ['vat', 'VAT register'],
        ['receivables', 'Accounts receivable'],
        ['payables', 'Accounts payable'],
        ['budget', 'Budget values'],
    ];

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline">
                    <Download /> Export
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
                Plan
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
                <Field label="Payment date">
                    <Input
                        name="planned_on"
                        type="date"
                        defaultValue={today()}
                        required
                    />
                </Field>
                <Field label="Bank account">
                    <select
                        name="bank_account_id"
                        className={nativeSelectClass}
                    >
                        <option value="">Select later</option>
                        {accounts.map((account) => (
                            <option key={account.id} value={account.id}>
                                {account.name}
                                {account.iban ? '' : ' · no IBAN'}
                            </option>
                        ))}
                    </select>
                </Field>
                <Button size="sm">
                    <WalletCards /> Prepare {money(item.outstanding)}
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
                    <div className="font-semibold">Financial taxonomy</div>
                    <div className="text-sm text-muted-foreground">
                        {items.filter((item) => item.isActive).length} active
                        categories shared by budget, forecast and accounting.
                    </div>
                </div>
                <Badge variant="outline">{items.length} categories</Badge>
            </summary>
            <div className="grid gap-5 border-t p-4 lg:grid-cols-[1fr_1.4fr]">
                <div className="overflow-x-auto rounded-md border">
                    <table className="w-full min-w-[34rem] text-sm">
                        <thead>
                            <tr className="border-b bg-muted/40 text-left text-muted-foreground">
                                <th className="px-3 py-2">Category</th>
                                <th className="px-3 py-2">Group</th>
                                <th className="px-3 py-2 text-right">Usage</th>
                                <th className="px-3 py-2 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((item) => (
                                <tr
                                    key={item.id}
                                    className="border-b last:border-0"
                                >
                                    <td
                                        data-label={financeLabel('Category')}
                                        className="px-3 py-2"
                                    >
                                        <div className="font-medium">
                                            {item.name}
                                        </div>
                                        <div className="font-mono text-xs text-muted-foreground">
                                            {item.code}
                                        </div>
                                    </td>
                                    <td
                                        data-label={financeLabel('Group')}
                                        className="px-3 py-2 capitalize"
                                    >
                                        {item.reportingGroup.replace('_', ' ')}
                                    </td>
                                    <td
                                        data-label={financeLabel('Usage')}
                                        className="px-3 py-2 text-right"
                                    >
                                        {item.usageCount}
                                    </td>
                                    <td
                                        data-label={financeLabel('Status')}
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
                                                        ? 'Deactivate'
                                                        : 'Activate'}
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
                                                    ? 'System'
                                                    : 'Inactive'}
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
                        <Field label="Name">
                            <Input name="name" maxLength={255} required />
                        </Field>
                        <Field label="Stable code">
                            <Input
                                name="code"
                                pattern="[a-z][a-z0-9_]{2,59}"
                                placeholder="vehicle_fleet_costs"
                                maxLength={60}
                                required
                            />
                        </Field>
                        <Field label="Reporting group">
                            <select
                                name="reporting_group"
                                className={nativeSelectClass}
                            >
                                <option value="revenue">Revenue</option>
                                <option value="costs">Costs</option>
                                <option value="cash_in">Cash in</option>
                                <option value="cash_out">Cash out</option>
                            </select>
                        </Field>
                        <div className="flex items-end">
                            <Button className="w-full">
                                <Plus /> Create category
                            </Button>
                        </div>
                        <p className="text-xs text-muted-foreground sm:col-span-2">
                            Codes are immutable. Deactivation preserves all
                            historical links.
                        </p>
                    </Form>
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
                    Actual vs budget vs forecast by taxonomy
                </h2>
                <p className="text-sm text-muted-foreground">
                    Accounting actuals and cash movements use the same stable
                    categories as financial planning.
                </p>
            </div>
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full min-w-[64rem] text-sm">
                    <thead>
                        <tr className="border-b bg-muted/40 text-left text-muted-foreground">
                            <th className="px-3 py-2">Category</th>
                            <th className="px-3 py-2">Group</th>
                            <th className="px-3 py-2 text-right">Budget</th>
                            <th className="px-3 py-2 text-right">Forecast</th>
                            <th className="px-3 py-2 text-right">Actual</th>
                            <th className="px-3 py-2 text-right">
                                Actual − budget
                            </th>
                            <th className="px-3 py-2 text-right">
                                Actual − forecast
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {comparison.rows.map((row) => (
                            <tr key={row.id} className="border-b last:border-0">
                                <td
                                    data-label={financeLabel('Category')}
                                    className="px-3 py-2"
                                >
                                    <div className="font-medium">
                                        {row.name}
                                    </div>
                                    <div className="font-mono text-xs text-muted-foreground">
                                        {row.code}
                                    </div>
                                </td>
                                <td
                                    data-label={financeLabel('Group')}
                                    className="px-3 py-2 capitalize"
                                >
                                    {row.reportingGroup.replace('_', ' ')}
                                </td>
                                <td
                                    data-label={financeLabel('Budget')}
                                    className="px-3 py-2 text-right"
                                >
                                    {money(row.budget)}
                                </td>
                                <td
                                    data-label={financeLabel('Forecast')}
                                    className="px-3 py-2 text-right"
                                >
                                    {money(row.forecast)}
                                </td>
                                <td
                                    data-label={financeLabel('Actual')}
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
                                    data-label={financeLabel('Actual − budget')}
                                    className={`px-3 py-2 text-right ${taxonomyVarianceIsAdverse(row.reportingGroup, row.budgetVariance) ? 'text-destructive' : ''}`}
                                >
                                    {money(row.budgetVariance)}
                                </td>
                                <td
                                    data-label={financeLabel(
                                        'Actual − forecast',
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
                                Source evidence ·{' '}
                                {comparison.selectedCategory.name}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Up to 200 most recent movements for {year}.
                            </p>
                        </div>
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={`/finance?area=budget&year=${year}#taxonomy-comparison`}
                            >
                                Clear evidence
                            </Link>
                        </Button>
                    </div>
                    <div className="max-h-96 overflow-auto">
                        <table className="w-full min-w-[42rem] text-sm">
                            <thead className="sticky top-0 bg-background">
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="px-3 py-2">Date</th>
                                    <th className="px-3 py-2">Reference</th>
                                    <th className="px-3 py-2">Origin</th>
                                    <th className="px-3 py-2 text-right">
                                        Amount
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {comparison.evidence.map((item) => (
                                    <tr key={item.id} className="border-b">
                                        <td
                                            data-label={financeLabel('Date')}
                                            className="px-3 py-2"
                                        >
                                            {date(item.date)}
                                        </td>
                                        <td
                                            data-label={financeLabel(
                                                'Reference',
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
                                            data-label={financeLabel('Origin')}
                                            className="px-3 py-2"
                                        >
                                            {item.description}
                                        </td>
                                        <td
                                            data-label={financeLabel('Amount')}
                                            className="px-3 py-2 text-right font-medium"
                                        >
                                            {money(item.amount)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {comparison.evidence.length === 0 && (
                            <Empty text="No direct cash evidence for this category. Open the accounting drill-down for posted entries." />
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
                        configured values
                    </span>
                    {period.approvedAt && (
                        <span className="ml-2 text-muted-foreground">
                            Last approved {dateTime(period.approvedAt)}
                            {period.approvedBy
                                ? ` by ${period.approvedBy}`
                                : ''}
                        </span>
                    )}
                </div>
                {!complete && period.status === 'draft' && (
                    <Badge variant="outline">
                        {period.requiredValues - period.configuredValues}{' '}
                        missing
                    </Badge>
                )}
            </div>
            {period.reopenedAt && period.reopenReason && (
                <p className="mt-2 text-xs text-muted-foreground">
                    Reopened {dateTime(period.reopenedAt)} ·{' '}
                    {period.reopenReason}
                </p>
            )}
            {period.versions.length > 0 && (
                <details className="mt-3 border-t pt-3">
                    <summary className="cursor-pointer font-medium">
                        Approved revisions ({period.versions.length})
                    </summary>
                    <div className="mt-2 divide-y border-y">
                        {period.versions.map((version) => (
                            <div
                                key={version.id}
                                className="grid gap-2 py-3 sm:grid-cols-[auto_1fr_auto_auto_auto] sm:items-center"
                            >
                                <Badge variant="outline">
                                    R{version.revision}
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
                                    Result {money(version.operatingResult)}
                                </span>
                                <span className="text-muted-foreground">
                                    Cash {money(version.cashNet)}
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
                    <Field label={`Confirm ${year}`}>
                        <Input
                            name="confirmation"
                            placeholder={String(year)}
                            required
                        />
                    </Field>
                    <Field label="Approval notes">
                        <Input
                            name="approval_notes"
                            placeholder="Approved assumptions and scope"
                        />
                    </Field>
                    <div className="flex items-end">
                        <Button disabled={!complete}>Approve and lock</Button>
                    </div>
                </Form>
            )}
            {canApprove && period.status === 'approved' && (
                <Form
                    action={`/finance/budgets/${year}/reopen`}
                    method="post"
                    className="mt-3 grid gap-3 border-t pt-3 sm:grid-cols-[1fr_auto]"
                >
                    <Field label="Reason for reopening">
                        <Input
                            name="reopen_reason"
                            minLength={5}
                            placeholder="Explain why the approved budget must change"
                            required
                        />
                    </Field>
                    <div className="flex items-end">
                        <Button variant="outline">Reopen budget</Button>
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
                <Field label="Month">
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
                <Field label="Category">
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
                        <option value="revenue">Revenue</option>
                        <option value="costs">Costs</option>
                        <option value="cash_in">Cash in</option>
                        <option value="cash_out">Cash out</option>
                    </select>
                </Field>
                <Field label="Financial category">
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
                <Field label="Amount">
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
                        <Target /> Save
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
                <Field label={`Adjustment from ${year - 1}`}>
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
                    Overwrite existing values
                </label>
                <div className="flex items-end">
                    <Button variant="outline">Copy previous year</Button>
                </div>
            </Form>
            <Form
                action="/finance/budgets/import"
                method="post"
                encType="multipart/form-data"
                className="grid gap-3 border-t pt-3 sm:grid-cols-[1fr_1fr_auto]"
            >
                <input type="hidden" name="year" value={year} />
                <Field label="Budget CSV">
                    <Input
                        name="budget_file"
                        type="file"
                        accept=".csv,text/csv"
                        required
                    />
                </Field>
                <label className="flex items-end gap-2 pb-2 text-sm">
                    <input type="checkbox" name="overwrite" value="1" />
                    Overwrite existing values
                </label>
                <div className="flex flex-wrap items-end gap-2">
                    <Button variant="outline" asChild>
                        <a
                            href={`/finance/export?type=budget_template&year=${year}`}
                        >
                            <Download /> Template
                        </a>
                    </Button>
                    <Button>Import CSV</Button>
                </div>
            </Form>
            <Form
                action="/finance/alert-settings"
                method="patch"
                className="grid gap-3 border-t pt-3 sm:grid-cols-2 xl:grid-cols-5"
            >
                <Field label="Operating variance alert (%)">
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
                <Field label="Cash variance alert (%)">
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
                <Field label="Minimum liquidity buffer">
                    <Input
                        name="liquidity_buffer_amount"
                        type="number"
                        min="0"
                        step="0.01"
                        defaultValue={alertSettings.liquidityBufferAmount}
                        required
                    />
                </Field>
                <Field label="Customer concentration alert (%)">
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
                        Save alerts
                    </Button>
                </div>
            </Form>
            <details className="border-t pt-3 text-sm" open={alertCount > 0}>
                <summary className="cursor-pointer font-medium">
                    Monthly variance matrix · {budgets.length} configured values
                </summary>
                <div className="mt-3 overflow-x-auto">
                    <table className="w-full min-w-[42rem] text-xs">
                        <thead>
                            <tr className="border-b text-left text-muted-foreground">
                                <th className="py-2">Month</th>
                                <th className="text-right">Budget result</th>
                                <th className="text-right">Actual result</th>
                                <th className="text-right">Variance</th>
                                <th className="text-right">Budget cash</th>
                                <th className="text-right">Actual cash</th>
                                <th className="text-right">Variance</th>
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
                                        data-label={financeLabel('Month')}
                                        className="py-2 font-medium"
                                    >
                                        {month.month}
                                    </td>
                                    <td
                                        data-label={financeLabel(
                                            'Budget result',
                                        )}
                                        className="text-right"
                                    >
                                        {money(month.budgetResult)}
                                    </td>
                                    <td
                                        data-label={financeLabel(
                                            'Actual result',
                                        )}
                                        className="text-right"
                                    >
                                        {money(month.result)}
                                    </td>
                                    <td
                                        data-label={financeLabel('Variance')}
                                        className="text-right"
                                    >
                                        {money(
                                            month.result - month.budgetResult,
                                        )}
                                    </td>
                                    <td
                                        data-label={financeLabel('Budget cash')}
                                        className="text-right"
                                    >
                                        {money(cashFlow[index].budgetNet)}
                                    </td>
                                    <td
                                        data-label={financeLabel('Actual cash')}
                                        className="text-right"
                                    >
                                        {money(cashFlow[index].net)}
                                    </td>
                                    <td
                                        data-label={financeLabel('Variance')}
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
                        Manage configured values
                    </summary>
                    <div className="mt-3 grid gap-2 sm:grid-cols-2">
                        {budgets.map((budget) => (
                            <div
                                key={budget.id}
                                className="flex items-center justify-between gap-3 border-b py-2"
                            >
                                <span>
                                    {monthLabel(budget.month)} ·{' '}
                                    {budget.category.replace('_', ' ')} ·{' '}
                                    {money(Number(budget.amount))}
                                </span>
                                <Form
                                    action={`/finance/budgets/${budget.id}`}
                                    method="delete"
                                >
                                    <Button size="sm" variant="ghost">
                                        Remove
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
    label: string;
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
    label: string;
    value: number;
    strong?: boolean;
}) {
    return (
        <div
            className={`flex justify-between border-b py-3 last:border-0 ${strong ? 'font-semibold' : ''}`}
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
