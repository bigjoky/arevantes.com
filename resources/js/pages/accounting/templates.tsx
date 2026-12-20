import '@/../css/accounting-mobile07.css';
import { Form, Head, usePage } from '@inertiajs/react';
import { CalendarClock, Play, Plus, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { entryNumber } from '@/lib/accounting/entry-number';
type Account = { code: string; name: string };
type Line = {
    account_code: string;
    side: 'debit' | 'credit';
    percentage: string;
};
type Template = {
    id: number;
    name: string;
    description: string | null;
    is_system: boolean;
    is_active: boolean;
    recurring_amount: string | null;
    recurrence: 'monthly' | 'quarterly' | 'yearly' | null;
    next_run_on: string | null;
    end_on: string | null;
    reversal_days: number | null;
    last_run_on: string | null;
    lines: (Line & { account: Account })[];
};
// System templates are seeded in English; show them in Spanish without touching stored data.
const systemTemplates: Record<string, [string, string]> = {
    'Bank fees': [
        'Comisiones bancarias',
        'Registra las comisiones cobradas por el banco.',
    ],
    'Capital contribution': [
        'Aportación de capital',
        'Aportación dineraria de los socios.',
    ],
    'Customer advance': [
        'Anticipo de cliente',
        'Anticipo cobrado antes de facturar.',
    ],
    'Supplier advance': [
        'Anticipo a proveedor',
        'Anticipo pagado antes de recibir la factura.',
    ],
    'Short-term loan received': [
        'Préstamo a corto plazo recibido',
        'Cobro de financiación a corto plazo.',
    ],
};
const recurrences: Record<string, string> = {
    monthly: 'Mensual',
    quarterly: 'Trimestral',
    yearly: 'Anual',
};
const runStatuses: Record<string, string> = {
    pending: 'Pendiente',
    posted: 'Contabilizado',
    reversed: 'Revertido',
    failed: 'Error',
    reversal_failed: 'Error al revertir',
};
const side = (value: 'debit' | 'credit') =>
    value === 'debit' ? 'Debe' : 'Haber';

function templateName(template: Pick<Template, 'name' | 'is_system'>) {
    return template.is_system
        ? (systemTemplates[template.name]?.[0] ?? template.name)
        : template.name;
}

function templateDescription(template: Template) {
    return template.is_system
        ? (systemTemplates[template.name]?.[1] ?? template.description)
        : template.description;
}

type RecurringRun = {
    id: number;
    scheduled_on: string;
    amount: string;
    reversal_due_on: string | null;
    status: string;
    failure_message: string | null;
    template: { name: string; is_system: boolean };
    journal_entry: { number: string } | null;
    reversal_entry: { number: string } | null;
};
export default function Templates({
    templates,
    accounts,
    recurringRuns,
}: {
    templates: Template[];
    accounts: Account[];
    recurringRuns: RecurringRun[];
}) {
    const page = usePage();
    const recurring =
        new URL(page.url, 'http://localhost').searchParams.get('tab') ===
        'recurring';
    const visibleTemplates = recurring
        ? templates.filter((template) => template.recurrence !== null)
        : templates;

    return (
        <>
            <Head title={recurring ? 'Asientos periódicos' : 'Plantillas'} />
            <PageShell mode="full" className="accounting-mobile07">
                <PageHeader
                    title={recurring ? 'Asientos periódicos' : 'Plantillas'}
                    description={
                        recurring
                            ? 'Asientos que se contabilizan solos cada mes, trimestre o año.'
                            : 'Asientos frecuentes listos para contabilizar con un importe.'
                    }
                    actions={
                        <>
                            <Form
                                action="/accounting/recurring/run"
                                method="post"
                            >
                                {({ processing }) => (
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        <RefreshCw /> Contabilizar vencidos
                                    </Button>
                                )}
                            </Form>
                            <TemplateDialog accounts={accounts} />
                        </>
                    }
                />
                <div className="divide-y border-y">
                    {visibleTemplates.map((t) => (
                        <section
                            key={t.id}
                            className="flex flex-wrap items-center justify-between gap-4 py-4"
                        >
                            <div>
                                <div className="flex items-center gap-2">
                                    <h2 className="font-medium">
                                        {templateName(t)}
                                    </h2>
                                    {t.is_system && (
                                        <Badge variant="outline">Sistema</Badge>
                                    )}
                                    {t.recurrence && (
                                        <Badge>
                                            {recurrences[t.recurrence]} ·{' '}
                                            {money(Number(t.recurring_amount))}
                                        </Badge>
                                    )}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    {templateDescription(t)}
                                </p>
                                <p className="mt-1 text-xs">
                                    {t.lines
                                        .map(
                                            (l) =>
                                                `${l.account_code} ${side(l.side)} ${Number(l.percentage)} %`,
                                        )
                                        .join(' · ')}
                                </p>
                                {t.recurrence && (
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Próximo: {shortDate(t.next_run_on!)}
                                        {t.reversal_days
                                            ? ` · se revierte a los ${t.reversal_days} día${t.reversal_days === 1 ? '' : 's'}`
                                            : ''}
                                        {t.end_on
                                            ? ` · termina el ${shortDate(t.end_on)}`
                                            : ''}
                                    </p>
                                )}
                            </div>
                            <div className="flex gap-1">
                                <ScheduleDialog template={t} />
                                <Execute template={t} />
                                {!t.is_system && (
                                    <Form
                                        action={`/accounting/templates/${t.id}`}
                                        method="delete"
                                    >
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Eliminar plantilla"
                                        >
                                            <Trash2 />
                                        </Button>
                                    </Form>
                                )}
                            </div>
                        </section>
                    ))}
                </div>
                <RecurringHistory runs={recurringRuns} />
            </PageShell>
        </>
    );
}

function ScheduleDialog({ template }: { template: Template }) {
    const [open, setOpen] = useState(false);
    const [recurrence, setRecurrence] = useState<string>(
        template.recurrence ?? 'monthly',
    );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" title="Programar periódico">
                    <CalendarClock /> Programar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Programar {templateName(template)}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    action={`/accounting/templates/${template.id}/schedule`}
                    method="patch"
                    className="grid gap-4"
                    onSuccess={() => setOpen(false)}
                >
                    {({ errors, processing }) => (
                        <>
                            <Field label="Frecuencia">
                                <Select
                                    name="recurrence"
                                    value={recurrence}
                                    onValueChange={setRecurrence}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="monthly">
                                            Mensual
                                        </SelectItem>
                                        <SelectItem value="quarterly">
                                            Trimestral
                                        </SelectItem>
                                        <SelectItem value="yearly">
                                            Anual
                                        </SelectItem>
                                        <SelectItem value="disabled">
                                            Sin programar
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </Field>
                            {recurrence !== 'disabled' && (
                                <>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field label="Importe">
                                            <Input
                                                name="recurring_amount"
                                                type="number"
                                                min="0.01"
                                                step="0.01"
                                                defaultValue={
                                                    template.recurring_amount ??
                                                    ''
                                                }
                                                required
                                            />
                                        </Field>
                                        <Field label="Próxima fecha">
                                            <Input
                                                name="next_run_on"
                                                type="date"
                                                defaultValue={dateInput(
                                                    template.next_run_on,
                                                )}
                                                required
                                            />
                                        </Field>
                                        <Field label="Fecha final (opcional)">
                                            <Input
                                                name="end_on"
                                                type="date"
                                                defaultValue={dateInput(
                                                    template.end_on,
                                                )}
                                            />
                                        </Field>
                                        <Field label="Revertir a los días">
                                            <Input
                                                name="reversal_days"
                                                type="number"
                                                min="1"
                                                max="365"
                                                defaultValue={
                                                    template.reversal_days ?? ''
                                                }
                                                placeholder="Vacío si es permanente"
                                            />
                                        </Field>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Con reversión, el asiento se anula solo
                                        pasados esos días (periodificación).
                                    </p>
                                </>
                            )}
                            {Object.keys(errors).length > 0 && (
                                <p className="text-sm text-destructive">
                                    {Object.values(errors)[0]}
                                </p>
                            )}
                            <Button disabled={processing}>Guardar</Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function RecurringHistory({ runs }: { runs: RecurringRun[] }) {
    return (
        <section className="overflow-x-auto">
            <div className="mb-3">
                <h2 className="font-semibold">Historial de periódicos</h2>
                <p className="text-sm text-muted-foreground">
                    Cada ejecución queda enlazada a su asiento y a su reversión.
                </p>
            </div>
            <table className="hidden w-full min-w-[48rem] text-sm lg:table">
                <thead>
                    <tr className="border-b text-left text-muted-foreground">
                        <th className="py-2">Fecha prevista</th>
                        <th>Plantilla</th>
                        <th className="text-right">Importe</th>
                        <th>Asiento</th>
                        <th>Reversión</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    {runs.map((run) => (
                        <tr key={run.id} className="border-b">
                            <td className="py-2">
                                {shortDate(run.scheduled_on)}
                            </td>
                            <td>{templateName(run.template)}</td>
                            <td className="text-right">
                                {money(Number(run.amount))}
                            </td>
                            <td className="font-mono text-xs">
                                {entryNumber(run.journal_entry?.number)}
                            </td>
                            <td className="font-mono text-xs">
                                {(run.reversal_entry &&
                                    entryNumber(run.reversal_entry.number)) ??
                                    (run.reversal_due_on
                                        ? `Prevista ${shortDate(run.reversal_due_on)}`
                                        : '—')}
                            </td>
                            <td>
                                <Badge
                                    variant={
                                        run.status.includes('failed')
                                            ? 'destructive'
                                            : 'outline'
                                    }
                                    title={run.failure_message ?? undefined}
                                >
                                    {runStatuses[run.status] ?? run.status}
                                </Badge>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <div className="grid gap-3 lg:hidden">
                {runs.map((run) => (
                    <article
                        key={run.id}
                        className="grid gap-2 rounded-lg border p-4 text-sm"
                    >
                        <strong>
                            {templateName(run.template)} ·{' '}
                            {shortDate(run.scheduled_on)}
                        </strong>
                        <span>Importe: {money(Number(run.amount))}</span>
                        <span>
                            Asiento: {entryNumber(run.journal_entry?.number)}
                        </span>
                        <span>
                            Reversión:{' '}
                            {(run.reversal_entry &&
                                entryNumber(run.reversal_entry.number)) ??
                                (run.reversal_due_on
                                    ? `Prevista ${shortDate(run.reversal_due_on)}`
                                    : '—')}
                        </span>
                        <Badge
                            variant={
                                run.status.includes('failed')
                                    ? 'destructive'
                                    : 'outline'
                            }
                            title={run.failure_message ?? undefined}
                        >
                            {runStatuses[run.status] ?? run.status}
                        </Badge>
                        {run.failure_message && (
                            <span role="alert">{run.failure_message}</span>
                        )}
                    </article>
                ))}
            </div>
            {runs.length === 0 && (
                <p className="border-b py-8 text-center text-sm text-muted-foreground">
                    Todavía no se ha ejecutado ningún periódico.
                </p>
            )}
        </section>
    );
}
function Execute({ template }: { template: Template }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Play /> Usar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{templateName(template)}</DialogTitle>
                </DialogHeader>
                <Form
                    action={`/accounting/templates/${template.id}/execute`}
                    method="post"
                    className="grid gap-4"
                    onSuccess={() => setOpen(false)}
                >
                    <Field label="Fecha">
                        <Input
                            name="entry_date"
                            type="date"
                            defaultValue={new Date().toISOString().slice(0, 10)}
                            required
                        />
                    </Field>
                    <Field label="Importe">
                        <Input
                            name="amount"
                            type="number"
                            min="0.01"
                            step="0.01"
                            required
                        />
                    </Field>
                    <Field label="Descripción">
                        <Input
                            name="description"
                            defaultValue={templateName(template)}
                            required
                        />
                    </Field>
                    <Button>Contabilizar asiento</Button>
                </Form>
            </DialogContent>
        </Dialog>
    );
}
function TemplateDialog({ accounts }: { accounts: Account[] }) {
    const [open, setOpen] = useState(false);
    const [lines, setLines] = useState<Line[]>([
        { account_code: '', side: 'debit', percentage: '100' },
        { account_code: '', side: 'credit', percentage: '100' },
    ]);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Plus /> Nueva plantilla
                </Button>
            </DialogTrigger>
            <DialogContent className="max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Nueva plantilla</DialogTitle>
                </DialogHeader>
                <Form
                    action="/accounting/templates"
                    method="post"
                    className="grid gap-4"
                    onSuccess={() => setOpen(false)}
                >
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Nombre">
                            <Input name="name" required />
                        </Field>
                        <Field label="Descripción">
                            <Input name="description" />
                        </Field>
                    </div>
                    <div className="grid gap-2">
                        {lines.map((line, i) => (
                            <div
                                key={i}
                                className="grid grid-cols-[1fr_8rem_7rem_2.5rem] gap-2"
                            >
                                <Select
                                    name={`lines[${i}][account_code]`}
                                    value={line.account_code}
                                    onValueChange={(v) =>
                                        setLines((x) =>
                                            x.map((l, j) =>
                                                j === i
                                                    ? { ...l, account_code: v }
                                                    : l,
                                            ),
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Cuenta" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {accounts.map((a) => (
                                            <SelectItem
                                                key={a.code}
                                                value={a.code}
                                            >
                                                {a.code} · {a.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select
                                    name={`lines[${i}][side]`}
                                    value={line.side}
                                    onValueChange={(v: 'debit' | 'credit') =>
                                        setLines((x) =>
                                            x.map((l, j) =>
                                                j === i ? { ...l, side: v } : l,
                                            ),
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="debit">
                                            Debe
                                        </SelectItem>
                                        <SelectItem value="credit">
                                            Haber
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <Input
                                    name={`lines[${i}][percentage]`}
                                    type="number"
                                    step="0.0001"
                                    value={line.percentage}
                                    onChange={(e) =>
                                        setLines((x) =>
                                            x.map((l, j) =>
                                                j === i
                                                    ? {
                                                          ...l,
                                                          percentage:
                                                              e.target.value,
                                                      }
                                                    : l,
                                            ),
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    onClick={() =>
                                        setLines((x) =>
                                            x.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        ))}
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            setLines((x) => [
                                ...x,
                                {
                                    account_code: '',
                                    side: 'debit',
                                    percentage: '100',
                                },
                            ])
                        }
                    >
                        <Plus /> Añadir línea
                    </Button>
                    <Button>Crear plantilla</Button>
                </Form>
            </DialogContent>
        </Dialog>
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
        <div className="grid gap-1">
            <Label>{label}</Label>
            {children}
        </div>
    );
}
function dateInput(value: string | null) {
    return value?.slice(0, 10) ?? '';
}
function shortDate(value: string) {
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'short' }).format(
        new Date(`${value.slice(0, 10)}T00:00:00`),
    );
}
function money(value: number) {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: 'EUR',
    }).format(value);
}
