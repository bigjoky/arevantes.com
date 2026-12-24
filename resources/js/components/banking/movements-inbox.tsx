import { Link } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { MovementGroupsDialog } from '@/components/banking/movement-groups';
import { MovementReview } from '@/components/banking/reconciliation-workspace';
import type { ReconciliationDetails } from '@/components/banking/reconciliation-workspace';
import { Panel, Empty, money, date } from '@/components/billing/workspace';
import Form from '@/components/finance/protected-form';
import { PaginationBar } from '@/components/page-shell';
import type { PaginationLink } from '@/components/page-shell';
import Dialog from '@/components/projects/protected-dialog';
import ProjectForm from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import {
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

export type LedgerOption = { id: number; code: string; name: string };
export type InboxMovement = {
    id: number;
    amount: string;
    booked_on: string;
    value_on?: string | null;
    reference: string | null;
    description: string;
    status: string;
    reconciliation_details?: ReconciliationDetails;
    concept?: {
        title: string;
        category: string | null;
        detail: string | null;
        pattern: string;
    };
    card?: {
        id: number;
        name: string;
        identifier_last_four: string | null;
    } | null;
    /** The bank charges here the bill of cards that share a limit. */
    card_bill?: boolean;
    rule_suggestion?: {
        rule_name: string;
        conflict: boolean;
        ledger_account: LedgerOption;
    } | null;
    posting?: {
        id: number;
        reversed_at: string | null;
        counterpart?: { code: string; name: string } | null;
    } | null;
    transfer?: { id: number; reversed_at: string | null } | null;
    reconciliation?: unknown;
};
type Capabilities = {
    manage: boolean;
    accounting: boolean;
    reconcile?: boolean;
    correctReconciliation?: boolean;
};

const isOpen = (row: InboxMovement) =>
    row.status === 'pending' || row.status === 'partial';

/** Lower case without accents, so «comision» finds «Comisiones» and «comisión». */
const fold = (value: string) =>
    value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

/** Groups a bank charge or credit usually lands in, in the order they are offered. */
function preferredGroups(amount: number) {
    return amount < 0 ? ['6', '4', '5', '2', '1'] : ['7', '4', '5', '1', '2'];
}

export function AccountPicker({
    accounts,
    amount,
    exclude,
    value,
    onChange,
    allowNew,
    id,
}: {
    accounts: LedgerOption[];
    amount: number;
    exclude?: string | null;
    value: string;
    onChange: (code: string) => void;
    allowNew: boolean;
    id: string;
}) {
    const [query, setQuery] = useState('');
    const selected = accounts.find((account) => account.code === value);
    const matches = useMemo(() => {
        const groups = preferredGroups(amount);
        const needle = fold(query.trim());

        return accounts
            .filter((account) => account.code !== exclude)
            .filter(
                (account) =>
                    needle === '' ||
                    account.code.startsWith(needle) ||
                    fold(account.name).includes(needle),
            )
            .sort((a, b) => {
                const rank = (code: string) => {
                    const index = groups.indexOf(code[0]);

                    return index === -1 ? groups.length : index;
                };

                return (
                    rank(a.code) - rank(b.code) || a.code.localeCompare(b.code)
                );
            })
            .slice(0, 8);
    }, [accounts, amount, exclude, query]);
    const typedCode = /^\d{3,12}$/.test(query.trim()) ? query.trim() : '';
    const canCreate =
        allowNew &&
        typedCode !== '' &&
        typedCode !== exclude &&
        !accounts.some((account) => account.code === typedCode);

    if (selected || (value && !selected)) {
        return (
            <div className="finance-picked-account">
                <span>
                    <strong>{value}</strong>{' '}
                    {selected?.name ?? 'Nueva subcuenta'}
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => {
                        onChange('');
                        setQuery('');
                    }}
                >
                    Cambiar
                </Button>
            </div>
        );
    }

    return (
        <div className="finance-account-picker">
            <Input
                id={id}
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder="Busca por código o nombre, por ejemplo 626 o comisiones"
                autoComplete="off"
            />
            <ul role="listbox" aria-label="Cuentas contables">
                {matches.map((account) => (
                    <li key={account.id}>
                        <button
                            type="button"
                            role="option"
                            aria-selected={false}
                            onClick={() => onChange(account.code)}
                        >
                            <strong>{account.code}</strong> {account.name}
                        </button>
                    </li>
                ))}
                {canCreate && (
                    <li>
                        <button
                            type="button"
                            role="option"
                            aria-selected={false}
                            onClick={() => onChange(typedCode)}
                        >
                            Crear la subcuenta <strong>{typedCode}</strong>
                        </button>
                    </li>
                )}
                {matches.length === 0 && !canCreate && (
                    <li>
                        <small>Ninguna cuenta coincide.</small>
                    </li>
                )}
            </ul>
        </div>
    );
}

