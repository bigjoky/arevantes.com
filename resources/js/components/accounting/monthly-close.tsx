import { Form, Link, router } from '@inertiajs/react';
import { LockKeyhole, UnlockKeyhole } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type AccountingPeriod = {
    id: number;
    month: number;
    status: 'open' | 'closed';
    checklist: Record<string, boolean | number> | null;
    closure_notes: string | null;
    closed_at: string | null;
    closer: { name: string } | null;
    reopened_at: string | null;
    reopen_reason: string | null;
    reopener: { name: string } | null;
};
export type PeriodSummary = {
    journalEntries: number;
    unbalancedEntries: number;
    unpostedItems: number;
    unreconciledBankTransactions: number;
};

export function MonthlyClose({
    year,
    month,
    periods,
    summary,
    canManage,
    fiscalYearOpen,
    canCloseYear = false,
}: {
    year: number;
    month: number;
    periods: AccountingPeriod[];
    summary: PeriodSummary;
    canManage: boolean;
    fiscalYearOpen: boolean;
    canCloseYear?: boolean;
}) {
    const period = periods.find((item) => item.month === month);
    const isClosed = period?.status === 'closed';
    const hasExceptions =
        summary.unbalancedEntries > 0 ||
        summary.unpostedItems > 0 ||
        summary.unreconciledBankTransactions > 0;
    const periodLabel = `${year}-${String(month).padStart(2, '0')}`;

    return (
        <section
            id="cierre-mensual"
            className="grid scroll-mt-24 gap-4 rounded-lg border p-4"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div className="flex items-center gap-2">
                        <h2 className="font-semibold">Cierre mensual</h2>
                        <Badge variant={isClosed ? 'secondary' : 'outline'}>
                            {isClosed ? 'Cerrado' : 'Abierto'}
                        </Badge>
                    </div>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Revisa los avisos del mes y ciérralo para bloquear
                        cambios.
                    </p>
                </div>
                {canCloseYear && (
                    <Link
                        href="/company-fiscal"
                        className="text-sm text-primary hover:underline"
                    >
                        Cierre del ejercicio →
                    </Link>
                )}
                {period?.reopened_at && (
                    <p className="max-w-md text-xs text-muted-foreground">
                        Reabierto por {period.reopener?.name ?? 'desconocido'}{' '}
                        el {dateTime(period.reopened_at)}:{' '}
                        {period.reopen_reason}
                    </p>
                )}
            </div>
            <div className="flex flex-wrap gap-1">
                {Array.from({ length: 12 }, (_, index) => index + 1).map(
                    (value) => {
                        const item = periods.find(
                            (candidate) => candidate.month === value,
                        );

                        return (
                            <button
                                key={value}
                                type="button"
                                onClick={() =>
                                    router.get(
                                        '/accounting',
                                        {
                                            year,
                                            month: value,
                                            area: 'overview',
                                        },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    )
                                }
                                className={`rounded-md border px-3 py-1.5 text-xs font-medium transition-colors ${month === value ? 'border-primary bg-primary text-primary-foreground' : item?.status === 'closed' ? 'bg-muted text-muted-foreground' : 'hover:bg-muted'}`}
                            >
                                {monthName(value)}
                                {item?.status === 'closed' ? ' · cerrado' : ''}
                            </button>
                        );
                    },
                )}
            </div>
            <div className="grid gap-px overflow-hidden rounded-md border bg-border sm:grid-cols-2 lg:grid-cols-4">
                <CloseMetric label="Asientos" value={summary.journalEntries} />
                <CloseMetric
                    label="Sin contabilizar"
                    value={summary.unpostedItems}
                    exception={summary.unpostedItems > 0}
                />
                <CloseMetric
                    label="Descuadrados"
                    value={summary.unbalancedEntries}
                    exception={summary.unbalancedEntries > 0}
                />
                <CloseMetric
                    label="Movimientos bancarios pendientes"
                    value={summary.unreconciledBankTransactions}
                    exception={summary.unreconciledBankTransactions > 0}
                />
            </div>
            {isClosed ? (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className="rounded-md bg-muted/50 p-4 text-sm">
                        <p className="flex items-center gap-2 font-medium">
                            <LockKeyhole className="size-4" /> {periodLabel}{' '}
                            cerrado
                        </p>
                        <p className="mt-2 text-muted-foreground">
                            Cerrado por {period.closer?.name ?? 'desconocido'}{' '}
                            el{' '}
                            {period.closed_at
                                ? dateTime(period.closed_at)
                                : 'fecha desconocida'}
                            .
                        </p>
                        {period.closure_notes && (
                            <p className="mt-2">{period.closure_notes}</p>
                        )}
                    </div>
                    {canManage && (
                        <Form
                            action={`/accounting/periods/${year}/${month}/reopen`}
                            method="post"
                            className="grid gap-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-1">
                                        <Label htmlFor="reopen_reason">
                                            Motivo de la reapertura
                                        </Label>
                                        <Textarea
                                            id="reopen_reason"
                                            name="reopen_reason"
                                            required
                                            minLength={5}
                                            placeholder="Explica por qué hay que cambiar este mes"
                                        />
                                        {(errors.reopen_reason ||
                                            errors.period) && (
                                            <p className="text-xs text-destructive">
                                                {errors.reopen_reason ??
                                                    errors.period}
                                            </p>
                                        )}
                                    </div>
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        <UnlockKeyhole /> Reabrir mes
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </div>
            ) : canManage && fiscalYearOpen ? (
                <Form
                    action={`/accounting/periods/${year}/${month}/close`}
                    method="post"
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2 md:grid-cols-2">
                                <CloseCheck
                                    id="bank_reconciled"
                                    label="Conciliación bancaria revisada"
                                />
                                <CloseCheck
                                    id="receivables_reviewed"
                                    label="Cobros de clientes revisados"
                                />
                                <CloseCheck
                                    id="payables_reviewed"
                                    label="Pagos a proveedores revisados"
                                />
                                <CloseCheck
                                    id="tax_reviewed"
                                    label="Cuentas de impuestos revisadas"
                                />
                            </div>
                            <div className="grid gap-3 lg:grid-cols-[12rem_1fr_auto] lg:items-end">
                                <div className="grid gap-1">
                                    <Label htmlFor="confirmation">
                                        Escribe {periodLabel}
                                    </Label>
                                    <Input
                                        id="confirmation"
                                        name="confirmation"
                                        required
                                        placeholder={periodLabel}
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="closure_notes">
                                        Notas del cierre
                                    </Label>
                                    <Input
                                        id="closure_notes"
                                        name="closure_notes"
                                        placeholder="Opcional"
                                    />
                                </div>
                                <Button
                                    disabled={processing || hasExceptions}
                                    title={
                                        hasExceptions
                                            ? 'Resuelve los avisos antes de cerrar'
                                            : undefined
                                    }
                                >
                                    <LockKeyhole /> Cerrar mes
                                </Button>
                            </div>
                            {Object.keys(errors).length > 0 && (
                                <p className="text-sm text-destructive">
                                    {Object.values(errors)[0]}
                                </p>
                            )}
                            {hasExceptions && (
                                <p className="text-sm text-destructive">
                                    Antes de cerrar, contabiliza lo pendiente,
                                    corrige los descuadres y concilia el banco.
                                </p>
                            )}
                        </>
                    )}
                </Form>
            ) : (
                <p className="text-sm text-muted-foreground">
                    {fiscalYearOpen
                        ? 'Solo un administrador puede cerrar o reabrir meses.'
                        : 'El ejercicio está cerrado.'}
                </p>
            )}
        </section>
    );
}

function CloseMetric({
    label,
    value,
    exception = false,
}: {
    label: string;
    value: number;
    exception?: boolean;
}) {
    return (
        <div className="bg-background p-3">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p
                className={`mt-1 text-lg font-semibold ${exception ? 'text-destructive' : ''}`}
            >
                {value}
            </p>
        </div>
    );
}

function CloseCheck({ id, label }: { id: string; label: string }) {
    return (
        <label
            htmlFor={id}
            className="flex items-center gap-2 rounded-md border p-3 text-sm"
        >
            <Checkbox id={id} name={id} value="1" className="!min-h-0" />
            {label}
        </label>
    );
}

function dateTime(value: string) {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(value));
}
function monthName(month: number) {
    return new Intl.DateTimeFormat(undefined, { month: 'short' }).format(
        new Date(2026, month - 1, 1),
    );
}
