import { Link } from '@inertiajs/react';

export type PartyBalance = {
    id: number;
    kind: string;
    name: string;
    accountCode: string;
    ledgerBalance: number;
    outstanding: number;
    current: number;
    days30: number;
    days60: number;
    days90: number;
    older: number;
};

export function ThirdPartyBalances({
    year,
    customers,
    suppliers,
}: {
    year: number;
    customers: PartyBalance[];
    suppliers: PartyBalance[];
}) {
    return (
        <div className="grid gap-8">
            <PartyTable title="Clientes" year={year} rows={customers} />
            <PartyTable title="Proveedores" year={year} rows={suppliers} />
        </div>
    );
}
function PartyTable({
    title,
    year,
    rows,
}: {
    title: string;
    year: number;
    rows: PartyBalance[];
}) {
    return (
        <section className="overflow-x-auto">
            <h2 className="mb-3 text-base font-semibold">{title}</h2>
            <table className="hidden w-full min-w-[70rem] text-sm lg:table">
                <thead>
                    <tr className="border-b text-left text-muted-foreground">
                        <th className="py-2">Cuenta</th>
                        <th>Tercero</th>
                        <th className="text-right">Saldo contable</th>
                        <th className="text-right">Pendiente</th>
                        <th className="text-right">No vencido</th>
                        <th className="text-right">1–30</th>
                        <th className="text-right">31–60</th>
                        <th className="text-right">61–90</th>
                        <th className="text-right">90+</th>
                        <th className="text-right">Diferencia</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={`${row.kind}-${row.id}`} className="border-b">
                            <td className="py-2">
                                <Link
                                    className="font-mono text-primary hover:underline"
                                    href={`/accounting?area=reports&view=ledger&year=${year}&account=${row.accountCode}`}
                                >
                                    {row.accountCode}
                                </Link>
                            </td>
                            <td className="font-medium">{row.name}</td>
                            <td className="text-right">
                                {money(row.ledgerBalance)}
                            </td>
                            <td className="text-right font-medium">
                                {money(row.outstanding)}
                            </td>
                            <td className="text-right">{money(row.current)}</td>
                            <td className="text-right">{money(row.days30)}</td>
                            <td className="text-right">{money(row.days60)}</td>
                            <td className="text-right">{money(row.days90)}</td>
                            <td className="text-right">{money(row.older)}</td>
                            <td
                                className={`text-right ${Math.abs(row.ledgerBalance - row.outstanding) >= 0.01 ? 'text-destructive' : 'text-muted-foreground'}`}
                            >
                                {money(row.ledgerBalance - row.outstanding)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <div className="grid gap-3 lg:hidden">
                {rows.map((row) => (
                    <article
                        key={`${row.kind}-${row.id}`}
                        className="grid min-w-0 gap-2 rounded-lg border p-4 text-sm"
                    >
                        <Link
                            className="min-h-11 font-semibold text-primary"
                            href={`/accounting?area=reports&view=ledger&year=${year}&account=${row.accountCode}`}
                        >
                            {row.accountCode} · {row.name}
                        </Link>
                        <span>Saldo contable: {money(row.ledgerBalance)}</span>
                        <span>Pendiente: {money(row.outstanding)}</span>
                        <span>No vencido: {money(row.current)}</span>
                        <span>1–30: {money(row.days30)}</span>
                        <span>31–60: {money(row.days60)}</span>
                        <span>61–90: {money(row.days90)}</span>
                        <span>90+: {money(row.older)}</span>
                        <span>
                            Diferencia:{' '}
                            {money(row.ledgerBalance - row.outstanding)}
                        </span>
                    </article>
                ))}
            </div>
            {rows.length === 0 && (
                <p className="py-6 text-center text-sm text-muted-foreground">
                    {title === 'Clientes'
                        ? 'Sin clientes con saldo pendiente.'
                        : 'Sin proveedores con saldo pendiente.'}
                </p>
            )}
        </section>
    );
}

function money(value: number) {
    return new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR',
    }).format(value);
}