/** Steps of the «Resolver» dialog. */
const CHOOSE = 0;
const POST = 1;
const RULE = 2;
const CARD_BILL = 3;

type Allocation = { key: number; code: string; name: string; amount: string };

function PostingForm({
    row,
    accounts,
    bankCode,
    initialCode,
    initialLines,
    onDone,
}: {
    row: InboxMovement;
    accounts: LedgerOption[];
    bankCode: string | null;
    initialCode: string;
    initialLines?: { code: string; amount: string }[];
    onDone: () => void;
}) {
    const amount = Number(row.amount);
    const total = Math.abs(amount);
    const [lines, setLines] = useState<Allocation[]>(
        initialLines?.length
            ? initialLines.map((line, index) => ({
                  key: index + 1,
                  name: '',
                  ...line,
              }))
            : [
                  {
                      key: 1,
                      code: initialCode,
                      name: '',
                      amount: total.toFixed(2),
                  },
              ],
    );
    const allocated = lines.reduce(
        (sum, line) => sum + (Number(line.amount) || 0),
        0,
    );
    const remaining = Math.round((total - allocated) * 100) / 100;
    const isNew = (code: string) =>
        code !== '' && !accounts.some((account) => account.code === code);
    const valid =
        Math.abs(remaining) < 0.005 &&
        lines.every(
            (line) =>
                line.code !== '' &&
                Number(line.amount) > 0 &&
                (!isNew(line.code) || line.name.trim() !== ''),
        );
    const update = (key: number, patch: Partial<Allocation>) =>
        setLines((current) =>
            current.map((line) =>
                line.key === key ? { ...line, ...patch } : line,
            ),
        );

    return (
        <ProjectForm
            action={`/banking/transactions/${row.id}/post`}
            method="post"
            className="finance-form"
            onSuccess={onDone}
        >
            {({ errors, processing }) => (
                <>
                    <p>
                        Se crea un asiento con el banco y la cuenta que elijas.
                        Si el importe corresponde a varias cuentas, repártelo.
                    </p>
                    {lines.map((line, index) => (
                        <fieldset key={line.key} className="finance-allocation">
                            <legend>
                                {lines.length > 1
                                    ? `Reparto ${index + 1}`
                                    : 'Cuenta contable'}
                            </legend>
                            <AccountPicker
                                id={`posting-account-${row.id}-${line.key}`}
                                accounts={accounts}
                                amount={amount}
                                exclude={bankCode}
                                value={line.code}
                                onChange={(code) =>
                                    update(line.key, { code, name: '' })
                                }
                                allowNew
                            />
                            <input
                                type="hidden"
                                name={`allocations[${index}][account_code]`}
                                value={line.code}
                            />
                            {isNew(line.code) && (
                                <label>
                                    Nombre de la nueva subcuenta
                                    <Input
                                        name={`allocations[${index}][account_name]`}
                                        value={line.name}
                                        onChange={(event) =>
                                            update(line.key, {
                                                name: event.target.value,
                                            })
                                        }
                                        required
                                    />
                                </label>
                            )}
                            <label>
                                Importe
                                <Input
                                    name={`allocations[${index}][amount]`}
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    value={line.amount}
                                    onChange={(event) =>
                                        update(line.key, {
                                            amount: event.target.value,
                                        })
                                    }
                                    required
                                />
                            </label>
                            {lines.length > 1 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        setLines((current) =>
                                            current.filter(
                                                (item) => item.key !== line.key,
                                            ),
                                        )
                                    }
                                >
                                    Quitar reparto
                                </Button>
                            )}
                        </fieldset>
                    ))}
                    <div className="finance-allocation-total">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={lines.length >= 20}
                            onClick={() =>
                                setLines((current) => [
                                    ...current,
                                    {
                                        key: Date.now(),
                                        code: '',
                                        name: '',
                                        amount:
                                            remaining > 0
                                                ? remaining.toFixed(2)
                                                : '',
                                    },
                                ])
                            }
                        >
                            Repartir entre varias cuentas
                        </Button>
                        <span
                            role="status"
                            className={
                                Math.abs(remaining) < 0.005
                                    ? undefined
                                    : 'text-destructive'
                            }
                        >
                            {Math.abs(remaining) < 0.005
                                ? `Repartido: ${money(allocated)}`
                                : remaining > 0
                                  ? `Falta repartir: ${money(remaining)}`
                                  : `Sobra: ${money(-remaining)}`}
                        </span>
                    </div>
                    {Object.entries(errors).map(([key, error]) => (
                        <p role="alert" key={key}>
                            {error}
                        </p>
                    ))}
                    <Button disabled={processing || !valid}>
                        {processing ? 'Contabilizando…' : 'Contabilizar'}
                    </Button>
                </>
            )}
        </ProjectForm>
    );
}

