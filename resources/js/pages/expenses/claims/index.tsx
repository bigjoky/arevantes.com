import { Head, Link } from '@inertiajs/react';
import { ReceiptText } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { concepts, money, paidWith, shortDate, statuses } from './labels';

type Claim = {
    id: number;
    expense_date: string;
    amount: string;
    concept: string;
    merchant_name: string | null;
    paid_with: string;
    status: string;
    reimbursed_at: string | null;
    user: { name: string } | null;
    work_order: { number: string } | null;
    installation: {
        project_reference: string | null;
        site_name: string | null;
    } | null;
};

type Props = {
    claims: {
        data: Claim[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    counts: Record<string, number>;
    activeStatus: string;
    pendingReimbursement: number;
};

export default function ExpenseClaimsIndex({
    claims,
    counts,
    activeStatus,
    pendingReimbursement,
}: Props) {
    return (
        <>
            <Head title="Gastos comunicados" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-xl font-semibold">
                        Gastos comunicados
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Tickets enviados desde la app. No se contabilizan hasta
                        que los apruebas.
                    </p>
                </header>
                <nav className="grid grid-cols-2 border-y sm:grid-cols-4">
                    {Object.entries(statuses).map(([status, label]) => (
                        <Link
                            key={status}
                            href={`/expense-claims?status=${status}`}
                            aria-current={
                                activeStatus === status ? 'page' : undefined
                            }
                            className={`border-r p-4 last:border-0 ${activeStatus === status ? 'bg-muted' : ''}`}
                        >
                            <div className="text-sm text-muted-foreground">
                                {label}
                            </div>
                            <div className="mt-1 text-2xl font-semibold">
                                {counts[status] ?? 0}
                            </div>
                        </Link>
                    ))}
                </nav>
                {pendingReimbursement > 0 && (
                    <p className="text-sm">
                        Pendiente de reembolsar a empleados:{' '}
                        <strong>{money(pendingReimbursement)}</strong>
                    </p>
                )}
                <section className="overflow-x-auto">
                    <table className="w-full min-w-[48rem] text-sm">
                        <thead>
                            <tr className="border-b text-left text-muted-foreground">
                                <th className="py-2">Fecha</th>
                                <th>Empleado</th>
                                <th>Concepto</th>
                                <th>Trabajo</th>
                                <th>Pagado con</th>
                                <th className="text-right">Importe</th>
                            </tr>
                        </thead>
                        <tbody>
                            {claims.data.map((claim) => (
                                <tr key={claim.id} className="border-b">
                                    <td className="py-3">
                                        <Link
                                            href={`/expense-claims/${claim.id}`}
                                            className="font-medium underline underline-offset-2"
                                        >
                                            {shortDate(claim.expense_date)}
                                        </Link>
                                    </td>
                                    <td>{claim.user?.name ?? '—'}</td>
                                    <td>
                                        {concepts[claim.concept] ??
                                            claim.concept}
                                        <div className="text-xs text-muted-foreground">
                                            {claim.merchant_name}
                                        </div>
                                    </td>
                                    <td>
                                        {claim.work_order?.number ??
                                            claim.installation
                                                ?.project_reference ??
                                            claim.installation?.site_name ??
                                            '—'}
                                    </td>
                                    <td>
                                        {paidWith[claim.paid_with] ??
                                            claim.paid_with}
                                        {claim.status === 'approved' &&
                                            claim.paid_with === 'own_money' && (
                                                <Badge
                                                    variant="outline"
                                                    className="ml-2"
                                                >
                                                    {claim.reimbursed_at
                                                        ? 'Reembolsado'
                                                        : 'Por reembolsar'}
                                                </Badge>
                                            )}
                                    </td>
                                    <td className="text-right font-medium tabular-nums">
                                        {money(claim.amount)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {claims.data.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <ReceiptText className="size-6" />
                            No hay gastos en este estado.
                        </div>
                    )}
                </section>
                {(claims.prev_page_url || claims.next_page_url) && (
                    <div className="flex gap-2">
                        {claims.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={claims.prev_page_url}>
                                    Anteriores
                                </Link>
                            </Button>
                        )}
                        {claims.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={claims.next_page_url}>
                                    Siguientes
                                </Link>
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}
