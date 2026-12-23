import '@/../css/finance-mobile.css';
import { Link, router, usePage } from '@inertiajs/react';
import {
    CreditCard,
    FileSearch,
    Landmark,
    ListPlus,
    Link2,
    Pencil,
    Plus,
    RefreshCw,
    Trash2,
    Upload,
    WalletCards,
} from 'lucide-react';
import { useState } from 'react';
import type { ReconciliationDetails } from '@/components/banking/reconciliation-workspace';
import Form from '@/components/finance/protected-form';
import { TableViewport } from '@/components/page-shell';
import type { PaginationLink } from '@/components/page-shell';
import Dialog from '@/components/projects/protected-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DialogContent,
    DialogDescription,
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
import { Textarea } from '@/components/ui/textarea';
type Account = {
    id: number;
    name: string;
    bank_name: string | null;
    iban: string | null;
    currency: string;
    opening_balance: string;
    is_active: boolean;
    balance: number;
    ledger_account?: { code: string } | null;
};
type Candidate = {
    value: string;
    label: string;
    reference_match: boolean;
    creates_payment: boolean;
    confidence: number;
};
type LedgerAccount = { id: number; code: string; name: string; type: string };
type RuleSuggestion = {
    rule_id: number;
    rule_name: string;
    rule_version: number;
    confidence: number;
    ledger_account: { id: number; code: string; name: string };
    conflict: boolean;
    alternatives: {
        rule_id: number;
        rule_name: string;
        confidence: number;
        account_code: string;
        account_name: string;
    }[];
    explanation: string;
};
type ReconciliationRule = {
    id: number;
    name: string;
    priority: number;
    direction: 'any' | 'in' | 'out';
    match_field: 'description' | 'reference' | 'either';
    match_operator: 'contains' | 'starts_with' | 'exact';
    pattern: string;
    min_amount: string | null;
    max_amount: string | null;
    confidence: number;
    is_active: boolean;
    application_count: number;
    current_version: number;
    ledger_account: { id: number; code: string; name: string };
    versions: {
        id: number;
        version: number;
        snapshot: Record<string, string | number | boolean | null>;
        change_reason: string;
        created_at: string;
        changer: { name: string } | null;
    }[];
};
type RulePreview = {
    pending: number;
    scanned: number;
    truncated: boolean;
    matched: number;
    conflicts: number;
    eligibleByConfidence: Record<string, number>;
    byRule: { rule_id: number; name: string; matched: number }[];
    details: (RuleSuggestion & {
        transaction_id: number;
        booked_on: string;
        description: string;
        reference: string | null;
        amount: number;
    })[];
};
type RuleRun = {
    id: number;
    status: string;
    minimum_confidence: number;
    matched_count: number;
    skipped_count: number;
    failed_count: number;
    completed_at: string | null;
    created_at: string;
    triggered_by: { name: string } | null;
    reversed_by: { name: string } | null;
    reversed_at: string | null;
    reversal_reason: string | null;
    posting_count: number;
    can_reverse: boolean;
};
type LiabilityAccount = { id: number; code: string; name: string };
type FinancialProduct = {
    id: number;
    bank_account_id: number;
    shared_credit_facility_id: number | null;
    ledger_account_id: number | null;
    type: 'credit_card' | 'debit_card' | 'credit_facility';
    name: string;
    provider: string | null;
    currency: string;
    identifier_last_four: string | null;
    contract_reference: string | null;
    credit_limit: string;
    used_amount: string;
    available_amount: number;
    utilization: number;
    annual_interest_rate: string | null;
    annual_fee: string;
    billing_day: number | null;
    payment_day: number | null;
    starts_on: string | null;
    expires_on: string | null;
    notes: string | null;
    is_active: boolean;
    expires_soon: boolean;
    expired: boolean;
    next_closing_on: string | null;
    next_payment_on: string | null;
    payment_bank_account: { id: number; name: string } | null;
    bank_account: { name: string };
    ledger_account: { code: string; name: string } | null;
    shared_credit_facility: {
        id: number;
        name: string;
        credit_limit: string;
        used_amount: string;
        currency: string;
    } | null;
    linked_cards: { id: number; name: string; used_amount: string }[];
};
type ProductSummary = {
    currency: string;
    limit: number;
    used: number;
    available: number;
};
type StatementImport = {
    id: number;
    filename: string;
    format: string;
    source_account: string | null;
    period_from: string | null;
    period_to: string | null;
    opening_balance: string | null;
    closing_balance: string | null;
    created_transactions: number;
    duplicate_transactions: number;
    control_valid: boolean | null;
    transactions_count: number;
    pending_transactions_count: number;
    processed_transactions_count: number;
    can_rollback: boolean;
    rolled_back_at: string | null;
    rollback_reason: string | null;
    user: { name: string } | null;
    rolled_back_by: { name: string } | null;
    created_at: string;
};
type StatementPreview = {
    filename: string;
    format: 'csv' | 'norma43';
    total: number;
    created: number;
    duplicates: number;
    period_from: string | null;
    period_to: string | null;
    opening_balance: number | null;
    closing_balance: number | null;
    control_valid: boolean | null;
    source_account: {
        entity: string;
        office: string;
        account: string;
    } | null;
    sample: {
        booked_on: string;
        value_on: string | null;
        amount: number;
        reference: string | null;
        description: string;
        status: 'new' | 'duplicate';
    }[];
};
type BankControl = {
    periodTo: string;
    statementBalance: number;
    calculatedBankBalance: number;
    ledgerBalance: number;
    statementDifference: number;
    accountingDifference: number;
    matchesStatement: boolean;
    matchesAccounting: boolean;
};
type Transaction = {
    reconciliation_details?: ReconciliationDetails;
    id: number;
    booked_on: string;
    value_on: string | null;
    amount: string;
    reference: string | null;
    description: string;
    status: string;
    candidates: Candidate[];
    match_quality: 'ready' | 'review' | 'unmatched' | 'completed';
    recommended_candidate: Candidate | null;
    rule_suggestion: RuleSuggestion | null;
    risk_flags: {
        code: string;
        label: string;
        severity: 'high' | 'medium';
    }[];
    reconciliation: {
        id: number;
        method: string;
        reconciled_at: string;
    } | null;
    posting: {
        id: number;
        reversed_at: string | null;
        counterpart: { code: string; name: string } | null;
        allocation_data:
            | {
                  account_id: number;
                  code: string;
                  name: string;
                  amount: number;
              }[]
            | null;
    } | null;
    transfer: { id: number; reversed_at: string | null } | null;
};
type TransactionPage = {
    data: Transaction[];
    links: PaginationLink[];
    total: number;
    current_page: number;
};
export type BankingPageProps = {
    accounts: Account[];
    selectedAccount: Account | null;
    transactions: TransactionPage;
    imports: StatementImport[];
    ledgerAccounts: LedgerAccount[];
    liabilityAccounts: LiabilityAccount[];
    products: FinancialProduct[];
    productSummary: ProductSummary[];
    control: BankControl | null;
    summary: {
        pending: number;
        reconciled: number;
        pendingAmount: number;
        stale: number;
        missingReference: number;
        unusualAmount: number;
        medianAmount: number;
    };
    filters: { search: string; status: string; from: string; to: string };
    reconciliationRules: ReconciliationRule[];
    rulePreview: RulePreview | null;
    ruleRuns: RuleRun[];
};