type CardBill = {
    facility: string;
    from: string;
    to: string;
    bill: number;
    explained: number;
    difference: number;
    exact: boolean;
    already_charged: number;
    cards: {
        id: number;
        label: string;
        account_code: string | null;
        amount: number;
        source: 'statement' | 'payments' | 'none';
        count: number;
    }[];
    allocations: { code: string; cards: string[]; amount: string }[];
};
const billSources = {
    statement: 'Según el extracto importado',
    payments: 'Según los pagos registrados, sin extracto importado',
    none: 'Sin compras en este periodo',
};

/** Split of the bill between the cards, ready to be reviewed and confirmed. */
function CardBillForm({
    row,
    accounts,
    bankCode,
    onDone,
}: {
    row: InboxMovement;
    accounts: LedgerOption[];
    bankCode: string | null;
    onDone: () => void;
}) {
    const [bill, setBill] = useState<CardBill | null>();
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const request = new AbortController();
        fetch(`/banking/transactions/${row.id}/card-bill`, {
            headers: { Accept: 'application/json' },
            signal: request.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                setBill(
                    ((await response.json()) as { proposal: CardBill | null })
                        .proposal,
                );
            })
            .catch(() => {
                if (!request.signal.aborted) {
                    setFailed(true);
                }
            });

        return () => request.abort();
    }, [row.id]);

    if (failed) {
        return (
            <p role="alert">
                No se ha podido calcular el reparto. Vuelve a las opciones e
                inténtalo de nuevo.
            </p>
        );
    }

    if (bill === undefined) {
        return <p role="status">Calculando el reparto…</p>;
    }

    if (bill === null) {
        return (
            <p role="status">
                No se puede saber a qué tarjetas corresponde este recibo.
                Contabilízalo directamente y reparte el importe.
            </p>
        );
    }

    return (
        <>
            <p>
                Compras del {date(bill.from)} al {date(bill.to)} ·{' '}
                {bill.facility}
            </p>
            {bill.cards.map((card) => (
                <div className="finance-movement-card" key={card.id}>
                    <strong>
                        {card.label}: {money(card.amount)}
                    </strong>
                    <span>{billSources[card.source]}</span>
                    {!card.account_code && (
                        <span className="text-destructive">
                            Esta tarjeta no tiene cuenta contable activa.
                        </span>
                    )}
                </div>
            ))}
            {bill.already_charged > 0 && (
                <p>
                    Ya se han cobrado {money(bill.already_charged)} de este
                    periodo en otros cargos y se han descontado.
                </p>
            )}
            <p role="status">
                {bill.exact ? (
                    'El reparto coincide con el recibo. Revísalo y confirma.'
                ) : bill.difference > 0 ? (
                    <>
                        Parte del recibo que no explican las compras conocidas:{' '}
                        <strong>{money(bill.difference)}</strong>.{' '}
                        <span>
                            Importa el extracto de cada tarjeta o completa los
                            importes.
                        </span>
                    </>
                ) : bill.difference < 0 ? (
                    <>
                        Las compras conocidas superan el recibo en{' '}
                        <strong>{money(-bill.difference)}</strong>.{' '}
                        <span>Ajusta los importes antes de confirmar.</span>
                    </>
                ) : (
                    'El total coincide, pero una tarjeta tiene más abonos que compras o no tiene cuenta. Ajusta los importes.'
                )}
            </p>
            <PostingForm
                row={row}
                accounts={accounts}
                bankCode={bankCode}
                initialCode=""
                initialLines={bill.allocations.map(({ code, amount }) => ({
                    code,
                    amount,
                }))}
                onDone={onDone}
            />
        </>
    );
}

