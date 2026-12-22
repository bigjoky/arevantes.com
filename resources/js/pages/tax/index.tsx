import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { VatSteps, VatYear } from '@/components/fiscal/settlement';
import type { Settlement } from '@/components/fiscal/settlement';
import { InvoiceTabs, VatTabs } from '@/components/fiscal/shared';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import '@/../css/fiscal.css';

type VatRow = {
    source_type: string;
    source_id: number;
    date: string;
    number: string;
    party: string;
    tax_id: string | null;
    rate: number;
    base: number;
    vat: number;
    deductible_vat: number | null;
    non_deductible_vat: number | null;
    total: number;
};
type TaxSection = 'summary' | 'issued' | 'received';
const taxSections = {
    summary: { title: 'VAT', href: '/tax' },
    issued: { title: 'Issued invoice register', href: '/tax/issued' },
    received: { title: 'Received invoice register', href: '/tax/received' },
};
const documentHref: Record<string, string> = {
    sales_document: '/sales',
    purchase_document: '/purchases',
    expense: '/expenses',
};
export default function TaxIndex(
    props: Settlement & {
        initialSection: TaxSection;
        issued: VatRow[];
        received: VatRow[];
    },
) {
    const { initialSection, canManageTax, canFile, period, issued, received } =
        props;
    const tab = initialSection;
    const { locale } = useLocale();
    const section = taxSections[tab];
    const navigate = (year: number, quarter: string) =>
        router.get(
            section.href,
            { year, ...(quarter !== 'annual' ? { quarter } : { annual: 1 }) },
            { preserveState: true },
        );
    const query = `year=${period.year}${period.quarter ? `&quarter=${period.quarter}` : ''}`;

    return (
        <>
            <Head title={translate(section.title, locale)} />
            <div className="fiscal-workspace fiscal-mobile07 flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">
                            {translate(section.title, locale)}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {translate(
                                tab === 'summary'
                                    ? 'From the invoices of the quarter to its payment.'
                                    : 'Invoices counted in the VAT of the period.',
                                locale,
                            )}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Select
                            value={String(period.year)}
                            onValueChange={(value) =>
                                navigate(
                                    Number(value),
                                    period.quarter
                                        ? String(period.quarter)
                                        : 'annual',
                                )
                            }
                        >
                            <SelectTrigger className="w-28">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {Array.from(
                                    { length: 7 },
                                    (_, index) =>
                                        new Date().getFullYear() - 3 + index,
                                ).map((year) => (
                                    <SelectItem key={year} value={String(year)}>
                                        {year}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select
                            value={
                                period.quarter
                                    ? String(period.quarter)
                                    : 'annual'
                            }
                            onValueChange={(value) =>
                                navigate(period.year, value)
                            }
                        >
                            <SelectTrigger className="w-32">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="annual">Annual</SelectItem>
                                {[1, 2, 3, 4].map((quarter) => (
                                    <SelectItem
                                        key={quarter}
                                        value={String(quarter)}
                                    >
                                        {quarter}T
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </header>
                {tab === 'summary' ? (
                    <VatTabs
                        current="settlement"
                        year={period.year}
                        quarter={period.quarter}
                        canManage={canManageTax}
                        canFile={canFile}
                    />
                ) : (
                    <InvoiceTabs current={tab} query={query} />
                )}
                {tab === 'summary' &&
                    (period.quarter ? (
                        <VatSteps
                            key={`${period.year}-${period.quarter}`}
                            {...props}
                            quarter={period.quarter}
                        />
                    ) : (
                        <VatYear {...props} />
                    ))}
                {tab === 'issued' && (
                    <Book
                        title="Issued invoice register"
                        rows={issued}
                        exportUrl={`/tax/export?book=issued&${query}`}
                    />
                )}
                {tab === 'received' && (
                    <Book
                        title="Received invoice register"
                        rows={received}
                        received
                        exportUrl={`/tax/export?book=received&${query}`}
                    />
                )}
            </div>
        </>
    );
}

function Book({
    title,
    rows,
    exportUrl,
    received = false,
}: {
    title: string;
    rows: VatRow[];
    exportUrl: string;
    received?: boolean;
}) {
    const { locale } = useLocale();

    return (
        <section className="overflow-x-auto">
            <div className="mb-3 flex items-center justify-between">
                <h2 className="text-base font-semibold">{title}</h2>
                <Button variant="outline" asChild>
                    <a href={exportUrl}>
                        <Download /> CSV
                    </a>
                </Button>
            </div>
            <table className="w-full min-w-[60rem] text-sm">
                <thead>
                    <tr className="border-b text-left text-muted-foreground">
                        <th className="py-2">Date</th>
                        <th>Invoice</th>
                        <th>Tax ID</th>
                        <th>Customer or supplier</th>
                        <th className="text-right">VAT rate</th>
                        <th className="text-right">Base</th>
                        <th className="text-right">
                            {translate(
                                received ? 'Supported VAT' : 'VAT',
                                locale,
                            )}
                        </th>
                        {received && (
                            <th className="text-right">
                                {translate('Deductible VAT', locale)}
                            </th>
                        )}
                        {received && (
                            <th className="text-right">
                                {translate('Non-deductible VAT', locale)}
                            </th>
                        )}
                        <th className="text-right">
                            {translate(
                                received ? 'Base + VAT' : 'Total',
                                locale,
                            )}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr
                            key={`${row.number}-${row.rate}-${index}`}
                            className="border-b"
                        >
                            <td className="py-2">{date(row.date)}</td>
                            <td className="font-mono text-xs">
                                <Link
                                    className="underline"
                                    href={`${documentHref[row.source_type]}/${row.source_id}`}
                                >
                                    {row.number}
                                </Link>
                            </td>
                            <td>{row.tax_id || '—'}</td>
                            <td>{row.party}</td>
                            <td className="text-right">{row.rate}%</td>
                            <td className="text-right">{money(row.base)}</td>
                            <td className="text-right">{money(row.vat)}</td>
                            {received && (
                                <td className="text-right">
                                    {money(row.deductible_vat ?? 0)}
                                </td>
                            )}
                            {received && (
                                <td className="text-right">
                                    {money(row.non_deductible_vat ?? 0)}
                                </td>
                            )}
                            <td className="text-right font-medium">
                                {money(row.total)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {rows.length === 0 && (
                <p className="border-b py-8 text-center text-sm text-muted-foreground">
                    No invoices in this period.
                </p>
            )}
        </section>
    );
}
function money(value: number) {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: 'EUR',
    }).format(value);
}
function date(value: string) {
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'short' }).format(
        new Date(`${value.slice(0, 10)}T00:00:00`),
    );
}
TaxIndex.layout = (props: { initialSection: TaxSection }) => ({
    breadcrumbs: [
        { title: 'Fiscal', href: '/fiscal' },
        taxSections[props.initialSection],
    ],
});