export function StatementImportPanel({ account }: { account: Account }) {
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<StatementPreview | null>(null);
    const [previewing, setPreviewing] = useState(false);
    const [importing, setImporting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [acceptMismatch, setAcceptMismatch] = useState(false);
    const [inputVersion, setInputVersion] = useState(0);

    const previewStatement = async () => {
        if (!file || previewing) {
            return;
        }

        setPreviewing(true);
        setPreview(null);
        setError(null);
        setAcceptMismatch(false);

        try {
            const body = new FormData();
            body.append('statement', file);
            const token = document
                .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.getAttribute('content');
            const response = await fetch(
                `/banking/accounts/${account.id}/import/preview`,
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
                    },
                    body,
                },
            );

            if (
                response.status === 419 ||
                response.status === 401 ||
                response.redirected
            ) {
                throw new Error(
                    'Your session has expired. Reload the page before previewing the statement.',
                );
            }

            if (
                !response.headers
                    .get('content-type')
                    ?.includes('application/json')
            ) {
                throw new Error(
                    'The bank preview returned an invalid response. Please try again or contact support.',
                );
            }

            const payload = (await response.json()) as
                | StatementPreview
                | { message?: string; errors?: Record<string, string[]> };

            if (!response.ok) {
                const validation =
                    'errors' in payload
                        ? Object.values(payload.errors ?? {}).flat()[0]
                        : undefined;

                throw new Error(
                    validation ||
                        ('message' in payload ? payload.message : undefined) ||
                        'The statement could not be previewed.',
                );
            }

            setPreview(payload as StatementPreview);
        } catch (reason) {
            setError(
                reason instanceof Error
                    ? reason.message
                    : 'The statement could not be previewed.',
            );
        } finally {
            setPreviewing(false);
        }
    };

    const importStatement = () => {
        if (
            !file ||
            !preview ||
            preview.created === 0 ||
            (preview.control_valid === false && !acceptMismatch)
        ) {
            return;
        }

        router.post(
            `/banking/accounts/${account.id}/import`,
            { statement: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setImporting(true),
                onFinish: () => setImporting(false),
                onSuccess: () => {
                    setFile(null);
                    setPreview(null);
                    setError(null);
                    setAcceptMismatch(false);
                    setInputVersion((current) => current + 1);
                },
                onError: (errors) =>
                    setError(
                        String(
                            errors.statement ??
                                'El extracto ha cambiado y no se ha podido importar.',
                        ),
                    ),
            },
        );
    };

    return (
        <div className="grid gap-3 rounded-md border bg-muted/20 p-3">
            <div>
                <div className="text-sm font-medium">
                    Comprobar el extracto antes de importarlo
                </div>
                <div className="text-xs text-muted-foreground">
                    Revisa el archivo y los movimientos repetidos antes de
                    guardar nada.
                </div>
            </div>
            <div className="flex flex-wrap items-end gap-3">
                <div className="grid min-w-64 flex-1 gap-2">
                    <Label htmlFor={`statement-${account.id}`}>
                        Extracto en CSV o Norma 43
                    </Label>
                    <Input
                        key={inputVersion}
                        id={`statement-${account.id}`}
                        type="file"
                        accept=".csv,.txt,.n43,.aeb,text/csv,text/plain"
                        onChange={(event) => {
                            setFile(event.target.files?.[0] ?? null);
                            setPreview(null);
                            setError(null);
                            setAcceptMismatch(false);
                        }}
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={!file || previewing || importing}
                    onClick={() => void previewStatement()}
                >
                    <FileSearch />
                    {previewing ? 'Comprobando…' : 'Comprobar'}
                </Button>
            </div>
            {error && <p className="text-sm text-destructive">{error}</p>}
            {preview && (
                <div className="grid gap-3 border-t pt-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div className="text-sm font-medium">
                                {preview.filename}
                            </div>
                            <div className="text-xs text-muted-foreground">
                                {preview.format === 'norma43'
                                    ? 'Norma 43'
                                    : 'CSV'}
                                {preview.period_from && preview.period_to
                                    ? ` · ${date(preview.period_from)} – ${date(preview.period_to)}`
                                    : ''}
                                {preview.source_account
                                    ? ` · ${preview.source_account.entity}-${preview.source_account.office}-${preview.source_account.account.slice(-4)}`
                                    : ''}
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Badge variant="outline">
                                {preview.total} filas
                            </Badge>
                            <Badge>{preview.created} nuevos</Badge>
                            <Badge variant="secondary">
                                {preview.duplicates} ya importados
                            </Badge>
                        </div>
                    </div>
                    {preview.opening_balance !== null && (
                        <div className="grid grid-cols-2 rounded-md border sm:grid-cols-3">
                            <Metric
                                label="Saldo inicial"
                                value={money(
                                    preview.opening_balance,
                                    account.currency,
                                )}
                            />
                            <Metric
                                label="Saldo final"
                                value={money(
                                    preview.closing_balance ?? 0,
                                    account.currency,
                                )}
                            />
                            <Metric
                                label="Control de Norma 43"
                                value={
                                    preview.control_valid
                                        ? 'Correcto'
                                        : 'No cuadra'
                                }
                            />
                        </div>
                    )}
                    {preview.sample.length > 0 && (
                        <TableViewport>
                            <table className="w-full min-w-[38rem] text-xs">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="py-2">Fecha</th>
                                        <th>Concepto</th>
                                        <th>Referencia</th>
                                        <th className="text-right">Importe</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {preview.sample.map((movement, index) => (
                                        <tr
                                            key={`${movement.booked_on}-${movement.reference}-${index}`}
                                            className="border-b"
                                        >
                                            <td className="py-2">
                                                {date(movement.booked_on)}
                                            </td>
                                            <td className="max-w-64 truncate">
                                                {movement.description}
                                            </td>
                                            <td>{movement.reference || '—'}</td>
                                            <td className="text-right font-mono">
                                                {money(
                                                    movement.amount,
                                                    account.currency,
                                                )}
                                            </td>
                                            <td>
                                                <Badge
                                                    variant={
                                                        movement.status ===
                                                        'new'
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {movement.status === 'new'
                                                        ? 'Nuevo'
                                                        : 'Ya importado'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </TableViewport>
                    )}
                    {preview.control_valid === false && (
                        <label className="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm">
                            <Checkbox
                                checked={acceptMismatch}
                                onCheckedChange={(checked) =>
                                    setAcceptMismatch(checked === true)
                                }
                            />
                            <span>
                                Los totales de Norma 43 no cuadran con su
                                registro de control. He revisado la diferencia y
                                quiero importarlo de todos modos.
                            </span>
                        </label>
                    )}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-xs text-muted-foreground">
                            Al importar se vuelven a comprobar los repetidos y
                            los totales, por si algo ha cambiado.
                        </p>
                        <Button
                            type="button"
                            disabled={
                                importing ||
                                preview.created === 0 ||
                                (preview.control_valid === false &&
                                    !acceptMismatch)
                            }
                            onClick={importStatement}
                        >
                            <Upload />
                            {importing ? (
                                'Importando…'
                            ) : preview.created === 0 ? (
                                'No hay nada nuevo que importar'
                            ) : (
                                <>Importar {preview.created} movimientos</>
                            )}
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}

export function ImportRollbackDialog({
    statementImport,
}: {
    statementImport: StatementImport;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="ghost">
                    <Trash2 /> Deshacer importación
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Deshacer la importación del extracto
                    </DialogTitle>
                    <DialogDescription>
                        Se eliminarán los {statementImport.transactions_count}{' '}
                        movimientos por revisar creados desde{' '}
                        {statementImport.filename}. La importación y el motivo
                        quedan registrados.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={`/banking/imports/${statementImport.id}`}
                    method="delete"
                    className="grid gap-4"
                    onSuccess={() => setOpen(false)}
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label
                                    htmlFor={`rollback-${statementImport.id}`}
                                >
                                    Motivo
                                </Label>
                                <Textarea
                                    id={`rollback-${statementImport.id}`}
                                    name="reason"
                                    placeholder="Por ejemplo: elegí la cuenta bancaria equivocada"
                                    required
                                />
                                {errors.reason && (
                                    <p className="text-sm text-destructive">
                                        {errors.reason}
                                    </p>
                                )}
                            </div>
                            <Button variant="destructive" disabled={processing}>
                                <Trash2 /> Eliminar los movimientos por revisar
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

const matchFields: Record<string, string> = {
    either: 'concepto o referencia',
    description: 'concepto',
    reference: 'referencia',
};
const matchOperators: Record<string, string> = {
    contains: 'contiene',
    starts_with: 'empieza por',
    exact: 'es exactamente',
};
const runStatus: Record<string, string> = {
    running: 'En curso',
    completed: 'Terminada',
    completed_with_errors: 'Terminada con errores',
    reversed: 'Deshecha',
};

export function ReconciliationRules({
    account,
    ledgerAccounts,
    rules,
    preview,
    runs,
}: {
    account: Account;
    ledgerAccounts: LedgerAccount[];
    rules: ReconciliationRule[];
    preview: RulePreview;
    runs: RuleRun[];
}) {
    const [minimumConfidence, setMinimumConfidence] = useState('95');
    const eligibleMatches =
        preview.eligibleByConfidence[minimumConfidence] ?? 0;

    return (
        <details className="rounded-md border" open={rules.length === 0}>
            <summary className="flex cursor-pointer list-none flex-wrap items-center justify-between gap-3 px-4 py-3">
                <div>
                    <div className="text-sm font-semibold">
                        Reglas de contabilización
                    </div>
                    <div className="text-xs font-normal text-muted-foreground">
                        {rules.filter((rule) => rule.is_active).length} activas
                        · {preview.matched} de {preview.pending} movimientos por
                        revisar encajan con una regla
                        {preview.conflicts > 0 && (
                            <>
                                {' '}
                                · {preview.conflicts} bloqueados por varias
                                reglas
                            </>
                        )}
                    </div>
                </div>
                <Badge variant={preview.matched ? 'secondary' : 'outline'}>
                    Encajan · {preview.matched} movimientos
                </Badge>
            </summary>
            <div className="grid gap-5 border-t p-4 xl:grid-cols-[minmax(0,1.4fr)_minmax(19rem,0.6fr)]">
                <div className="grid gap-4">
                    <Form
                        action={`/banking/accounts/${account.id}/rules`}
                        method="post"
                        className="grid gap-3 rounded-md border bg-muted/20 p-3 md:grid-cols-2 xl:grid-cols-4"
                    >
                        <div className="grid gap-2 xl:col-span-2">
                            <Label>Nombre de la regla</Label>
                            <Input
                                name="name"
                                placeholder="Comisiones bancarias mensuales"
                                required
                            />
                        </div>
                        <div className="grid gap-2 xl:col-span-2">
                            <Label>Contabilizar en la cuenta</Label>
                            <Select name="ledger_account_id" required>
                                <SelectTrigger>
                                    <SelectValue placeholder="Elige una cuenta contable" />
                                </SelectTrigger>
                                <SelectContent>
                                    {ledgerAccounts.map((ledger) => (
                                        <SelectItem
                                            key={ledger.id}
                                            value={String(ledger.id)}
                                        >
                                            {ledger.code} · {ledger.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>Buscar en</Label>
                            <Select name="match_field" defaultValue="either">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="either">
                                        Concepto o referencia
                                    </SelectItem>
                                    <SelectItem value="description">
                                        Concepto
                                    </SelectItem>
                                    <SelectItem value="reference">
                                        Referencia
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>Condición</Label>
                            <Select
                                name="match_operator"
                                defaultValue="contains"
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="contains">
                                        Contiene
                                    </SelectItem>
                                    <SelectItem value="starts_with">
                                        Empieza por
                                    </SelectItem>
                                    <SelectItem value="exact">
                                        Texto exacto
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2 xl:col-span-2">
                            <Label>Texto que buscar</Label>
                            <Input
                                name="pattern"
                                placeholder="COMISION MANTENIMIENTO"
                                minLength={3}
                                required
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label>Tipo de movimiento</Label>
                            <Select name="direction" defaultValue="out">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="out">Cargos</SelectItem>
                                    <SelectItem value="in">Abonos</SelectItem>
                                    <SelectItem value="any">
                                        Cargos y abonos
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <Field
                            label="Importe mínimo"
                            name="min_amount"
                            type="number"
                        />
                        <Field
                            label="Importe máximo"
                            name="max_amount"
                            type="number"
                        />
                        <Field
                            label="Prioridad"
                            name="priority"
                            type="number"
                            value="100"
                        />
                        <Field
                            label="Confianza (%)"
                            name="confidence"
                            type="number"
                            value="95"
                        />
                        <input type="hidden" name="is_active" value="1" />
                        <Button className="self-end xl:col-span-4 xl:justify-self-start">
                            <ListPlus /> Crear regla y ver qué encaja
                        </Button>
                    </Form>

                    <div className="grid gap-2">
                        {rules.map((rule) => {
                            const matched =
                                preview.byRule.find(
                                    (item) => item.rule_id === rule.id,
                                )?.matched ?? 0;

                            return (
                                <div
                                    key={rule.id}
                                    className="grid gap-3 rounded-md border p-3 text-sm"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium">
                                                    {rule.name}
                                                </span>
                                                <Badge
                                                    variant={
                                                        rule.is_active
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                >
                                                    {rule.is_active
                                                        ? `${matched} now`
                                                        : 'Inactiva'}
                                                </Badge>
                                                <Badge variant="outline">
                                                    v{rule.current_version}
                                                </Badge>
                                            </div>
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                Prioridad {rule.priority} ·{' '}
                                                {rule.direction === 'out'
                                                    ? 'cargos'
                                                    : rule.direction === 'in'
                                                      ? 'abonos'
                                                      : 'cargos y abonos'}{' '}
                                                ·{' '}
                                                {matchFields[rule.match_field]}{' '}
                                                {
                                                    matchOperators[
                                                        rule.match_operator
                                                    ]
                                                }{' '}
                                                “{rule.pattern}” →{' '}
                                                <span className="font-mono">
                                                    {rule.ledger_account.code}
                                                </span>{' '}
                                                {rule.ledger_account.name} ·{' '}
                                                {rule.confidence}% de confianza
                                                · usada {rule.application_count}{' '}
                                                veces
                                            </div>
                                        </div>
                                        <RuleGovernance
                                            rule={rule}
                                            ledgerAccounts={ledgerAccounts}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                        {rules.length === 0 && (
                            <div className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
                                Aún no hay reglas. Crea una muy concreta y
                                comprueba qué movimientos encajan antes de
                                aplicarla.
                            </div>
                        )}
                    </div>

                    {preview.details.length > 0 && (
                        <details className="rounded-md border">
                            <summary className="cursor-pointer px-3 py-2 text-sm font-medium">
                                Movimientos que encajan ·{' '}
                                {preview.details.length}
                                {preview.details.length <
                                preview.matched + preview.conflicts
                                    ? ' mostrados'
                                    : ''}
                            </summary>
                            <TableViewport className="border-t">
                                <table className="w-full min-w-[48rem] text-xs">
                                    <thead>
                                        <tr className="border-b text-left text-muted-foreground">
                                            <th className="py-2">Fecha</th>
                                            <th>Movimiento</th>
                                            <th className="text-right">
                                                Importe
                                            </th>
                                            <th>Regla aplicable</th>
                                            <th>Cuenta contable</th>
                                            <th>Resultado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {preview.details.map((item) => (
                                            <tr
                                                key={item.transaction_id}
                                                className="border-b align-top"
                                            >
                                                <td className="py-2">
                                                    {date(item.booked_on)}
                                                </td>
                                                <td>
                                                    <div className="max-w-xs font-medium">
                                                        {item.description}
                                                    </div>
                                                    <div className="font-mono text-muted-foreground">
                                                        {item.reference || '—'}
                                                    </div>
                                                </td>
                                                <td className="text-right font-medium">
                                                    {money(
                                                        item.amount,
                                                        account.currency,
                                                    )}
                                                </td>
                                                <td>
                                                    {item.rule_name} ·{' '}
                                                    {item.confidence}%
                                                </td>
                                                <td>
                                                    <span className="font-mono">
                                                        {
                                                            item.ledger_account
                                                                .code
                                                        }
                                                    </span>{' '}
                                                    {item.ledger_account.name}
                                                </td>
                                                <td>
                                                    {item.conflict ? (
                                                        <div>
                                                            <Badge variant="destructive">
                                                                Bloqueado:
                                                                varias reglas
                                                            </Badge>
                                                            <div className="mt-1 text-muted-foreground">
                                                                {item.alternatives
                                                                    .map(
                                                                        (
                                                                            alternative,
                                                                        ) =>
                                                                            `${alternative.rule_name} → ${alternative.account_code}`,
                                                                    )
                                                                    .join(', ')}
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        <Badge variant="secondary">
                                                            Listo para
                                                            contabilizar
                                                        </Badge>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </TableViewport>
                        </details>
                    )}
                </div>

                <div className="grid content-start gap-4">
                    <div className="rounded-md border p-4">
                        <div className="font-medium">Aplicar las reglas</div>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Solo se contabilizan los movimientos por revisar que
                            llegan a la confianza elegida. Queda registrado qué
                            regla se usó y quién la aplicó.
                        </p>
                        {preview.truncated && (
                            <p className="mt-2 text-xs text-amber-700 dark:text-amber-400">
                                Se han comprobado {preview.scanned} movimientos.
                                Aplica las reglas por tandas y revisa cada
                                resultado.
                            </p>
                        )}
                        {preview.conflicts > 0 && (
                            <p className="mt-2 text-xs text-destructive">
                                {preview.conflicts} movimientos encajan con
                                reglas de cuentas distintas. Quedan bloqueados
                                hasta que concretes o quites alguna regla.
                            </p>
                        )}
                        <Form
                            action={`/banking/accounts/${account.id}/apply-rules`}
                            method="post"
                            className="mt-4 grid gap-3"
                            onSubmit={(event) => {
                                if (
                                    !window.confirm(
                                        `¿Contabilizar ${eligibleMatches} movimientos con una confianza de al menos el ${minimumConfidence} %?`,
                                    )
                                ) {
                                    event.preventDefault();
                                }
                            }}
                        >
                            <input
                                type="hidden"
                                name="confirmation"
                                value={`APPLY-${preview.matched}`}
                            />
                            <div className="grid gap-2">
                                <Label>Confianza mínima</Label>
                                <Select
                                    name="minimum_confidence"
                                    value={minimumConfidence}
                                    onValueChange={setMinimumConfidence}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="100">
                                            100%
                                        </SelectItem>
                                        <SelectItem value="98">98%</SelectItem>
                                        <SelectItem value="95">
                                            95 % · Recomendada
                                        </SelectItem>
                                        <SelectItem value="90">90%</SelectItem>
                                        <SelectItem value="80">80%</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <Button disabled={eligibleMatches === 0}>
                                <RefreshCw /> Contabilizar {eligibleMatches}{' '}
                                movimientos
                            </Button>
                        </Form>
                    </div>

                    {runs.length > 0 && (
                        <div className="rounded-md border p-4">
                            <div className="text-sm font-medium">
                                Últimas aplicaciones de reglas
                            </div>
                            <div className="mt-3 grid gap-2">
                                {runs.map((run) => (
                                    <div
                                        key={run.id}
                                        className="grid gap-2 border-t pt-3 text-xs first:border-0 first:pt-0"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div>
                                                <div>
                                                    Aplicación n.º {run.id} ·{' '}
                                                    {runStatus[run.status] ??
                                                        run.status}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {date(run.created_at)} ·{' '}
                                                    {run.triggered_by?.name ??
                                                        'Usuario'}{' '}
                                                    · confianza mínima{' '}
                                                    {run.minimum_confidence}%
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <div>
                                                    {run.matched_count}{' '}
                                                    contabilizados
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {run.skipped_count} omitidos
                                                    · {run.failed_count} con
                                                    error
                                                </div>
                                            </div>
                                        </div>
                                        {run.reversed_at && (
                                            <div
                                                className="rounded bg-muted/40 p-2 text-muted-foreground"
                                                title={
                                                    run.reversal_reason ??
                                                    undefined
                                                }
                                            >
                                                Deshecha por{' '}
                                                {run.reversed_by?.name ??
                                                    'Usuario'}{' '}
                                                · {date(run.reversed_at)} ·{' '}
                                                {run.reversal_reason}
                                            </div>
                                        )}
                                        {run.can_reverse && (
                                            <Form
                                                action={`/banking/rule-runs/${run.id}/reverse`}
                                                method="post"
                                                className="grid gap-2 rounded border border-dashed p-2"
                                                onSubmit={(event) => {
                                                    if (
                                                        !window.confirm(
                                                            `¿Deshacer los ${run.posting_count} asientos de la aplicación n.º ${run.id}?`,
                                                        )
                                                    ) {
                                                        event.preventDefault();
                                                    }
                                                }}
                                            >
                                                <input
                                                    type="hidden"
                                                    name="confirmation"
                                                    value={`REVERSE-${run.id}-${run.posting_count}`}
                                                />
                                                <Input
                                                    name="reason"
                                                    minLength={10}
                                                    maxLength={500}
                                                    placeholder="Motivo para deshacerla entera"
                                                    required
                                                />
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    Deshacer todo
                                                </Button>
                                            </Form>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </details>
    );
}

function RuleGovernance({
    rule,
    ledgerAccounts,
}: {
    rule: ReconciliationRule;
    ledgerAccounts: LedgerAccount[];
}) {
    return (
        <details className="basis-full rounded-md border border-dashed">
            <summary className="cursor-pointer list-none px-3 py-2 text-xs font-medium">
                Editar, pausar o ver los cambios
            </summary>
            <div className="grid gap-4 border-t p-3 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <Form
                    action={`/banking/rules/${rule.id}`}
                    method="patch"
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                >
                    <div className="grid gap-2 xl:col-span-2">
                        <Label>Nombre</Label>
                        <Input name="name" defaultValue={rule.name} required />
                    </div>
                    <div className="grid gap-2 xl:col-span-2">
                        <Label>Cuenta contable</Label>
                        <Select
                            name="ledger_account_id"
                            defaultValue={String(rule.ledger_account.id)}
                            required
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {ledgerAccounts.map((ledger) => (
                                    <SelectItem
                                        key={ledger.id}
                                        value={String(ledger.id)}
                                    >
                                        {ledger.code} · {ledger.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label>Buscar en</Label>
                        <Select
                            name="match_field"
                            defaultValue={rule.match_field}
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="either">
                                    Concepto o referencia
                                </SelectItem>
                                <SelectItem value="description">
                                    Concepto
                                </SelectItem>
                                <SelectItem value="reference">
                                    Referencia
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label>Condición</Label>
                        <Select
                            name="match_operator"
                            defaultValue={rule.match_operator}
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="contains">
                                    Contiene
                                </SelectItem>
                                <SelectItem value="starts_with">
                                    Empieza por
                                </SelectItem>
                                <SelectItem value="exact">
                                    Texto exacto
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2 xl:col-span-2">
                        <Label>Texto que buscar</Label>
                        <Input
                            name="pattern"
                            defaultValue={rule.pattern}
                            minLength={3}
                            required
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label>Tipo de movimiento</Label>
                        <Select name="direction" defaultValue={rule.direction}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="out">Cargos</SelectItem>
                                <SelectItem value="in">Abonos</SelectItem>
                                <SelectItem value="any">
                                    Cargos y abonos
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <Field
                        label="Importe mínimo"
                        name="min_amount"
                        type="number"
                        value={rule.min_amount ?? ''}
                    />
                    <Field
                        label="Importe máximo"
                        name="max_amount"
                        type="number"
                        value={rule.max_amount ?? ''}
                    />
                    <Field
                        label="Prioridad"
                        name="priority"
                        type="number"
                        value={String(rule.priority)}
                    />
                    <Field
                        label="Confianza (%)"
                        name="confidence"
                        type="number"
                        value={String(rule.confidence)}
                    />
                    <label className="flex items-center gap-2 self-end pb-2 text-sm">
                        <input type="hidden" name="is_active" value="0" />
                        <Checkbox
                            name="is_active"
                            value="1"
                            defaultChecked={rule.is_active}
                        />
                        Activa
                    </label>
                    <div className="grid gap-2 sm:col-span-2 xl:col-span-3">
                        <Label>Motivo del cambio</Label>
                        <Input
                            name="change_reason"
                            minLength={10}
                            maxLength={500}
                            placeholder="Explica por qué cambia esta regla"
                            required
                        />
                    </div>
                    <Button className="sm:col-span-2 xl:col-span-4 xl:justify-self-start">
                        <Pencil /> Guardar como versión{' '}
                        {rule.current_version + 1}
                    </Button>
                </Form>

                <div className="grid content-start gap-3">
                    <div>
                        <div className="text-xs font-medium">
                            Historial de cambios
                        </div>
                        <div className="mt-2 grid max-h-48 gap-2 overflow-y-auto">
                            {rule.versions.map((version) => (
                                <div
                                    key={version.id}
                                    className="rounded border p-2 text-xs"
                                >
                                    <div className="font-medium">
                                        Versión {version.version} ·{' '}
                                        {version.changer?.name ?? 'Del sistema'}
                                    </div>
                                    <div className="text-muted-foreground">
                                        {date(version.created_at)} ·{' '}
                                        {version.change_reason}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                    {rule.is_active && (
                        <Form
                            action={`/banking/rules/${rule.id}`}
                            method="delete"
                            className="grid gap-2 rounded border border-destructive/30 p-2"
                        >
                            <Label>Motivo de la pausa</Label>
                            <Input
                                name="reason"
                                minLength={10}
                                maxLength={500}
                                placeholder="¿Por qué debe dejar de aplicarse?"
                                required
                            />
                            <Button size="sm" variant="outline">
                                <Trash2 /> Pausar regla
                            </Button>
                        </Form>
                    )}
                </div>
            </div>
        </details>
    );
}

const isDebit = (product: FinancialProduct) => product.type === 'debit_card';
const isFacility = (product: FinancialProduct) =>
    product.type === 'credit_facility';

export function FinancialProducts({
    products,
    summaries,
    accounts,
    liabilityAccounts,
    canManage,
}: {
    products: FinancialProduct[];
    summaries: ProductSummary[];
    accounts: Account[];
    liabilityAccounts: LiabilityAccount[];
    canManage: boolean;
}) {
    return (
        <section className="grid grid-cols-1 gap-4 rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-semibold">Tarjetas y pólizas</h2>
                    <p className="text-sm text-muted-foreground">
                        Las de débito pagan desde su cuenta bancaria; las de
                        crédito y las pólizas tienen límite y recibo propios.
                    </p>
                </div>
                {canManage && (
                    <>
                        <ProductDialog
                            accounts={accounts}
                            liabilityAccounts={liabilityAccounts}
                            facilities={products.filter(
                                (product) =>
                                    product.type === 'credit_facility' &&
                                    product.is_active,
                            )}
                        />
                        <SharedCreditDialog
                            accounts={accounts}
                            cards={products.filter(
                                (product) =>
                                    product.type === 'credit_card' &&
                                    product.is_active &&
                                    !product.shared_credit_facility_id,
                            )}
                        />
                    </>
                )}
            </div>
            {summaries.length > 0 && (
                <div className="grid gap-px overflow-hidden rounded-md border bg-border md:grid-cols-3">
                    {summaries.flatMap((summary) => [
                        <ProductMetric
                            key={`${summary.currency}-limit`}
                            label={<>Límite total · {summary.currency}</>}
                            value={money(summary.limit, summary.currency)}
                        />,
                        <ProductMetric
                            key={`${summary.currency}-used`}
                            label={<>Dispuesto · {summary.currency}</>}
                            value={money(summary.used, summary.currency)}
                        />,
                        <ProductMetric
                            key={`${summary.currency}-available`}
                            label={<>Disponible · {summary.currency}</>}
                            value={money(summary.available, summary.currency)}
                        />,
                    ])}
                </div>
            )}
            <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                {products.map((product) => (
                    <article
                        key={product.id}
                        className={`rounded-md border p-4 ${product.is_active ? '' : 'opacity-60'}`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {!isFacility(product) ? (
                                        <CreditCard className="size-4" />
                                    ) : (
                                        <WalletCards className="size-4" />
                                    )}
                                    <h3 className="font-medium">
                                        {product.name}
                                    </h3>
                                    <Badge variant="outline">
                                        {product.type === 'credit_card'
                                            ? 'Tarjeta de crédito'
                                            : isDebit(product)
                                              ? 'Tarjeta de débito'
                                              : product.linked_cards.length > 0
                                                ? 'Límite compartido entre tarjetas'
                                                : 'Póliza de crédito'}
                                    </Badge>
                                    {product.expired && (
                                        <Badge variant="destructive">
                                            Vencida
                                        </Badge>
                                    )}
                                    {product.shared_credit_facility && (
                                        <Badge variant="secondary">
                                            Comparte límite ·{' '}
                                            {
                                                product.shared_credit_facility
                                                    .name
                                            }
                                        </Badge>
                                    )}
                                    {!product.expired &&
                                        product.expires_soon && (
                                            <Badge variant="secondary">
                                                Vence pronto
                                            </Badge>
                                        )}
                                </div>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {product.provider ?? 'Producto bancario'}
                                    {product.identifier_last_four
                                        ? ` · •••• ${product.identifier_last_four}`
                                        : ''}
                                    {product.contract_reference
                                        ? ` · ${product.contract_reference}`
                                        : ''}
                                </p>
                            </div>
                            {canManage && (
                                <ProductDialog
                                    product={product}
                                    accounts={accounts}
                                    liabilityAccounts={liabilityAccounts}
                                    facilities={products.filter(
                                        (candidate) =>
                                            candidate.type ===
                                                'credit_facility' &&
                                            candidate.is_active &&
                                            candidate.id !== product.id,
                                    )}
                                />
                            )}
                        </div>
                        {isDebit(product) ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                Paga desde {product.bank_account.name}
                                {product.expires_on
                                    ? ` · vence el ${date(product.expires_on)}`
                                    : ''}
                            </p>
                        ) : (
                            <>
                                <div className="mt-4 grid grid-cols-3 gap-3 text-sm">
                                    <ProductValue
                                        label={
                                            product.shared_credit_facility
                                                ? 'Límite compartido'
                                                : 'Límite'
                                        }
                                        value={money(
                                            Number(
                                                product.shared_credit_facility
                                                    ?.credit_limit ??
                                                    product.credit_limit,
                                            ),
                                            product.currency,
                                        )}
                                    />
                                    <ProductValue
                                        label={
                                            product.shared_credit_facility
                                                ? 'Esta tarjeta'
                                                : 'Dispuesto'
                                        }
                                        value={money(
                                            Number(product.used_amount),
                                            product.currency,
                                        )}
                                    />
                                    <ProductValue
                                        label="Disponible"
                                        value={money(
                                            product.available_amount,
                                            product.currency,
                                        )}
                                    />
                                </div>
                                <div className="mt-3 h-2 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className={`h-full ${product.utilization >= 90 ? 'bg-destructive' : product.utilization >= 70 ? 'bg-amber-500' : 'bg-primary'}`}
                                        style={{
                                            width: `${Math.min(100, product.utilization)}%`,
                                        }}
                                    />
                                </div>
                                <div className="mt-2 flex flex-wrap justify-between gap-2 text-xs text-muted-foreground">
                                    <span>
                                        {product.utilization}% dispuesto
                                    </span>
                                    {!product.shared_credit_facility_id && (
                                        <span>
                                            {product.linked_cards.length > 0
                                                ? 'Cuenta de cargo'
                                                : 'Se carga en'}
                                            : {product.bank_account.name}
                                            {product.ledger_account
                                                ? ` · ${product.ledger_account.code}`
                                                : ''}
                                        </span>
                                    )}
                                    {product.expires_on && (
                                        <span>
                                            Vence el {date(product.expires_on)}
                                        </span>
                                    )}
                                    {product.linked_cards.length > 0 && (
                                        <span>
                                            Lo comparten:{' '}
                                            {product.linked_cards
                                                .map((card) => card.name)
                                                .join(', ')}
                                        </span>
                                    )}
                                </div>
                            </>
                        )}
                        {product.next_closing_on && product.next_payment_on && (
                            <div className="mt-3 rounded-md bg-muted/60 px-3 py-2 text-xs">
                                <span className="font-medium">
                                    {product.shared_credit_facility_id ? (
                                        'Se paga con el recibo compartido'
                                    ) : (
                                        <>
                                            Un solo recibo para{' '}
                                            {product.linked_cards.length}{' '}
                                            tarjetas
                                        </>
                                    )}
                                </span>
                                <span className="mt-1 block text-muted-foreground">
                                    Cierra el {date(product.next_closing_on)} ·
                                    se carga el {date(product.next_payment_on)}
                                    {product.payment_bank_account
                                        ? ` · ${product.payment_bank_account.name}`
                                        : ''}
                                </span>
                            </div>
                        )}
                    </article>
                ))}
                {products.length === 0 && (
                    <p className="py-6 text-center text-sm text-muted-foreground lg:col-span-2">
                        Añade tus tarjetas y pólizas para tenerlas en cuenta en
                        la previsión de caja.
                    </p>
                )}
            </div>
        </section>
    );
}

function SharedCreditDialog({
    cards,
    accounts,
}: {
    cards: FinancialProduct[];
    accounts: Account[];
}) {
    const [open, setOpen] = useState(false);
    const [selected, setSelected] = useState<number[]>([]);
    const suggestedLimit = Math.max(
        0,
        ...cards.map((card) => Number(card.credit_limit)),
    );

    const toggle = (cardId: number) =>
        setSelected((current) =>
            current.includes(cardId)
                ? current.filter((id) => id !== cardId)
                : [...current, cardId],
        );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" disabled={cards.length < 2}>
                    <Link2 /> Compartir límite
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Crear un límite compartido</DialogTitle>
                    <DialogDescription>
                        Las tarjetas gastan de un mismo límite y se pagan
                        juntas, en un único recibo mensual, el día que elijas.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action="/banking/shared-credit-facilities"
                    method="post"
                    className="grid gap-4"
                    onSuccess={() => {
                        setOpen(false);
                        setSelected([]);
                    }}
                >
                    {({ errors, processing }) => (
                        <>
                            {selected.map((cardId) => (
                                <input
                                    key={cardId}
                                    type="hidden"
                                    name="card_ids[]"
                                    value={cardId}
                                />
                            ))}
                            <ProductField label="Nombre">
                                <Input
                                    name="name"
                                    defaultValue="Tarjetas de empresa"
                                    required
                                />
                            </ProductField>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <ProductField label="Límite común">
                                    <Input
                                        name="credit_limit"
                                        type="number"
                                        min="0.01"
                                        step="0.01"
                                        defaultValue={suggestedLimit || ''}
                                        required
                                    />
                                </ProductField>
                                <ProductField label="Referencia del banco">
                                    <Input name="contract_reference" />
                                </ProductField>
                                <ProductField label="Cuenta donde se carga el recibo">
                                    <Select
                                        name="bank_account_id"
                                        defaultValue={String(accounts[0]?.id)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {accounts.map((account) => (
                                                <SelectItem
                                                    key={account.id}
                                                    value={String(account.id)}
                                                >
                                                    {account.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </ProductField>
                                <ProductField label="Día de cargo del recibo">
                                    <Input
                                        name="payment_day"
                                        type="number"
                                        min="1"
                                        max="31"
                                        defaultValue="5"
                                        required
                                    />
                                </ProductField>
                            </div>
                            <input
                                type="hidden"
                                name="billing_day"
                                value="31"
                            />
                            <p className="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground">
                                Cada mes: compras con las tarjetas → cierre a
                                fin de mes → un solo recibo → cargo en la cuenta
                                elegida.
                            </p>
                            <div className="grid gap-2">
                                <Label>Elige al menos dos tarjetas</Label>
                                {cards.map((card) => (
                                    <label
                                        key={card.id}
                                        className={`flex cursor-pointer items-center justify-between rounded-md border p-3 text-left ${selected.includes(card.id) ? 'border-primary bg-primary/5' : ''}`}
                                    >
                                        <span className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                checked={selected.includes(
                                                    card.id,
                                                )}
                                                onChange={() => toggle(card.id)}
                                                className="size-4 rounded border-input accent-primary"
                                            />
                                            <span>
                                                <span className="block text-sm font-medium">
                                                    {card.name}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {card.identifier_last_four
                                                        ? `•••• ${card.identifier_last_four} · `
                                                        : ''}
                                                    {money(
                                                        Number(
                                                            card.used_amount,
                                                        ),
                                                        card.currency,
                                                    )}{' '}
                                                    dispuestos
                                                </span>
                                            </span>
                                        </span>
                                        <span className="text-sm">
                                            {money(
                                                Number(card.credit_limit),
                                                card.currency,
                                            )}
                                        </span>
                                    </label>
                                ))}
                            </div>
                            {Object.keys(errors).length > 0 && (
                                <p className="text-sm text-destructive">
                                    {Object.values(errors)[0]}
                                </p>
                            )}
                            <Button
                                disabled={processing || selected.length < 2}
                            >
                                <Link2 /> Unir las tarjetas elegidas
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ProductDialog({
    product,
    accounts,
    liabilityAccounts,
    facilities,
}: {
    product?: FinancialProduct;
    accounts: Account[];
    liabilityAccounts: LiabilityAccount[];
    facilities: FinancialProduct[];
}) {
    const [open, setOpen] = useState(false);
    const [type, setType] = useState<string>(product?.type ?? 'credit_card');
    const isDebit = type === 'debit_card';
    const isFacility = type === 'credit_facility';
    const [sharedFacility, setSharedFacility] = useState<string>(
        product?.shared_credit_facility_id
            ? String(product.shared_credit_facility_id)
            : 'independent',
    );
    const defaultLiability =
        product?.ledger_account_id ??
        liabilityAccounts.find((account) => account.code === '52010000')?.id ??
        liabilityAccounts[0]?.id;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                {product ? (
                    <Button
                        variant="ghost"
                        size="icon"
                        title="Editar tarjeta o póliza"
                    >
                        <Pencil />
                    </Button>
                ) : (
                    <Button disabled={accounts.length === 0}>
                        <Plus /> Tarjeta o póliza
                    </Button>
                )}
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {product
                            ? 'Editar tarjeta o póliza'
                            : 'Nueva tarjeta o póliza'}
                    </DialogTitle>
                    <DialogDescription>
                        Guarda solo los cuatro últimos dígitos. Nunca escribas
                        el número completo, el PIN ni el CVV.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={
                        product
                            ? `/banking/products/${product.id}`
                            : '/banking/products'
                    }
                    method={product ? 'patch' : 'post'}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <ProductField label="Tipo">
                                    <Select
                                        name="type"
                                        value={type}
                                        onValueChange={setType}
                                    >
                                        <SelectTrigger className="w-full min-w-0">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="debit_card">
                                                Tarjeta de débito
                                            </SelectItem>
                                            <SelectItem value="credit_card">
                                                Tarjeta de crédito
                                            </SelectItem>
                                            <SelectItem value="credit_facility">
                                                Póliza de crédito
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </ProductField>
                                <ProductField label="Nombre">
                                    <Input
                                        name="name"
                                        defaultValue={product?.name}
                                        required
                                    />
                                </ProductField>
                                <ProductField label="Banco o emisor">
                                    <Input
                                        name="provider"
                                        defaultValue={product?.provider ?? ''}
                                    />
                                </ProductField>
                                <ProductField
                                    label={
                                        isDebit
                                            ? 'Cuenta bancaria de la tarjeta'
                                            : 'Cuenta de cargo'
                                    }
                                >
                                    <Select
                                        name="bank_account_id"
                                        defaultValue={String(
                                            product?.bank_account_id ??
                                                accounts[0]?.id,
                                        )}
                                    >
                                        <SelectTrigger className="w-full min-w-0">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {accounts.map((account) => (
                                                <SelectItem
                                                    key={account.id}
                                                    value={String(account.id)}
                                                >
                                                    {account.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </ProductField>
                                {!isDebit && (
                                    <ProductField label="Cuenta contable de la deuda">
                                        <Select
                                            name="ledger_account_id"
                                            defaultValue={String(
                                                defaultLiability,
                                            )}
                                        >
                                            <SelectTrigger className="w-full min-w-0">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {liabilityAccounts.map(
                                                    (account) => (
                                                        <SelectItem
                                                            key={account.id}
                                                            value={String(
                                                                account.id,
                                                            )}
                                                        >
                                                            {account.code} ·{' '}
                                                            {account.name}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                    </ProductField>
                                )}
                                {type === 'credit_card' && (
                                    <ProductField label="Límite de la tarjeta">
                                        <Select
                                            name="shared_credit_facility_id"
                                            value={sharedFacility}
                                            onValueChange={setSharedFacility}
                                        >
                                            <SelectTrigger className="w-full min-w-0">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="independent">
                                                    Límite propio
                                                </SelectItem>
                                                {facilities.map((facility) => (
                                                    <SelectItem
                                                        key={facility.id}
                                                        value={String(
                                                            facility.id,
                                                        )}
                                                    >
                                                        Comparte límite ·{' '}
                                                        {facility.name} ·{' '}
                                                        {money(
                                                            facility.available_amount,
                                                            facility.currency,
                                                        )}{' '}
                                                        disponibles
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </ProductField>
                                )}
                                {!isFacility ? (
                                    <ProductField label="Cuatro últimos dígitos">
                                        <Input
                                            name="identifier_last_four"
                                            inputMode="numeric"
                                            maxLength={4}
                                            pattern="[0-9]{4}"
                                            defaultValue={
                                                product?.identifier_last_four ??
                                                ''
                                            }
                                        />
                                    </ProductField>
                                ) : (
                                    <ProductField label="Referencia del contrato">
                                        <Input
                                            name="contract_reference"
                                            defaultValue={
                                                product?.contract_reference ??
                                                ''
                                            }
                                        />
                                    </ProductField>
                                )}
                                {!isDebit && (
                                    <ProductField label="Moneda">
                                        <Input
                                            name="currency"
                                            maxLength={3}
                                            defaultValue={
                                                product?.currency ?? 'EUR'
                                            }
                                            required
                                        />
                                    </ProductField>
                                )}
                                {(isFacility ||
                                    (type === 'credit_card' &&
                                        sharedFacility === 'independent')) && (
                                    <ProductField label="Límite de crédito">
                                        <Input
                                            name="credit_limit"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            defaultValue={product?.credit_limit}
                                            required
                                        />
                                    </ProductField>
                                )}
                                {!isDebit && (
                                    <ProductField label="Dispuesto ahora">
                                        <Input
                                            name="used_amount"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            defaultValue={
                                                product?.used_amount ?? '0'
                                            }
                                            readOnly={
                                                isFacility &&
                                                Boolean(
                                                    product?.linked_cards
                                                        .length,
                                                )
                                            }
                                            required
                                        />
                                    </ProductField>
                                )}
                                {!isDebit && (
                                    <ProductField label="Interés anual (%)">
                                        <Input
                                            name="annual_interest_rate"
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="0.0001"
                                            defaultValue={
                                                product?.annual_interest_rate ??
                                                ''
                                            }
                                        />
                                    </ProductField>
                                )}
                                <ProductField label="Cuota anual">
                                    <Input
                                        name="annual_fee"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        defaultValue={
                                            product?.annual_fee ?? '0'
                                        }
                                    />
                                </ProductField>
                                {!isDebit && (
                                    <ProductField label="Día de cierre">
                                        <Input
                                            name="billing_day"
                                            type="number"
                                            min="1"
                                            max="31"
                                            defaultValue={
                                                product?.billing_day ?? ''
                                            }
                                        />
                                    </ProductField>
                                )}
                                {!isDebit && (
                                    <ProductField label="Día de cargo">
                                        <Input
                                            name="payment_day"
                                            type="number"
                                            min="1"
                                            max="31"
                                            defaultValue={
                                                product?.payment_day ?? ''
                                            }
                                        />
                                    </ProductField>
                                )}
                                <ProductField label="Fecha de inicio">
                                    <Input
                                        name="starts_on"
                                        type="date"
                                        defaultValue={dateInput(
                                            product?.starts_on,
                                        )}
                                    />
                                </ProductField>
                                <ProductField label="Vencimiento">
                                    <Input
                                        name="expires_on"
                                        type="date"
                                        defaultValue={dateInput(
                                            product?.expires_on,
                                        )}
                                    />
                                </ProductField>
                            </div>
                            <ProductField label="Notas">
                                <Textarea
                                    name="notes"
                                    defaultValue={product?.notes ?? ''}
                                />
                            </ProductField>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="hidden"
                                    name="is_active"
                                    value="0"
                                />
                                <Checkbox
                                    name="is_active"
                                    value="1"
                                    defaultChecked={product?.is_active ?? true}
                                />
                                Activa
                            </label>
                            {Object.keys(errors).length > 0 && (
                                <p className="text-sm text-destructive">
                                    {Object.values(errors)[0]}
                                </p>
                            )}
                            <Button disabled={processing}>
                                {product ? 'Guardar cambios' : 'Añadir'}
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ProductField({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid min-w-0 gap-1">
            <Label>{label}</Label>
            {children}
        </div>
    );
}

function ProductMetric({
    label,
    value,
}: {
    label: React.ReactNode;
    value: string;
}) {
    return (
        <div className="bg-background p-3">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 font-semibold">{value}</p>
        </div>
    );
}

function ProductValue({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="font-medium">{value}</p>
        </div>
    );
}
export function AccountDialog() {
    const page = usePage<{
        ledgerAccounts?: { id: number; code: string; name: string }[];
    }>();
    const postingAccounts = (page.props.ledgerAccounts ?? []).filter((a) =>
        a.code.startsWith('572'),
    );
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Plus /> Cuenta bancaria
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Nueva cuenta bancaria</DialogTitle>
                    <DialogDescription>
                        Añade la cuenta para importar y revisar sus movimientos.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action="/banking/accounts"
                    method="post"
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    <Field label="Nombre de la cuenta" name="name" />
                    <Field label="Banco" name="bank_name" />
                    <Field label="IBAN" name="iban" />
                    <label>
                        Cuenta contable
                        <select
                            name="ledger_account_id"
                            required
                            className="w-full rounded border p-2"
                        >
                            <option value="">
                                Seleccionar cuenta existente
                            </option>
                            {postingAccounts.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.code} · {a.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Link href="/accounting/control">
                        Crear o revisar una subcuenta bancaria
                    </Link>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Moneda" name="currency" value="EUR" />
                        <Field
                            label="Saldo inicial"
                            name="opening_balance"
                            type="number"
                            value="0"
                        />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="hidden" name="is_active" value="0" />
                        <Checkbox name="is_active" value="1" defaultChecked />
                        Activa
                    </label>
                    <Button>
                        <Landmark /> Crear cuenta
                    </Button>
                </Form>
            </DialogContent>
        </Dialog>
    );
}
function Field({
    label,
    name,
    type = 'text',
    value,
}: {
    label: string;
    name: string;
    type?: string;
    value?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            <Input
                name={name}
                type={type}
                step={type === 'number' ? '0.01' : undefined}
                defaultValue={value}
            />
        </div>
    );
}
function Metric({ label, value }: { label: string; value: string }) {
    return (
        <div className="border-r p-4 last:border-0">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div className="mt-1 text-xl font-semibold">{value}</div>
        </div>
    );
}
const money = (value: number, currency: string) =>
    new Intl.NumberFormat(document.documentElement.lang, {
        style: 'currency',
        currency,
    }).format(value);
const date = (value: string) =>
    new Intl.DateTimeFormat(document.documentElement.lang, {
        dateStyle: 'medium',
    }).format(new Date(`${value.slice(0, 10)}T12:00:00`));
const dateInput = (value?: string | null) => value?.slice(0, 10) ?? '';
