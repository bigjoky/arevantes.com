import '@/../css/finance-mobile.css';
import '@/../css/finance.css';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Landmark,
    Wallet,
    ArrowDownLeft,
    ArrowUpRight,
    CalendarClock,
    TrendingUp,
    Plus,
} from 'lucide-react';
import { useState } from 'react';
import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    Line,
    ComposedChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
    Legend,
} from 'recharts';
import {
    Panel,
    Empty,
    QueryFilters,
    Pagination,
    InvoiceTable,
    money,
    date,
} from '@/components/billing/workspace';
import type { Filters, Invoice, Page } from '@/components/billing/workspace';
import { financeLabel } from '@/components/finance/labels';
import Form from '@/components/finance/protected-form';
import { PageShell, PageHeader } from '@/components/page-shell';
import Dialog from '@/components/projects/protected-dialog';
import { Button } from '@/components/ui/button';
import {
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { financeView } from '@/lib/finance/navigation';
export type Account = {
    id: number;
    name: string;
    bank_name: string | null;
    iban_masked: string | null;
    currency: string;
    balance: string;
    pending: string;
    pending_count?: number;
    updated_on: string | null;
    is_active: boolean;
    available: null;
    href: string;
    opening_proposal?: {
        amount: string;
        current: string;
        statement_from: string;
        import_id: number;
    } | null;
};
const shortMonth = (value: string) =>
    new Intl.DateTimeFormat('es-ES', {
        month: 'short',
        year: '2-digit',
    }).format(new Date(`${value.slice(0, 7)}-01T12:00:00`));
const longMonth = (value: string) =>
    new Intl.DateTimeFormat('es-ES', { month: 'long', year: 'numeric' }).format(
        new Date(`${value.slice(0, 7)}-01T12:00:00`),
    );
const shortDay = (value: string) =>
    new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'short' }).format(
        new Date(`${value}T12:00:00`),
    );
