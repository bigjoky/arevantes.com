import { Form, Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Asset = {
    id: number;
    name: string;
    acquired_on: string;
    acquisition_cost: string;
    status: string;
    expense: { id: number; number: string; creditor_account_code: string };
    supplier: { legal_name: string };
    account: { code: string; name: string };
    entry: { number: string; entry_date: string };
    creator: { name: string };
};
const pendingPolicyStatus = 'depreciation_policy_pending';

export default function FixedAssets({
    assets,
    search,
}: {
    assets: {
        data: Asset[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    search: string;
}) {
    return (
        <>
            <Head title="Fixed assets" />
            <main className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-xl font-semibold">Fixed assets</h1>
                    <p className="text-sm text-muted-foreground">
                        Acquisition register. Depreciation and asset corrections
                        are not available yet.
                    </p>
                </header>
                <Form
                    action="/accounting/fixed-assets"
                    method="get"
                    className="flex max-w-xl flex-wrap items-end gap-2"
                >
                    <div className="min-w-0 flex-1">
                        <Label htmlFor="asset-search">
                            Search by asset, supplier or expense
                        </Label>
                        <Input
                            id="asset-search"
                            name="search"
                            defaultValue={search}
                            maxLength={100}
                        />
                    </div>
                    <Button variant="outline">Search</Button>
                </Form>
                {!assets.data.length && (
                    <p className="rounded-lg border p-4">
                        No fixed assets match this search.
                    </p>
                )}
                <div className="grid gap-4 lg:grid-cols-2">
                    {assets.data.map((asset) => (
                        <article
                            key={asset.id}
                            className="min-w-0 rounded-lg border p-4"
                        >
                            <h2 className="font-semibold break-words">
                                {asset.name}
                            </h2>
                            <dl className="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                <div>
                                    <dt className="text-muted-foreground">
                                        Acquisition date
                                    </dt>
                                    <dd>
                                        {asset.acquired_on
                                            .slice(0, 10)
                                            .split('-')
                                            .reverse()
                                            .join('/')}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Acquisition cost
                                    </dt>
                                    <dd>{asset.acquisition_cost} EUR</dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Supplier
                                    </dt>
                                    <dd className="break-words">
                                        {asset.supplier.legal_name}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Accounting account
                                    </dt>
                                    <dd className="break-words">
                                        {asset.account.code} ·{' '}
                                        {asset.account.name}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Creditor account
                                    </dt>
                                    <dd>
                                        {asset.expense.creditor_account_code}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Created by
                                    </dt>
                                    <dd>{asset.creator.name}</dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Expense
                                    </dt>
                                    <dd>
                                        <Link
                                            className="underline"
                                            href={`/expenses/${asset.expense.id}`}
                                        >
                                            {asset.expense.number}
                                        </Link>
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Capitalization entry
                                    </dt>
                                    <dd>{asset.entry.number}</dd>
                                </div>
                            </dl>
                            <p className="mt-4 text-sm text-muted-foreground">
                                {asset.status === pendingPolicyStatus
                                    ? 'Depreciation policy pending'
                                    : asset.status}
                            </p>
                        </article>
                    ))}
                </div>
                <nav aria-label="Pagination" className="flex flex-wrap gap-2">
                    {assets.prev_page_url && (
                        <Button variant="outline" asChild>
                            <Link href={assets.prev_page_url}>Previous</Link>
                        </Button>
                    )}
                    {assets.next_page_url && (
                        <Button variant="outline" asChild>
                            <Link href={assets.next_page_url}>Next</Link>
                        </Button>
                    )}
                </nav>
            </main>
        </>
    );
}

FixedAssets.layout = {
    breadcrumbs: [
        { title: 'Accounting', href: '/accounting' },
        { title: 'Fixed assets', href: '/accounting/fixed-assets' },
    ],
};