function RuleForm({
    row,
    accountId,
    accounts,
    bankCode,
    initialCode,
    onDone,
}: {
    row: InboxMovement;
    accountId: number;
    accounts: LedgerOption[];
    bankCode: string | null;
    initialCode: string;
    onDone: () => void;
}) {
    const amount = Number(row.amount);
    const [code, setCode] = useState(initialCode);
    const ledger = accounts.find((account) => account.code === code);
    const pattern = row.concept?.pattern ?? row.description;

    return (
        <ProjectForm
            action={`/banking/accounts/${accountId}/rules`}
            method="post"
            className="finance-form"
            onSuccess={onDone}
        >
            {({ errors, processing }) => (
                <>
                    <p>
                        La regla no contabiliza nada por sí sola: propone la
                        cuenta en los movimientos que coincidan y tú decides
                        cuándo aplicarla desde Reglas.
                    </p>
                    <label>
                        Nombre de la regla
                        <Input
                            name="name"
                            defaultValue={(row.concept?.title ?? pattern).slice(
                                0,
                                120,
                            )}
                            required
                        />
                    </label>
                    <label>
                        Si el concepto contiene
                        <Input
                            name="pattern"
                            defaultValue={pattern}
                            minLength={3}
                            required
                        />
                    </label>
                    <label>
                        Aplicar a
                        <select
                            name="direction"
                            defaultValue={amount < 0 ? 'out' : 'in'}
                        >
                            <option value="out">Solo cargos</option>
                            <option value="in">Solo abonos</option>
                            <option value="any">Cargos y abonos</option>
                        </select>
                    </label>
                    <div>
                        <span>Proponer la cuenta</span>
                        <AccountPicker
                            id={`rule-account-${row.id}`}
                            accounts={accounts}
                            amount={amount}
                            exclude={bankCode}
                            value={code}
                            onChange={setCode}
                            allowNew={false}
                        />
                    </div>
                    <input
                        type="hidden"
                        name="ledger_account_id"
                        value={ledger?.id ?? ''}
                    />
                    <input
                        type="hidden"
                        name="match_field"
                        value="description"
                    />
                    <input
                        type="hidden"
                        name="match_operator"
                        value="contains"
                    />
                    <input type="hidden" name="priority" value="100" />
                    <input type="hidden" name="confidence" value="90" />
                    <input type="hidden" name="is_active" value="1" />
                    {Object.entries(errors).map(([key, error]) => (
                        <p role="alert" key={key}>
                            {error}
                        </p>
                    ))}
                    <Button disabled={processing || !ledger}>
                        Crear regla
                    </Button>
                </>
            )}
        </ProjectForm>
    );
}

