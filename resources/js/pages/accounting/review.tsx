import '@/../css/accounting-mobile07.css';
import { Form, Head, Link } from '@inertiajs/react';
import { reviewLabels as labels } from '@/components/accounting/review-inbox';
import { Panel } from '@/components/billing/workspace';
import { PageHeader, PageShell, PaginationBar } from '@/components/page-shell';
import type { PaginationLink } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { entryNumber } from '@/lib/accounting/entry-number';
export default function Review({
    issue,
    counts,
    rows,
    search,
}: {
    canReclassify?: boolean;
    issue: string;
    counts: Record<string, number>;
    rows: {
        data: { id: number; title: string; href: string }[];
        links: PaginationLink[];
        total: number;
    };
    search: string;
}) {
    return (
        <>
            <Head title="Revisión pendiente" />
            <PageShell mode="full" className="accounting-mobile07">
                <PageHeader
                    title="Revisión pendiente"
                    description="Avisos para revisar. Nada se corrige automáticamente."
                />
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {Object.entries(counts).map(([key, count]) => (
                        <Link
                            className={`rounded border p-4 ${issue === key ? 'border-primary bg-muted' : ''}`}
                            key={key}
                            href={`/accounting/review?issue=${key}`}
                        >
                            <strong>{labels[key]}</strong>
                            <p>{count}</p>
                        </Link>
                    ))}
                </div>
                <Panel title={labels[issue]}>
                    <p className="mb-3 text-sm">
                        Una cuenta general o una coincidencia de denominación no
                        demuestra un error. Revisa su contexto antes de decidir.
                    </p>
                    <Form
                        action="/accounting/review"
                        method="get"
                        className="mb-4 flex gap-3"
                    >
                        <input name="issue" type="hidden" value={issue} />
                        <Input
                            name="search"
                            defaultValue={search}
                            placeholder="Buscar referencia o cuenta"
                        />
                        <Button variant="outline">Buscar</Button>
                    </Form>
                    {rows.data.length ? (
                        <ul className="divide-y">
                            {rows.data.map((r, i) => (
                                <li
                                    className="flex items-center justify-between gap-3 py-3"
                                    key={`${r.id}:${i}`}
                                >
                                    <span>
                                        {issue === 'poor_concepts'
                                            ? `Asiento ${entryNumber(r.title)}`
                                            : r.title}
                                    </span>
                                    <Link href={r.href}>Revisar origen</Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>Sin incidencias registradas para este criterio.</p>
                    )}
                    <PaginationBar
                        links={rows.links}
                        total={rows.total}
                        noun="incidencias"
                    />
                </Panel>
            </PageShell>
        </>
    );
}