type Movement = {
    id: number;
    source: string;
    date: string;
    value_on: string | null;
    description: string;
    reference: string | null;
    amount: string;
    account: string;
    status: string;
    href: string;
};
type Day = { date: string; in: string; out: string; closing: string };
type Manual = {
    id: number;
    description: string;
    direction: string;
    amount: string;
    due_on: string;
    probability: number;
    recurrence: string | null;
    status: string;
    actual_amount?: string | null;
    settled_on?: string | null;
    financial_category: { name: string } | null;
};
type FiscalObligationStatus = {
    obligation_id: number;
    model: string;
    period: string;
    fiscal_year: number;
    applicability: 'pending_census' | 'applicable' | 'not_applicable';
    declaration: {
        state: string;
        tax_return_id: number | null;
        outstanding: string | null;
    };
    forecast: {
        id: number;
        amount: string;
        due_on: string | null;
        status: string;
        direction: string;
    } | null;
    cash_candidate: {
        direction: 'out';
        amount: string;
        date: string;
        deadline_id: number;
        source_url: string;
    } | null;
    cash_blockers: string[];
    warnings: string[];
};
type Props = {
    fiscalPlanning: {
        scope: number;
        rows: {
            id: number;
            period: string;
            status: string;
            result: string;
            resultOption: string | null;
            paid: string;
            cashKind: 'payment' | 'refund' | null;
            outstanding: string | null;
            href: string;
            /** Additive contract; its presentation waits for the provided design. */
            obligation: FiscalObligationStatus | null;
        }[];
        replacedForecasts: number;
        fiscalEvents: number;
    } | null;
    historicalAsOf: string | null;
    balanceReviewRequired: number;
    cashCategories: {
        name: string;
        movements: number;
        in: string;
        out: string;
    }[];
    forecastPeriods: {
        period: string;
        in: string;
        out: string;
        closing: string | null;
    }[];
    operationKey: string;
    filters: Filters & {
        area?: string;
        tab?: string;
        month?: string;
        months?: string;
        horizon?: string;
        scenario?: string;
        source?: string;
    };
    metrics: Record<string, string | null>;
    accounts: Account[];
    allAccounts: Account[];
    totals: { in: string; out: string; net: string };
    movements: Page<Movement>;
    series: { month: string; in: string; out: string; net: string }[];
    receipts: Invoice[];
    payments: Invoice[];
    due: Page<Invoice>;
    forecast: {
        closing30: string | null;
        closing90: string | null;
        available: boolean;
        openingBalance: string;
        closing: string | null;
        horizon: number;
        incoming: string;
        outgoing: string;
        lowestBalance: string;
        lowestBalanceOn: string;
        days: Day[];
        scenario: string;
        undated?: { count: number; in: string; out: string };
    };
    manualForecasts: Page<Manual>;
    forecastAccuracy: {
        settledCount: number;
        plannedTotal: number;
        actualTotal: number;
        amountVariance: number;
        meanAbsolutePercentageError: number | null;
        averageDaysVariance: number | null;
    } | null;
    categories: { id: number; name: string; reporting_group: string }[];
    capabilities: {
        manage: boolean;
        historicalBalances: boolean;
        availableBalance: boolean;
        multiCompany: boolean;
        manualMovement: boolean;
    };
};
function daysOff(value: number | null) {
    if (value === null) {
        return '—';
    }

    const days = Math.abs(value).toLocaleString(document.documentElement.lang);

    return value === 0
        ? 'En la fecha prevista'
        : value > 0
          ? `${days} días más tarde`
          : `${days} días antes`;
}
function ForecastAccuracy({
    data,
}: {
    data: NonNullable<Props['forecastAccuracy']>;
}) {
    return (
        <Panel title="Acierto de las previsiones del ejercicio">
            {data.settledCount === 0 ? (
                <p>
                    Aún no hay previsiones liquidadas en este ejercicio. Al
                    liquidarlas con el importe y la fecha reales verás aquí
                    cuánto se acercaron.
                </p>
            ) : (
                <div className="finance-table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Liquidadas</th>
                                <th>Previsto</th>
                                <th>Real</th>
                                <th>Diferencia</th>
                                <th>Error medio</th>
                                <th>Desfase medio</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td data-label={financeLabel('Liquidadas')}>
                                    {data.settledCount}
                                </td>
                                <td data-label={financeLabel('Previsto')}>
                                    {money(data.plannedTotal)}
                                </td>
                                <td data-label={financeLabel('Real')}>
                                    {money(data.actualTotal)}
                                </td>
                                <td data-label={financeLabel('Diferencia')}>
                                    {money(data.amountVariance)}
                                </td>
                                <td data-label={financeLabel('Error medio')}>
                                    {data.meanAbsolutePercentageError === null
                                        ? '—'
                                        : `${data.meanAbsolutePercentageError} %`}
                                </td>
                                <td data-label={financeLabel('Desfase medio')}>
                                    {daysOff(data.averageDaysVariance)}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            )}
        </Panel>
    );
}
function SettleForecastDialog({ item }: { item: Manual }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm">Liquidar</Button>
            </DialogTrigger>
            <DialogContent className="finance-mobile-dialog sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Liquidar previsión</DialogTitle>
                </DialogHeader>
                <p>
                    <strong>{item.description}</strong>
                    <br />
                    {`${money(item.amount)} · ${date(item.due_on)}`}
                </p>
                <p>
                    Indica lo que ocurrió realmente para medir el acierto de las
                    previsiones.
                </p>
                <Form
                    action={`/finance/forecast-items/${item.id}`}
                    method="patch"
                    className="finance-form"
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="status"
                                value="settled"
                            />
                            <label>
                                Importe real
                                <Input
                                    name="actual_amount"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    defaultValue={item.amount}
                                    required
                                />
                            </label>
                            <label>
                                Fecha real
                                <Input
                                    name="settled_on"
                                    type="date"
                                    max={new Date().toISOString().slice(0, 10)}
                                    defaultValue={new Date()
                                        .toISOString()
                                        .slice(0, 10)}
                                    required
                                />
                            </label>
                            <label>
                                Nota
                                <Input
                                    name="settlement_notes"
                                    maxLength={1000}
                                    placeholder="Referencia o explicación"
                                />
                            </label>
                            {Object.entries(errors).map(([key, error]) => (
                                <p role="alert" key={key}>
                                    {error}
                                </p>
                            ))}
                            <Button disabled={processing}>Liquidar</Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
export function FinanceAccounts({ accounts }: { accounts: Account[] }) {
    return (
        <div className="finance-accounts">
            {accounts.length ? (
                accounts.map((a) => (
                    <Link
                        key={a.id}
                        href={a.href}
                        className="finance-bank-card"
                    >
                        <Landmark aria-hidden />
                        <strong>{a.bank_name || a.name}</strong>
                        <span>{a.name}</span>
                        <span>{a.iban_masked || 'Sin IBAN registrado'}</span>
                        <b>
                            {new Intl.NumberFormat('es-ES', {
                                style: 'currency',
                                currency: a.currency,
                            }).format(Number(a.balance))}
                        </b>
                        <small>
                            {a.updated_on
                                ? `Saldo al ${date(a.updated_on)}`
                                : 'Sin movimientos'}
                        </small>
                        <small>
                            {a.is_active ? 'Activa' : 'Inactiva'}
                            {a.pending_count
                                ? ` · ${a.pending_count} ${a.pending_count === 1 ? 'movimiento' : 'movimientos'} por revisar`
                                : ''}
                        </small>
                    </Link>
                ))
            ) : (
                <Empty />
            )}
        </div>
    );
}
function Kpi({
    label,
    value,
    icon: Icon,
    note,
}: {
    label: string;
    value: string | null;
    icon: typeof Wallet;
    note: string;
}) {
    return (
        <Panel title="">
            <div className="finance-kpi">
                <Icon aria-hidden />
                <div>
                    <span>{label}</span>
                    <strong>
                        {value === null ? 'No disponible' : money(value)}
                    </strong>
                    <small>{note}</small>
                </div>
            </div>
        </Panel>
    );
}
function Chart({
    series,
    kind,
}: {
    series: Props['series'];
    kind: 'net' | 'bars';
}) {
    return series.some((r) => Number(r.in) !== 0 || Number(r.out) !== 0) ? (
        <div className="finance-chart">
            <ResponsiveContainer width="100%" height="100%">
                {kind === 'bars' ? (
                    <BarChart data={series}>
                        <CartesianGrid strokeDasharray="3 3" vertical={false} />
                        <XAxis
                            dataKey="month"
                            tick={{ fontSize: 11 }}
                            tickFormatter={shortMonth}
                        />
                        <YAxis tick={{ fontSize: 11 }} />
                        <Tooltip
                            formatter={(v) => money(String(v))}
                            labelFormatter={(l) => longMonth(String(l))}
                        />
                        <Legend />
                        <Bar
                            dataKey="in"
                            name="Entradas"
                            fill="#008b65"
                            radius={[3, 3, 0, 0]}
                        />
                        <Bar
                            dataKey="out"
                            name="Salidas"
                            fill="#f79532"
                            radius={[3, 3, 0, 0]}
                        />
                    </BarChart>
                ) : (
                    <AreaChart data={series}>
                        <CartesianGrid vertical={false} />
                        <XAxis
                            dataKey="month"
                            tick={{ fontSize: 11 }}
                            tickFormatter={shortMonth}
                        />
                        <YAxis tick={{ fontSize: 11 }} />
                        <Tooltip
                            formatter={(v) => money(String(v))}
                            labelFormatter={(l) => longMonth(String(l))}
                        />
                        <Area
                            dataKey="net"
                            name="Flujo neto registrado"
                            stroke="#008b65"
                            fill="#d5f3e7"
                        />
                    </AreaChart>
                )}
            </ResponsiveContainer>
        </div>
    ) : (
        <Empty />
    );
}
function MovementTable({ rows }: { rows: Movement[] }) {
    return rows.length ? (
        <>
            <div className="finance-desktop">
                <div className="finance-table-scroll">
                    <table>
                        <thead>
                            <tr>
                                {[
                                    'Fecha',
                                    'Concepto',
                                    'Tipo',
                                    'Cuenta',
                                    'Importe',
                                    'Estado',
                                    'Acciones',
                                ].map((h) => (
                                    <th key={h}>{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={`${r.source}-${r.id}`}>
                                    <td>{date(r.date)}</td>
                                    <td>
                                        <Link href={r.href}>
                                            {r.description}
                                        </Link>
                                        <small>{r.reference}</small>
                                    </td>
                                    <td>
                                        {Number(r.amount) > 0
                                            ? 'Entrada'
                                            : 'Salida'}
                                    </td>
                                    <td>{r.account}</td>
                                    <td
                                        className={
                                            Number(r.amount) < 0
                                                ? 'finance-negative'
                                                : 'finance-positive'
                                        }
                                    >
                                        {money(r.amount)}
                                    </td>
                                    <td>
                                        {r.status === 'unmatched'
                                            ? 'Sin vincular al banco'
                                            : r.status === 'pending'
                                              ? 'Sin conciliar'
                                              : r.status === 'reconciled'
                                                ? 'Conciliado'
                                                : 'Contabilizado'}
                                    </td>
                                    <td>
                                        <Link
                                            href={r.href}
                                            aria-label={`Abrir ${r.description}`}
                                        >
                                            •••
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
            <div className="finance-mobile">
                {rows.map((r) => (
                    <Link
                        className="finance-movement-card"
                        href={r.href}
                        key={`${r.source}-${r.id}`}
                    >
                        <span>
                            {date(r.date)} · {r.account}
                        </span>
                        <strong>{r.description}</strong>
                        <b>{money(r.amount)}</b>
                        <small>
                            {r.status === 'pending'
                                ? 'Sin conciliar'
                                : r.status === 'unmatched'
                                  ? 'Sin vincular al banco'
                                  : 'Procesado'}
                        </small>
                    </Link>
                ))}
            </div>
        </>
    ) : (
        <Empty />
    );
}
function ForecastDialog({
    categories,
    operationKey,
}: {
    categories: Props['categories'];
    operationKey: string;
}) {
    const [open, setOpen] = useState(false);
    const [key, setKey] = useState(operationKey);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Plus />
                    Nueva previsión
                </Button>
            </DialogTrigger>
            <DialogContent className="finance-mobile-dialog">
                <DialogHeader>
                    <DialogTitle>Nueva previsión manual</DialogTitle>
                </DialogHeader>
                <Form
                    action="/finance/forecast-items"
                    method="post"
                    onSuccess={() => {
                        setOpen(false);
                        setKey(crypto.randomUUID());
                    }}
                >
                    {({ processing, errors }) => (
                        <div className="finance-form">
                            <input
                                type="hidden"
                                name="operation_key"
                                value={key}
                            />
                            <label>
                                Concepto
                                <Input
                                    name="description"
                                    required
                                    maxLength={255}
                                />
                            </label>
                            <label>
                                Tipo
                                <select name="direction">
                                    <option value="in">Entrada</option>
                                    <option value="out">Salida</option>
                                </select>
                            </label>
                            <label>
                                Categoría
                                <select name="financial_category_id">
                                    <option value="">
                                        Categoría por defecto
                                    </option>
                                    {categories.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Importe EUR
                                <Input
                                    name="amount"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    required
                                />
                            </label>
                            <label>
                                Fecha prevista
                                <Input name="due_on" type="date" required />
                            </label>
                            <label>
                                Probabilidad %
                                <Input
                                    name="probability"
                                    type="number"
                                    min="0"
                                    max="100"
                                    defaultValue="100"
                                    required
                                />
                            </label>
                            <label>
                                Recurrencia
                                <select name="recurrence">
                                    <option value="">Una vez</option>
                                    <option value="monthly">Mensual</option>
                                    <option value="quarterly">
                                        Trimestral
                                    </option>
                                    <option value="annual">Anual</option>
                                </select>
                            </label>
                            {Object.entries(errors).map(([k, v]) => (
                                <p role="alert" key={k}>
                                    {v}
                                </p>
                            ))}
                            <p>
                                Registra únicamente importes no incluidos en
                                facturas u otras previsiones.
                            </p>
                            <Button disabled={processing}>
                                Guardar previsión
                            </Button>
                        </div>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
export default function FinanceWorkspace(p: Props) {
    const { url } = usePage();
    const area = p.filters.area;
    // Los enlaces guardados a la antigua pestaña Escenarios abren Vista general.
    const tab =
        area === 'forecasts' && p.filters.tab === 'scenarios'
            ? 'overview'
            : (p.filters.tab ??
              (area === 'treasury' ? 'movements' : 'overview'));
    const title =
        area === 'treasury'
            ? 'Tesorería'
            : area === 'forecasts'
              ? 'Previsiones de tesorería'
              : 'Finanzas';
    const update = (key: string, value: string) =>
        router.get(
            '/finance',
            { ...p.filters, [key]: value, page: undefined },
            { preserveScroll: true },
        );
    const forecastDays = p.forecast.days.slice(0, p.forecast.horizon + 1);
    const showScopeFilters = area !== 'forecasts';

    return (
        <PageShell className="finance-workspace">
            <Head title={title} />
            <PageHeader
                title={title}
                description={
                    area === 'treasury'
                        ? 'Consulta la posición de tesorería y los movimientos de tu empresa.'
                        : area === 'forecasts'
                          ? 'Anticipa tus necesidades de liquidez con cobros y pagos previstos.'
                          : 'Controla tu liquidez, tus bancos y las previsiones de tesorería.'
                }
                breadcrumbs={[
                    { title: 'Finanzas', href: '/finance' },
                    ...(area ? [{ title, href: `/finance?area=${area}` }] : []),
                ]}
                actions={
                    area === 'forecasts' && p.capabilities.manage ? (
                        <ForecastDialog
                            categories={p.categories}
                            operationKey={p.operationKey}
                        />
                    ) : (
                        <Button asChild variant="outline">
                            <Link href="/finance?area=budget">
                                Presupuesto y remesas
                            </Link>
                        </Button>
                    )
                }
            />
            {showScopeFilters && (
                <div className="finance-controls">
                    <label>
                        Periodo
                        <Input
                            type="month"
                            value={
                                p.filters.month ??
                                new Date().toISOString().slice(0, 7)
                            }
                            onChange={(e) => update('month', e.target.value)}
                        />
                    </label>
                    <label>
                        Cuenta
                        <select
                            value={p.filters.account ?? ''}
                            onChange={(e) => update('account', e.target.value)}
                        >
                            <option value="">Todas las cuentas</option>
                            {p.allAccounts.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name} · {a.currency}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
            )}
            {area && (
                <nav className="finance-tabs" aria-label="Vistas de Finanzas">
                    {(area === 'treasury'
                        ? [
                              ['movements', 'Movimientos'],
                              ['position', 'Posición de tesorería'],
                              ['categories', 'Resumen por categorías'],
                          ]
                        : [
                              ['overview', 'Vista general'],
                              ['detail', 'Detalle de previsiones'],
                          ]
                    ).map(([key, label]) => (
                        <Link
                            key={key}
                            href={financeView(url, { area, tab: key })}
                            aria-current={tab === key ? 'page' : undefined}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
            )}
            {p.balanceReviewRequired > 0 && (
                <p role="status">
                    Hay saldos pendientes de revisión; los totales afectados no
                    están disponibles.
                </p>
            )}
            {p.historicalAsOf && (
                <p>
                    Consulta a {p.historicalAsOf}. El saldo bancario y las
                    previsiones actuales no se presentan como históricos.
                </p>
            )}
            {p.historicalAsOf && !showScopeFilters ? (
                <p>Las previsiones históricas no están disponibles.</p>
            ) : !area ? (
                <>
                    <div className="finance-six">
                        <Kpi
                            label="Saldo en bancos"
                            value={p.metrics.registered}
                            icon={Wallet}
                            note="Según los extractos importados"
                        />
                        <Kpi
                            label="Cobros pendientes"
                            value={p.metrics.receivable}
                            icon={ArrowDownLeft}
                            note="Facturas emitidas sin cobrar"
                        />
                        <Kpi
                            label="Pagos pendientes"
                            value={p.metrics.payable}
                            icon={ArrowUpRight}
                            note="Facturas y gastos sin pagar"
                        />
                        <Kpi
                            label={`Flujo bancario · ${longMonth(p.filters.month ?? new Date().toISOString())}`}
                            value={p.metrics.flow}
                            icon={TrendingUp}
                            note="Entradas menos salidas del mes"
                        />
                        <Kpi
                            label="Previsión a 30 días"
                            value={p.metrics.forecast30}
                            icon={CalendarClock}
                            note="Saldo en bancos más cobros menos pagos previstos"
                        />
                        <Kpi
                            label="Vencido o vence en 7 días"
                            value={p.metrics.due7}
                            icon={CalendarClock}
                            note={
                                Number(p.metrics.undated ?? 0) > 0
                                    ? `Cobros y pagos · además ${money(p.metrics.undated)} sin fecha de vencimiento`
                                    : 'Cobros y pagos'
                            }
                        />
                    </div>
                    <div className="finance-two">
                        <Panel
                            title="Evolución del flujo bancario"
                            action={
                                <select
                                    aria-label="Periodo del gráfico"
                                    value={p.filters.months ?? '12'}
                                    onChange={(e) =>
                                        update('months', e.target.value)
                                    }
                                >
                                    {[3, 6, 12].map((n) => (
                                        <option key={n} value={n}>
                                            Últimos {n} meses
                                        </option>
                                    ))}
                                </select>
                            }
                        >
                            <Chart series={p.series} kind="net" />
                        </Panel>
                        <Panel title="Entradas y salidas registradas">
                            <Chart series={p.series} kind="bars" />
                        </Panel>
                    </div>
                    <div className="finance-two">
                        <Panel
                            title={
                                p.historicalAsOf
                                    ? 'Cobros pendientes al cierre'
                                    : 'Por cobrar'
                            }
                            action={
                                <Link href="/billing/payments?tab=due&kind=receipt">
                                    Ver todos
                                </Link>
                            }
                        >
                            <InvoiceTable rows={p.receipts} compact due />
                        </Panel>
                        <Panel
                            title={
                                p.historicalAsOf
                                    ? 'Pagos pendientes al cierre'
                                    : 'Por pagar'
                            }
                            action={
                                <Link href="/billing/payments?tab=due&kind=payment">
                                    Ver todos
                                </Link>
                            }
                        >
                            <InvoiceTable rows={p.payments} compact due />
                        </Panel>
                    </div>
                </>
            ) : area === 'treasury' ? (
                <>
                    {tab === 'position' ? (
                        <Panel title="Posición por cuenta">
                            {p.historicalAsOf ? (
                                <p>
                                    El saldo bancario histórico no está
                                    disponible.
                                </p>
                            ) : (
                                <FinanceAccounts accounts={p.accounts} />
                            )}
                            <p>
                                El saldo disponible confirmado no está
                                disponible. Se muestran movimientos registrados
                                hasta hoy; la conciliación pendiente no se resta
                                otra vez.
                            </p>
                        </Panel>
                    ) : tab === 'categories' ? (
                        <Panel title="Clasificación de movimientos">
                            {p.cashCategories.length ? (
                                <div className="finance-four">
                                    {p.cashCategories.map((c) => (
                                        <div
                                            className="finance-movement-card"
                                            key={c.name}
                                        >
                                            <strong>{c.name}</strong>
                                            <small>
                                                {c.movements} movimientos
                                            </small>
                                            <span>Entradas: {money(c.in)}</span>
                                            <span>Salidas: {money(c.out)}</span>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <Empty />
                            )}
                            <p>
                                La clasificación financiera de extractos no está
                                disponible para todos los movimientos. Consulta
                                las categorías reales en Presupuesto.
                            </p>
                            <Button variant="outline" asChild>
                                <Link href="/finance?area=budget#categorias">
                                    Ver las categorías financieras
                                </Link>
                            </Button>
                        </Panel>
                    ) : (
                        <Panel title="Movimientos de tesorería">
                            <QueryFilters path="/finance" filters={p.filters}>
                                <input
                                    type="hidden"
                                    name="area"
                                    value="treasury"
                                />
                                <input
                                    type="hidden"
                                    name="tab"
                                    value="movements"
                                />
                                <label>
                                    Origen
                                    <select
                                        name="source"
                                        defaultValue={
                                            p.filters.source ?? 'bank'
                                        }
                                    >
                                        <option value="bank">
                                            Extractos bancarios
                                        </option>
                                        <option value="unmatched">
                                            Cobros y pagos sin vincular al banco
                                        </option>
                                    </select>
                                </label>
                                <label>
                                    Tipo
                                    <select
                                        name="type"
                                        defaultValue={p.filters.type ?? ''}
                                    >
                                        <option value="">Todos</option>
                                        <option value="in">Entradas</option>
                                        <option value="out">Salidas</option>
                                    </select>
                                </label>
                                <label>
                                    Desde
                                    <Input
                                        type="date"
                                        name="from"
                                        defaultValue={p.filters.from}
                                    />
                                </label>
                                <label>
                                    Hasta
                                    <Input
                                        type="date"
                                        name="to"
                                        defaultValue={p.filters.to}
                                    />
                                </label>
                                <label>
                                    Ordenar
                                    <select
                                        name="sort"
                                        defaultValue={p.filters.sort ?? 'date'}
                                    >
                                        <option value="date">Fecha</option>
                                        <option value="amount">Importe</option>
                                        <option value="description">
                                            Concepto
                                        </option>
                                        <option value="account">Cuenta</option>
                                    </select>
                                </label>
                                <label>
                                    Dirección
                                    <select
                                        name="direction"
                                        defaultValue={
                                            p.filters.direction ?? 'desc'
                                        }
                                    >
                                        <option value="desc">
                                            Descendente
                                        </option>
                                        <option value="asc">Ascendente</option>
                                    </select>
                                </label>
                            </QueryFilters>
                            <div className="finance-four">
                                <Kpi
                                    label="Entradas del periodo"
                                    value={p.totals.in}
                                    icon={ArrowDownLeft}
                                    note="Movimientos bancarios"
                                />
                                <Kpi
                                    label="Salidas del periodo"
                                    value={p.totals.out}
                                    icon={ArrowUpRight}
                                    note="Movimientos bancarios"
                                />
                                <Kpi
                                    label="Flujo neto"
                                    value={p.totals.net}
                                    icon={TrendingUp}
                                    note="Transferencias propias excluidas"
                                />
                                <Kpi
                                    label="Saldo en bancos"
                                    value={p.metrics.registered}
                                    icon={Wallet}
                                    note="Hoy, todas las cuentas"
                                />
                            </div>
                            <MovementTable rows={p.movements.data} />
                            <Pagination page={p.movements} noun="movimientos" />
                            <p>
                                Los cobros/pagos vinculados a un extracto
                                aparecen una sola vez. Los no vinculados se
                                consultan aparte y no incrementan el saldo
                                bancario.
                            </p>
                        </Panel>
                    )}
                </>
            ) : (
                <>
                    <div className="finance-controls">
                        <label>
                            Horizonte
                            <select
                                value={String(p.forecast.horizon)}
                                onChange={(e) =>
                                    update('horizon', e.target.value)
                                }
                            >
                                {[7, 30, 60, 90].map((n) => (
                                    <option key={n} value={n}>
                                        Próximos {n} días
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Escenario
                            <select
                                value={p.forecast.scenario}
                                onChange={(e) =>
                                    update('scenario', e.target.value)
                                }
                            >
                                <option value="probable">Probable</option>
                                <option value="conservative">
                                    Conservador
                                </option>
                                <option value="optimistic">Optimista</option>
                            </select>
                        </label>
                    </div>
                    <Panel title="Planificación fiscal · IVA registrado">
                        <p>
                            Resultados de modelos 303 registrados del ejercicio
                            seleccionado. Son importes registrados, no una
                            previsión completa de impuestos.
                        </p>
                        {p.fiscalPlanning === null ? (
                            <p>
                                Consulta fiscal no disponible para este
                                contexto.
                            </p>
                        ) : p.fiscalPlanning.rows.length === 0 ? (
                            <p>
                                No hay modelos 303 registrados en este
                                ejercicio.
                            </p>
                        ) : (
                            <div className="finance-table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Periodo</th>
                                            <th>Estado</th>
                                            <th>Resultado</th>
                                            <th>
                                                Tratamiento propuesto o
                                                registrado
                                            </th>
                                            <th>Pagado / cobrado</th>
                                            <th>Pendiente registrado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {p.fiscalPlanning.rows.map((item) => (
                                            <tr key={item.id}>
                                                <td>
                                                    <Link href={item.href}>
                                                        {item.period}
                                                    </Link>
                                                </td>
                                                <td>
                                                    {item.status ===
                                                    'evidence_pending'
                                                        ? 'Justificante pendiente'
                                                        : item.status ===
                                                            'filed'
                                                          ? 'Presentado'
                                                          : item.status ===
                                                              'prepared'
                                                            ? 'Preparado'
                                                            : item.status}
                                                </td>
                                                <td>{money(item.result)}</td>
                                                <td>
                                                    {item.resultOption ===
                                                    'payable'
                                                        ? 'A ingresar'
                                                        : item.resultOption ===
                                                            'compensate'
                                                          ? 'A compensar'
                                                          : item.resultOption ===
                                                              'refund'
                                                            ? 'Devolución'
                                                            : item.resultOption ===
                                                                'none'
                                                              ? 'Sin resultado'
                                                              : 'No disponible'}
                                                </td>
                                                <td>{money(item.paid)}</td>
                                                <td>
                                                    {item.outstanding === null
                                                        ? 'No disponible'
                                                        : `${item.cashKind === 'refund' ? 'Por cobrar' : 'Por pagar'}: ${money(item.outstanding)}`}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {p.fiscalPlanning !== null ? (
                            <p>
                                La previsión de caja incluye{' '}
                                {p.fiscalPlanning.fiscalEvents} pago(s) de IVA
                                en los próximos 90 días: solo modelos 303
                                presentados con justificante, aplicables según
                                el censo revisado, con plazo AEAT verificado y
                                saldo pendiente.{' '}
                                {p.fiscalPlanning.replacedForecasts > 0
                                    ? `${p.fiscalPlanning.replacedForecasts} previsión(es) manual(es) enlazada(s) se sustituyen por su declaración y no se suman. `
                                    : ''}
                                Las devoluciones, compensaciones y declaraciones
                                que no cumplen esas condiciones no generan caja;
                                revise las previsiones manuales no enlazadas
                                para evitar duplicidades.
                            </p>
                        ) : null}
                    </Panel>
                    {tab === 'detail' ? (
                        <>
                            <Panel title="Cobros y pagos pendientes">
                                <InvoiceTable rows={p.due.data} />
                                <Pagination page={p.due} noun="vencimientos" />
                            </Panel>
                            <Panel title="Previsiones manuales">
                                <div className="finance-table-scroll">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Concepto</th>
                                                <th>Fecha</th>
                                                <th>Importe</th>
                                                <th>Estado</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {p.manualForecasts.data.map((f) => (
                                                <tr key={f.id}>
                                                    <td
                                                        data-label={financeLabel(
                                                            'Concepto',
                                                        )}
                                                    >
                                                        {f.description}
                                                        <small>
                                                            {
                                                                f
                                                                    .financial_category
                                                                    ?.name
                                                            }{' '}
                                                            · {f.probability}% ·{' '}
                                                            {f.recurrence ??
                                                                'Una vez'}
                                                        </small>
                                                    </td>
                                                    <td
                                                        data-label={financeLabel(
                                                            'Fecha',
                                                        )}
                                                    >
                                                        {date(f.due_on)}
                                                    </td>
                                                    <td
                                                        data-label={financeLabel(
                                                            'Importe',
                                                        )}
                                                    >
                                                        {f.direction === 'out'
                                                            ? '−'
                                                            : ''}
                                                        {money(f.amount)}
                                                    </td>
                                                    <td
                                                        data-label={financeLabel(
                                                            'Estado',
                                                        )}
                                                    >
                                                        {f.status}
                                                    </td>
                                                    <td
                                                        data-label={financeLabel(
                                                            'Acciones',
                                                        )}
                                                    >
                                                        {p.capabilities
                                                            .manage &&
                                                        f.status ===
                                                            'planned' ? (
                                                            <div className="flex flex-wrap gap-2">
                                                                <SettleForecastDialog
                                                                    item={f}
                                                                />
                                                                <Form
                                                                    action={`/finance/forecast-items/${f.id}`}
                                                                    method="patch"
                                                                >
                                                                    <input
                                                                        type="hidden"
                                                                        name="status"
                                                                        value="cancelled"
                                                                    />
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline"
                                                                    >
                                                                        Anular
                                                                    </Button>
                                                                </Form>
                                                            </div>
                                                        ) : f.status ===
                                                              'settled' &&
                                                          f.actual_amount ? (
                                                            <small>
                                                                Real{' '}
                                                                {money(
                                                                    f.actual_amount,
                                                                )}
                                                                {f.settled_on
                                                                    ? ` · ${date(f.settled_on)}`
                                                                    : ''}
                                                            </small>
                                                        ) : (
                                                            '—'
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <Pagination
                                    page={p.manualForecasts}
                                    noun="previsiones"
                                />
                            </Panel>
                            {p.forecastAccuracy && (
                                <ForecastAccuracy data={p.forecastAccuracy} />
                            )}
                        </>
                    ) : (
                        <>
                            <div className="finance-five">
                                <Kpi
                                    label="Saldo en bancos hoy"
                                    value={
                                        p.forecast.available
                                            ? p.forecast.openingBalance
                                            : null
                                    }
                                    icon={Wallet}
                                    note="Punto de partida de la previsión"
                                />
                                <Kpi
                                    label="Cobros previstos"
                                    value={p.forecast.incoming}
                                    icon={ArrowDownLeft}
                                    note="Según escenario seleccionado"
                                />
                                <Kpi
                                    label="Pagos previstos"
                                    value={p.forecast.outgoing}
                                    icon={ArrowUpRight}
                                    note="Facturas, gastos y previsiones"
                                />
                                <Kpi
                                    label="Saldo estimado a 30 días"
                                    value={p.forecast.closing30}
                                    icon={CalendarClock}
                                    note="Estimación a 30 días"
                                />
                                <Kpi
                                    label="Saldo estimado a 90 días"
                                    value={p.forecast.closing90}
                                    icon={CalendarClock}
                                    note="Estimación a 90 días"
                                />
                            </div>
                            <Panel title="Previsión de tesorería">
                                {p.forecast.available ? (
                                    <div className="finance-chart">
                                        <ResponsiveContainer
                                            width="100%"
                                            height="100%"
                                        >
                                            <ComposedChart data={forecastDays}>
                                                <CartesianGrid
                                                    vertical={false}
                                                />
                                                <XAxis
                                                    dataKey="date"
                                                    tick={{ fontSize: 10 }}
                                                    tickFormatter={shortDay}
                                                />
                                                <YAxis />
                                                <Tooltip
                                                    formatter={(v) =>
                                                        money(String(v))
                                                    }
                                                />
                                                <Legend />
                                                <Bar
                                                    dataKey="in"
                                                    name="Entradas previstas"
                                                    fill="#94d9bc"
                                                />
                                                <Bar
                                                    dataKey="out"
                                                    name="Salidas previstas"
                                                    fill="#ffad65"
                                                />
                                                <Line
                                                    dataKey="closing"
                                                    name="Saldo estimado"
                                                    stroke="#008b65"
                                                    dot={false}
                                                />
                                            </ComposedChart>
                                        </ResponsiveContainer>
                                    </div>
                                ) : (
                                    <p>
                                        No hay saldo base de cuentas EUR activas
                                        para este ámbito. Las obligaciones
                                        siguen disponibles en el detalle.
                                    </p>
                                )}
                                <p>
                                    Saldo en bancos más cobros previstos menos
                                    pagos previstos. Lo vencido se cuenta hoy.
                                    Escenario probable: 90 % de los cobros;
                                    conservador: 70 %; optimista: 100 %.
                                </p>
                                {(p.forecast.undated?.count ?? 0) > 0 && (
                                    <p role="status">
                                        Incluye {p.forecast.undated?.count}{' '}
                                        {p.forecast.undated?.count === 1
                                            ? 'documento'
                                            : 'documentos'}{' '}
                                        sin fecha de vencimiento (
                                        {money(p.forecast.undated?.in ?? '0')} a
                                        cobrar,{' '}
                                        {money(p.forecast.undated?.out ?? '0')}{' '}
                                        a pagar), situados en su fecha de
                                        documento o hoy si ya pasó. Ponles fecha
                                        en Facturación para afinar la previsión.
                                    </p>
                                )}
                                {p.forecast.available && (
                                    <p>
                                        Mínimo estimado en 90 días:{' '}
                                        {money(p.forecast.lowestBalance)} ·{' '}
                                        {date(p.forecast.lowestBalanceOn)}
                                    </p>
                                )}
                            </Panel>
                            <Panel title="Supuestos del escenario">
                                <p>
                                    Los escenarios reutilizan las reglas
                                    existentes del ERP; no son una predicción
                                    garantizada. Los compromisos de compra
                                    descuentan facturas derivadas. No se prevé
                                    el valor completo de un presupuesto o
                                    proyecto como ingreso.
                                </p>
                            </Panel>
                        </>
                    )}
                    <Panel title="Resumen por periodo">
                        <div className="finance-four">
                            {p.forecastPeriods.map((period) => (
                                <div
                                    key={period.period}
                                    className="finance-movement-card"
                                >
                                    <strong>
                                        {(([first, ...rest]) =>
                                            first.toUpperCase() +
                                            rest.join(''))(
                                            longMonth(period.period),
                                        )}
                                    </strong>
                                    <span>Entradas: {money(period.in)}</span>
                                    <span>Salidas: {money(period.out)}</span>
                                    <b>
                                        Saldo estimado:{' '}
                                        {period.closing === null
                                            ? 'No disponible'
                                            : money(period.closing)}
                                    </b>
                                </div>
                            ))}
                        </div>
                    </Panel>
                </>
            )}
        </PageShell>
    );
}