function ResolveDialog({
    row,
    accountId,
    accounts,
    bankCode,
    capabilities,
}: {
    row: InboxMovement;
    accountId: number;
    accounts: LedgerOption[];
    bankCode: string | null;
    capabilities: Capabilities;
}) {
    const [open, setOpen] = useState(false);
    const titles = [
        'Resolver movimiento',
        'Contabilizar movimiento',
        'Crear regla',
        'Repartir el recibo de las tarjetas',
    ];
    const [step, setStep] = useState(CHOOSE);
    const [linking, setLinking] = useState(false);
    const suggestion =
        row.rule_suggestion && !row.rule_suggestion.conflict
            ? row.rule_suggestion
            : null;
    const [initialCode, setInitialCode] = useState('');
    const canMatch = capabilities.reconcile === true;
    const canPost = capabilities.accounting;
    const canRule = capabilities.accounting && capabilities.manage;
    const close = () => {
        setOpen(false);
        setStep(CHOOSE);
    };

    return (
        <>
            <Dialog
                open={open}
                onOpenChange={(value) => {
                    setOpen(value);

                    if (!value) {
                        setStep(CHOOSE);
                    }
                }}
            >
                <Button size="sm" onClick={() => setOpen(true)}>
                    Resolver
                </Button>
                <DialogContent className="finance-mobile-dialog max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{titles[step]}</DialogTitle>
                        <DialogDescription>
                            {date(row.booked_on)} ·{' '}
                            {row.concept?.title ?? row.description} ·{' '}
                            <strong>{money(row.amount)}</strong>
                        </DialogDescription>
                    </DialogHeader>
                    {step === CHOOSE && (
                        <div className="finance-resolve-options">
                            {row.card_bill && canPost && (
                                <button
                                    type="button"
                                    className="finance-resolve-option is-suggested"
                                    onClick={() => setStep(CARD_BILL)}
                                >
                                    <strong>
                                        Repartir el recibo entre las tarjetas
                                    </strong>
                                    <span>
                                        Propone lo que corresponde a cada
                                        tarjeta según sus compras del periodo.
                                        Lo revisas antes de contabilizar.
                                    </span>
                                </button>
                            )}
                            {suggestion && canPost && (
                                <button
                                    type="button"
                                    className="finance-resolve-option is-suggested"
                                    onClick={() => {
                                        setInitialCode(
                                            suggestion.ledger_account.code,
                                        );
                                        setStep(POST);
                                    }}
                                >
                                    <strong>
                                        Contabilizar en{' '}
                                        {suggestion.ledger_account.code}{' '}
                                        {suggestion.ledger_account.name}
                                    </strong>
                                    <span>
                                        Lo propone la regla «
                                        {suggestion.rule_name}». Revisa la
                                        cuenta antes de confirmar.
                                    </span>
                                </button>
                            )}
                            {canMatch && (
                                <button
                                    type="button"
                                    className="finance-resolve-option"
                                    onClick={() => {
                                        close();
                                        setLinking(true);
                                    }}
                                >
                                    <strong>
                                        Vincular a un cobro, pago o traspaso
                                    </strong>
                                    <span>
                                        Si corresponde a una factura, un gasto,
                                        un impuesto o un traspaso entre tus
                                        cuentas.
                                    </span>
                                </button>
                            )}
                            {canPost && (
                                <button
                                    type="button"
                                    className="finance-resolve-option"
                                    onClick={() => {
                                        setInitialCode('');
                                        setStep(POST);
                                    }}
                                >
                                    <strong>Contabilizar directamente</strong>
                                    <span>
                                        Para comisiones, intereses, seguros
                                        sociales o gastos sin factura: eliges la
                                        cuenta contable.
                                    </span>
                                </button>
                            )}
                            {canRule && (
                                <button
                                    type="button"
                                    className="finance-resolve-option"
                                    onClick={() => {
                                        setInitialCode(
                                            suggestion?.ledger_account.code ??
                                                '',
                                        );
                                        setStep(RULE);
                                    }}
                                >
                                    <strong>
                                        Crear una regla para los que se repiten
                                    </strong>
                                    <span>
                                        Los próximos movimientos con este
                                        concepto te propondrán la misma cuenta.
                                    </span>
                                </button>
                            )}
                            {!canMatch && !canPost && (
                                <p>
                                    Tu usuario puede consultar este movimiento,
                                    pero no vincularlo ni contabilizarlo.
                                </p>
                            )}
                        </div>
                    )}
                    {step !== CHOOSE && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="justify-self-start"
                            onClick={() => setStep(CHOOSE)}
                        >
                            Volver a las opciones
                        </Button>
                    )}
                    {step === POST && (
                        <PostingForm
                            row={row}
                            accounts={accounts}
                            bankCode={bankCode}
                            initialCode={initialCode}
                            onDone={close}
                        />
                    )}
                    {step === CARD_BILL && (
                        <CardBillForm
                            row={row}
                            accounts={accounts}
                            bankCode={bankCode}
                            onDone={close}
                        />
                    )}
                    {step === RULE && (
                        <RuleForm
                            row={row}
                            accountId={accountId}
                            accounts={accounts}
                            bankCode={bankCode}
                            initialCode={initialCode}
                            onDone={close}
                        />
                    )}
                </DialogContent>
            </Dialog>
            {canMatch && (
                <MovementReview
                    row={row}
                    accountId={accountId}
                    canMatch={canMatch}
                    canCorrect={capabilities.correctReconciliation === true}
                    open={linking}
                    onOpenChange={setLinking}
                />
            )}
        </>
    );
}

