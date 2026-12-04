import { Head, Link } from '@inertiajs/react';
import { Plus, ReceiptText, WalletCards } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
type Category = { id: number; name: string };
type Supplier = {
    id: number;
    legal_name: string;
    trade_name: string | null;
    tax_id: string | null;
    country: string;
};
type Installation = {
    id: number;
    project_reference: string | null;
    site_name: string | null;
};
type Expense = {
    id: number;
    number: string;
    type: string;
    merchant_name: string | null;
    issuer_legal_name: string | null;
    expense_date: string;
    due_date: string | null;
    amount: string;
    paid_amount: string;
    status: string;
    category: { name: string };
    supplier: Supplier | null;
};
type Invoice = {
    id: number;
    number: string;
    supplier_number: string | null;
    issue_date: string;
    due_date: string | null;
    amount: string;
    paid_amount: string;
    status: string;
    supplier: Supplier;
};
export default function ExpensesIndex({
    expenses,
    supplierInvoices,
    summary,
    canUseGroupedCalculation,
}: {
    expenses: Expense[];
    supplierInvoices: Invoice[];
    categories: Category[];
    countries: { code: string; name: string }[];
    suppliers: Supplier[];
    installations: Installation[];
    summary: {
        pending: number;
        paidThisMonth: number;
        expensesThisMonth: number;
    };
    canUseGroupedCalculation: boolean;
}) {
    const { locale } = useLocale();
    const [tab, setTab] = useState<'expenses' | 'payables'>('expenses');

    return (
        <>
            <Head title={translate('Expenses', locale)} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">
                            {translate('Expenses & treasury', locale)}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {translate(
                                'Receipts, expense invoices and supplier payments.',
                                locale,
                            )}
                        </p>
                    </div>
                    {tab === 'expenses' && (
                        <div className="flex flex-wrap gap-2">
                            {canUseGroupedCalculation ? (
                                <Button asChild variant="outline">
                                    <Link href="/expenses/documentary-review">
                                        {translate(
                                            'Review historical calculations',
                                            locale,
                                        )}
                                    </Link>
                                </Button>
                            ) : null}
                            <Button asChild>
                                <Link href="/billing/supplier-invoices/new">
                                    <Plus /> {translate('New expense', locale)}
                                </Link>
                            </Button>
                        </div>
                    )}
                </header>
                <section className="grid grid-cols-3 border-y">
                    <Metric
                        label={translate('Outstanding', locale)}
                        value={summary.pending}
                    />
                    <Metric
                        label={translate('Paid this month', locale)}
                        value={summary.paidThisMonth}
                    />
                    <Metric
                        label={translate('Expenses this month', locale)}
                        value={summary.expensesThisMonth}
                    />
                </section>
                <div className="flex gap-1 border-b">
                    <Tab
                        active={tab === 'expenses'}
                        onClick={() => setTab('expenses')}
                        icon={<ReceiptText />}
                    >
                        {translate('Expenses', locale)}
                    </Tab>
                    <Tab
                        active={tab === 'payables'}
                        onClick={() => setTab('payables')}
                        icon={<WalletCards />}
                    >
                        {translate('Supplier invoices', locale)}
                    </Tab>
                </div>
                {tab === 'expenses' ? (
                    <section className="overflow-x-auto">
                        <table className="w-full min-w-[52rem] text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="py-2">
                                        {translate('Expense', locale)}
                                    </th>
                                    <th>{translate('Merchant', locale)}</th>
                                    <th>{translate('Category', locale)}</th>
                                    <th>{translate('Date', locale)}</th>
                                    <th>{translate('Status', locale)}</th>
                                    <th className="text-right">
                                        {translate('Total', locale)}
                                    </th>
                                    <th className="text-right">
                                        {translate('Outstanding', locale)}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {expenses.map((expense) => (
                                    <tr key={expense.id} className="border-b">
                                        <td className="py-3 font-medium">
                                            <Link
                                                className="underline underline-offset-2"
                                                href={`/expenses/${expense.id}`}
                                            >
                                                {expense.number}
                                            </Link>
                                        </td>
                                        <td>
                                            {expense.issuer_legal_name ||
                                                expense.supplier?.trade_name ||
                                                expense.supplier?.legal_name ||
                                                expense.merchant_name ||
                                                '—'}
                                        </td>
                                        <td>{expense.category.name}</td>
                                        <td>{date(expense.expense_date)}</td>
                                        <td>
                                            <Badge variant="outline">
                                                {translate(
                                                    expense.status,
                                                    locale,
                                                )}
                                            </Badge>
                                        </td>
                                        <td className="text-right">
                                            {money(expense.amount)}
                                        </td>
                                        <td className="text-right font-medium">
                                            {money(
                                                String(
                                                    Number(expense.amount) -
                                                        Number(
                                                            expense.paid_amount,
                                                        ),
                                                ),
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {expenses.length === 0 && (
                            <Empty
                                text={translate(
                                    'No expenses registered.',
                                    locale,
                                )}
                            />
                        )}
                    </section>
                ) : (
                    <section className="overflow-x-auto">
                        <table className="w-full min-w-[52rem] text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="py-2">
                                        {translate('Internal', locale)}
                                    </th>
                                    <th>
                                        {translate('Supplier invoice', locale)}
                                    </th>
                                    <th>{translate('Supplier', locale)}</th>
                                    <th>{translate('Due', locale)}</th>
                                    <th>{translate('Status', locale)}</th>
                                    <th className="text-right">
                                        {translate('Total', locale)}
                                    </th>
                                    <th className="text-right">
                                        {translate('Outstanding', locale)}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {supplierInvoices.map((invoice) => (
                                    <tr key={invoice.id} className="border-b">
                                        <td className="py-3 font-medium">
                                            <Link
                                                className="underline underline-offset-2"
                                                href={`/purchases/${invoice.id}`}
                                            >
                                                {invoice.number}
                                            </Link>
                                        </td>
                                        <td>
                                            {invoice.supplier_number || '—'}
                                        </td>
                                        <td>
                                            {invoice.supplier.trade_name ||
                                                invoice.supplier.legal_name}
                                        </td>
                                        <td>
                                            {invoice.due_date
                                                ? date(invoice.due_date)
                                                : '—'}
                                        </td>
                                        <td>
                                            <Badge variant="outline">
                                                {translate(
                                                    invoice.status,
                                                    locale,
                                                )}
                                            </Badge>
                                        </td>
                                        <td className="text-right">
                                            {money(invoice.amount)}
                                        </td>
                                        <td className="text-right font-medium">
                                            {money(
                                                String(
                                                    Number(invoice.amount) -
                                                        Number(
                                                            invoice.paid_amount,
                                                        ),
                                                ),
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {supplierInvoices.length === 0 && (
                            <Empty
                                text={translate(
                                    'No supplier invoices registered.',
                                    locale,
                                )}
                            />
                        )}
                    </section>
                )}
            </div>
        </>
    );
}
function Metric({ label, value }: { label: string; value: number }) {
    return (
        <div className="border-r p-4 last:border-0">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div className="mt-1 text-xl font-semibold">
                {money(String(value))}
            </div>
        </div>
    );
}
function Tab({
    active,
    onClick,
    icon,
    children,
}: {
    active: boolean;
    onClick: () => void;
    icon: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`flex items-center gap-2 border-b-2 px-3 py-2 text-sm [&_svg]:size-4 ${active ? 'border-primary font-medium' : 'border-transparent text-muted-foreground'}`}
        >
            {icon}
            {children}
        </button>
    );
}
function Empty({ text }: { text: string }) {
    return (
        <div className="py-10 text-center text-sm text-muted-foreground">
            {text}
        </div>
    );
}
const money = (v: string) =>
    new Intl.NumberFormat(document.documentElement.lang, {
        style: 'currency',
        currency: 'EUR',
    }).format(Number(v));
const date = (v: string) =>
    new Intl.DateTimeFormat(document.documentElement.lang, {
        dateStyle: 'medium',
    }).format(new Date(`${v.slice(0, 10)}T12:00:00`));
ExpensesIndex.layout = {
    breadcrumbs: [{ title: 'Expenses', href: '/expenses' }],
};