function BulkPostDialog({
    rows,
    accountId,
    accounts,
    bankCode,
    onDone,
}: {
    rows: InboxMovement[];
    accountId: number;
    accounts: LedgerOption[];
    bankCode: string | null;
    onDone: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [code, setCode] = useState('');
    const [name, setName] = useState('');
    const isNew = code !== '' && !accounts.some((a) => a.code === code);
    const charges = rows.filter((row) => Number(row.amount) < 0).length;
    const total = rows.reduce((sum, row) => sum + Number(row.amount), 0);

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);

                if (!value) {
                    setCode('');
                    setName('');
                }
            }}
        >
            <Button
                size="sm"
                disabled={rows.length === 0}
                onClick={() => setOpen(true)}
            >
                Contabilizar seleccionados
            </Button>
            <DialogContent className="finance-mobile-dialog max-h-[90dvh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        Contabilizar {rows.length} movimientos
                    </DialogTitle>
                    <DialogDescription>
                        {charges} cargos y {rows.length - charges} abonos · neto{' '}
                        {money(total)}. Se crea un asiento por movimiento con la
                        misma cuenta; si uno falla, no se contabiliza ninguno.
                    </DialogDescription>
                </DialogHeader>
                <ProjectForm
                    action={`/banking/accounts/${accountId}/transactions/bulk-post`}
                    method="post"
                    className="finance-form"
                    onSuccess={() => {
                        setOpen(false);
                        setCode('');
                        setName('');
                        onDone();
                    }}
                >
                    {({ errors, processing }) => (
                        <>
                            {rows.map((row) => (
                                <input
                                    key={row.id}
                                    type="hidden"
                                    name="transaction_ids[]"
                                    value={row.id}
                                />
                            ))}
                            <div>
                                <span>Cuenta contable</span>
                                <AccountPicker
                                    id="bulk-posting-account"
                                    accounts={accounts}
                                    amount={charges >= rows.length / 2 ? -1 : 1}
                                    exclude={bankCode}
                                    value={code}
                                    onChange={setCode}
                                    allowNew
                                />
                            </div>
                            <input
                                type="hidden"
                                name="account_code"
                                value={code}
                            />
                            {isNew && (
                                <label>
                                    Nombre de la nueva subcuenta
                                    <Input
                                        name="account_name"
                                        value={name}
                                        onChange={(event) =>
                                            setName(event.target.value)
                                        }
                                        required
                                    />
                                </label>
                            )}
                            {Object.entries(errors).map(([key, error]) => (
                                <p role="alert" key={key}>
                                    {error}
                                </p>
                            ))}
                            <Button
                                disabled={
                                    processing ||
                                    code === '' ||
                                    (isNew && name.trim() === '')
                                }
                            >
                                {processing
                                    ? 'Contabilizando…'
                                    : `Contabilizar ${rows.length} movimientos`}
                            </Button>
                        </>
                    )}
                </ProjectForm>
            </DialogContent>
        </Dialog>
    );
}

const ACCOUNTED = 'accounted';

function UndoDialog({
    label,
    title,
    description,
    action,
}: {
    label: string;
    title: string;
    description: string;
    action: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                {label}
            </Button>
            <DialogContent className="finance-mobile-dialog sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <ProjectForm
                    action={action}
                    method="post"
                    className="finance-form"
                    onSuccess={() => setOpen(false)}
                >
                    {({ errors, processing }) => (
                        <>
                            {Object.entries(errors).map(([key, error]) => (
                                <p role="alert" key={key}>
                                    {error}
                                </p>
                            ))}
                            <Button variant="destructive" disabled={processing}>
                                Confirmar
                            </Button>
                        </>
                    )}
                </ProjectForm>
            </DialogContent>
        </Dialog>
    );
}

function statusLabel(row: InboxMovement) {
    if (row.status === 'pending') {
        return 'Por revisar';
    }

    if (row.status === 'partial') {
        return 'Vinculado en parte';
    }

    if (row.status === 'reconciled') {
        return row.transfer ? 'Traspaso entre cuentas' : 'Vinculado';
    }

    return row.posting?.counterpart
        ? `Contabilizado en ${row.posting.counterpart.code}`
        : 'Contabilizado';
}

export function MovementsInbox({
    accounts,
    accountId,
    bankCode,
    transactions,
    filters,
    ledgerAccounts,
    capabilities,
}: {
    accounts: { id: number; name: string }[];
    accountId: number | null;
    bankCode: string | null;
    transactions: {
        data: InboxMovement[];
        links: PaginationLink[];
        total: number;
    };
    filters: Record<string, string | number | undefined>;
    ledgerAccounts: LedgerOption[];
    capabilities: Capabilities;
}) {
    const [selected, setSelected] = useState<number[]>([]);
    const selectable = capabilities.accounting
        ? transactions.data.filter((row) => row.status === 'pending')
        : [];
    const chosen = selectable.filter((row) => selected.includes(row.id));
    const toggle = (id: number) =>
        setSelected((current) =>
            current.includes(id)
                ? current.filter((item) => item !== id)
                : [...current, id],
        );

    return (
        <Panel title="Movimientos">
            <Form
                action="/banking"
                method="get"
                className="finance-controls finance-inbox-filters"
            >
                <input type="hidden" name="tab" value="movements" />
                <label>
                    Cuenta
                    <select name="account" defaultValue={accountId ?? ''}>
                        {accounts.map((account) => (
                            <option key={account.id} value={account.id}>
                                {account.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Mostrar
                    <select name="status" defaultValue={filters.status ?? ''}>
                        <option value="open">Por revisar</option>
                        <option value="">Todos</option>
                        <option value="reconciled">Vinculados</option>
                        <option value="accounted">Contabilizados</option>
                    </select>
                </label>
                <label>
                    Buscar
                    <Input
                        name="search"
                        defaultValue={filters.search}
                        placeholder="Concepto o referencia"
                    />
                </label>
                <label>
                    Desde
                    <Input
                        name="from"
                        type="date"
                        defaultValue={filters.from}
                    />
                </label>
                <label>
                    Hasta
                    <Input name="to" type="date" defaultValue={filters.to} />
                </label>
                <Button variant="outline">Filtrar</Button>
            </Form>
            {selectable.length > 0 && accountId && (
                <div
                    className="finance-bulk-bar"
                    role="region"
                    aria-label="Selección"
                >
                    <label>
                        <input
                            type="checkbox"
                            checked={chosen.length === selectable.length}
                            onChange={(event) =>
                                setSelected(
                                    event.target.checked
                                        ? selectable.map((row) => row.id)
                                        : [],
                                )
                            }
                        />{' '}
                        {chosen.length
                            ? `${chosen.length} seleccionados`
                            : 'Seleccionar todos los de esta página'}
                    </label>
                    <MovementGroupsDialog
                        accountId={accountId}
                        accounts={ledgerAccounts}
                        bankCode={bankCode}
                    />
                    <BulkPostDialog
                        rows={chosen}
                        accountId={accountId}
                        accounts={ledgerAccounts}
                        bankCode={bankCode}
                        onDone={() => setSelected([])}
                    />
                </div>
            )}
            <div className="finance-table-scroll">
                <table className="finance-bank-table finance-inbox-table">
                    <thead>
                        <tr>
                            {selectable.length > 0 && (
                                <th>
                                    <span className="sr-only">Seleccionar</span>
                                </th>
                            )}
                            <th>Fecha</th>
                            <th>Concepto</th>
                            <th>Importe</th>
                            <th>Estado</th>
                            <th>
                                <span className="sr-only">Acción</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {transactions.data.map((row) => (
                            <tr key={row.id}>
                                {selectable.length > 0 && (
                                    <td data-label="Seleccionar">
                                        {row.status === 'pending' && (
                                            <input
                                                type="checkbox"
                                                aria-label={`Seleccionar ${row.concept?.title ?? row.description}`}
                                                checked={selected.includes(
                                                    row.id,
                                                )}
                                                onChange={() => toggle(row.id)}
                                            />
                                        )}
                                    </td>
                                )}
                                <td data-label="Fecha">
                                    {date(row.booked_on)}
                                </td>
                                <td data-label="Concepto">
                                    <div>
                                        <span title={row.description}>
                                            {row.concept?.title ??
                                                row.description}
                                        </span>
                                        {(row.concept?.category ||
                                            row.concept?.detail) && (
                                            <small>
                                                {[
                                                    row.concept?.category,
                                                    row.concept?.detail,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </small>
                                        )}
                                        {row.card && (
                                            <small>
                                                {`Tarjeta: ${row.card.name} · •••• ${row.card.identifier_last_four}`}
                                            </small>
                                        )}
                                        {row.rule_suggestion &&
                                            isOpen(row) &&
                                            !row.rule_suggestion.conflict && (
                                                <small>
                                                    Regla «
                                                    {
                                                        row.rule_suggestion
                                                            .rule_name
                                                    }
                                                    »:{' '}
                                                    {
                                                        row.rule_suggestion
                                                            .ledger_account.code
                                                    }
                                                </small>
                                            )}
                                    </div>
                                </td>
                                <td
                                    data-label="Importe"
                                    className={
                                        Number(row.amount) < 0
                                            ? 'finance-amount-out'
                                            : 'finance-amount-in'
                                    }
                                >
                                    {money(row.amount)}
                                </td>
                                <td data-label="Estado">
                                    <div>
                                        {statusLabel(row)}
                                        {row.status === 'partial' && (
                                            <small>
                                                Pendiente:{' '}
                                                {money(
                                                    row.reconciliation_details
                                                        ?.remaining ?? null,
                                                )}
                                            </small>
                                        )}
                                    </div>
                                </td>
                                <td data-label="Acción">
                                    {accountId && isOpen(row) ? (
                                        <ResolveDialog
                                            row={row}
                                            accountId={accountId}
                                            accounts={ledgerAccounts}
                                            bankCode={bankCode}
                                            capabilities={capabilities}
                                        />
                                    ) : row.transfer &&
                                      !row.transfer.reversed_at &&
                                      capabilities.manage ? (
                                        <UndoDialog
                                            label="Deshacer traspaso"
                                            title="Deshacer el traspaso entre cuentas"
                                            description="Se anula el asiento del traspaso con un asiento inverso y los dos movimientos vuelven a «Por revisar»."
                                            action={`/banking/transfers/${row.transfer.id}/reverse`}
                                        />
                                    ) : row.status === ACCOUNTED &&
                                      row.posting &&
                                      !row.posting.reversed_at &&
                                      capabilities.accounting ? (
                                        <UndoDialog
                                            label="Deshacer"
                                            title="Deshacer la contabilización"
                                            description="Se anula el asiento con un asiento inverso y el movimiento vuelve a «Por revisar». El asiento original se conserva."
                                            action={`/banking/postings/${row.posting.id}/reverse`}
                                        />
                                    ) : accountId &&
                                      row.status === 'reconciled' &&
                                      capabilities.reconcile ? (
                                        <MovementReview
                                            row={row}
                                            accountId={accountId}
                                            canMatch={false}
                                            canCorrect={
                                                capabilities.correctReconciliation ===
                                                true
                                            }
                                        />
                                    ) : null}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {transactions.data.length === 0 && (
                <Empty>
                    {filters.status === 'open'
                        ? 'No quedan movimientos por revisar en esta cuenta.'
                        : 'No hay movimientos con estos filtros.'}
                </Empty>
            )}
            <PaginationBar
                links={transactions.links}
                total={transactions.total}
                noun="movimientos"
            />
            {filters.status === 'open' && (
                <p>
                    <Link
                        href={`/banking?account=${accountId ?? ''}&tab=movements&status=`}
                    >
                        Ver también los ya resueltos
                    </Link>
                </p>
            )}
        </Panel>
    );
}
