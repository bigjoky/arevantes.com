import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { AccountPicker } from '@/components/banking/movements-inbox';
import type { LedgerOption } from '@/components/banking/movements-inbox';
import { Empty, Panel, date } from '@/components/billing/workspace';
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
import { Textarea } from '@/components/ui/textarea';

type Payment = { id: number; date: string; label: string; href: string | null };
type Document = { label: string; date: string; href: string };
type Row = {
    key: string;
    movement_id: number | null;
    date: string;
    description: string;
    reference: string | null;
    amount: number;
    status: 'pending' | 'matched' | 'accounted' | 'dismissed' | 'missing';
    card: string | null;
    resolution: string | null;
    href: string | null;
    payments: Payment[];
    documents: Document[];
};
export type CardStatementData = {
    card: {
        id: number;
        name: string;
        type: 'credit_card' | 'debit_card' | 'credit_facility';
        last_four: string | null;
        currency: string;
        bank_account: { id: number; name: string } | null;
        account_code: string | null;
        is_active: boolean;
    };
    month: string;
    previous: string;
    next: string;
    rows: Row[];
    totals: {
        purchases: number;
        refunds: number;
        pending: number;
        missing: number;
    };
    bills: { id: number; date: string; account: string; amount: number }[];
    imports: {
        id: number;
        filename: string;
        date: string;
        created: number;
        duplicates: number;
        rolled_back: boolean;
        can_rollback: boolean;
    }[];
};
type CardOption = {
    id: number;
    name: string;
    type: string;
    identifier_last_four: string | null;
    ledger_account_id: number | null;
    is_active: boolean;
};
type Capabilities = {
    manage: boolean;
    accounting: boolean;
    reconcile?: boolean;
    correctReconciliation?: boolean;
};
type Preview = {
    created: number;
    duplicates: number;
    rows: {
        booked_on: string;
        amount: string;
        description: string;
        is_new: boolean;
    }[];
};

const money = (value: string | number, currency: string) =>
    new Intl.NumberFormat('es-ES', { style: 'currency', currency }).format(
        Number(value),
    );

function Errors({ errors }: { errors: Record<string, string> }) {
    return Object.entries(errors).map(([key, error]) => (
        <p role="alert" key={key}>
            {error}
        </p>
    ));
}

function ReasonDialog({
    label,
    title,
    description,
    action,
    method = 'post',
}: {
    label: string;
    title: string;
    description: string;
    action: string;
    method?: 'post' | 'delete';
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
                    method={method}
                    className="finance-form"
                    onSuccess={() => setOpen(false)}
                >
                    {({ errors, processing }) => (
                        <>
                            <label>
                                Motivo
                                <Textarea
                                    name="reason"
                                    minLength={5}
                                    maxLength={500}
                                    required
                                />
                            </label>
                            <Errors errors={errors} />
                            <Button disabled={processing}>Confirmar</Button>
                        </>
                    )}
                </ProjectForm>
            </DialogContent>
        </Dialog>
    );
}

/** Links, posts or dismisses one line of a credit card statement. */
function ResolveCardMovement({
    row,
    currency,
    accounts,
    cardAccount,
    capabilities,
}: {
    row: Row;
    currency: string;
    accounts: LedgerOption[];
    cardAccount: string | null;
    capabilities: Capabilities;
}) {
    const [open, setOpen] = useState(false);
    const [posting, setPosting] = useState(false);
    const [code, setCode] = useState('');
    const [name, setName] = useState('');
    const action = `/banking/card-movements/${row.movement_id}`;
    const isNew =
        code !== '' && !accounts.some((account) => account.code === code);
    const change = (value: boolean) => {
        setOpen(value);

        if (!value) {
            setPosting(false);
            setCode('');
            setName('');
        }
    };

    return (
        <Dialog open={open} onOpenChange={change}>
            <Button size="sm" onClick={() => setOpen(true)}>
                Resolver
            </Button>
            <DialogContent className="finance-mobile-dialog max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Resolver movimiento de la tarjeta</DialogTitle>
                    <DialogDescription>
                        {date(row.date)} · {row.description} ·{' '}
                        <strong>{money(row.amount, currency)}</strong>
                    </DialogDescription>
                </DialogHeader>
                {!posting && (
                    <div className="finance-resolve-options">
                        {row.payments.map((payment) => (
                            <ProjectForm
                                key={payment.id}
                                action={`${action}/match`}
                                method="post"
                                className="finance-resolve-option is-suggested"
                                onSuccess={() => change(false)}
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="payment"
                                            value={payment.id}
                                        />
                                        <strong>{payment.label}</strong>
                                        <span>
                                            Pago registrado con esta tarjeta el{' '}
                                            {date(payment.date)}, por el mismo
                                            importe. Vincularlo no crea ningún
                                            asiento.
                                        </span>
                                        <Errors errors={errors} />
                                        {capabilities.reconcile && (
                                            <Button
                                                size="sm"
                                                className="justify-self-start"
                                                disabled={processing}
                                            >
                                                Vincular a este pago
                                            </Button>
                                        )}
                                    </>
                                )}
                            </ProjectForm>
                        ))}
                        {row.documents.map((document) => (
                            <Link
                                key={document.href}
                                href={document.href}
                                className="finance-resolve-option"
                            >
                                <strong>{document.label}</strong>
                                <span>
                                    Sin pagar, del {date(document.date)} y por
                                    el mismo importe. Ábrelo y registra el pago
                                    con esta tarjeta; después podrás vincularlo
                                    aquí.
                                </span>
                            </Link>
                        ))}
                        {capabilities.accounting && (
                            <button
                                type="button"
                                className="finance-resolve-option"
                                onClick={() => setPosting(true)}
                            >
                                <strong>Contabilizar directamente</strong>
                                <span>
                                    Para comisiones, intereses o compras sin
                                    factura: eliges la cuenta del gasto.
                                </span>
                            </button>
                        )}
                        {capabilities.manage && (
                            <ReasonDialog
                                label="Descartar sin contabilizar"
                                title="Descartar el movimiento"
                                description="Para líneas que no necesitan asiento propio, como el pago del recibo, que se contabiliza en los movimientos del banco."
                                action={`${action}/dismiss`}
                            />
                        )}
                    </div>
                )}
                {posting && (
                    <>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="justify-self-start"
                            onClick={() => setPosting(false)}
                        >
                            Volver a las opciones
                        </Button>
                        <ProjectForm
                            action={`${action}/post`}
                            method="post"
                            className="finance-form"
                            onSuccess={() => change(false)}
                        >
                            {({ errors, processing }) => (
                                <>
                                    <p>
                                        Se crea un asiento entre la cuenta que
                                        elijas y la deuda de la tarjeta (
                                        {cardAccount}).
                                    </p>
                                    <div>
                                        <span>Cuenta contable</span>
                                        <AccountPicker
                                            id={`card-posting-${row.movement_id}`}
                                            accounts={accounts}
                                            amount={-1}
                                            exclude={cardAccount}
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
                                    <Errors errors={errors} />
                                    <Button
                                        disabled={
                                            processing ||
                                            code === '' ||
                                            (isNew && name.trim() === '')
                                        }
                                    >
                                        {processing
                                            ? 'Contabilizando…'
                                            : 'Contabilizar'}
                                    </Button>
                                </>
                            )}
                        </ProjectForm>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

function CardImport({
    cardId,
    currency,
}: {
    cardId: number;
    currency: string;
}) {
    const [file, setFile] = useState<File | null>(null);
    const [sign, setSign] = useState('negative');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [version, setVersion] = useState(0);

    const check = async () => {
        if (!file || busy) {
            return;
        }

        setBusy(true);
        setPreview(null);
        setError(null);

        try {
            const body = new FormData();
            body.append('statement', file);
            body.append('purchase_sign', sign);
            const token = document
                .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.getAttribute('content');
            const response = await fetch(
                `/banking/cards/${cardId}/import/preview`,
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
            const isJson = response.headers
                .get('content-type')
                ?.includes('application/json');

            if (response.status === 419 || response.status === 401 || !isJson) {
                throw new Error(
                    'La sesión ha caducado o la respuesta no es válida. Recarga la página.',
                );
            }

            const payload = await response.json();

            if (!response.ok) {
                throw new Error(
                    String(
                        Object.values(payload.errors ?? {}).flat()[0] ??
                            payload.message ??
                            'No se ha podido leer el extracto.',
                    ),
                );
            }

            setPreview(payload as Preview);
        } catch (reason) {
            setError(
                reason instanceof Error
                    ? reason.message
                    : 'No se ha podido leer el extracto.',
            );
        } finally {
            setBusy(false);
        }
    };

    const save = () =>
        router.post(
            `/banking/cards/${cardId}/import`,
            { statement: file, purchase_sign: sign },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setFile(null);
                    setPreview(null);
                    setVersion((current) => current + 1);
                },
                onError: (errors) =>
                    setError(
                        String(
                            Object.values(errors)[0] ??
                                'No se ha podido importar el extracto.',
                        ),
                    ),
            },
        );

    return (
        <div className="finance-form">
            <p>
                Descarga de tu banco los movimientos de la tarjeta en CSV, con
                fecha, concepto e importe. Los repetidos no se duplican.
            </p>
            <div className="finance-controls">
                <label>
                    Extracto de la tarjeta (CSV)
                    <Input
                        key={version}
                        type="file"
                        accept=".csv,.txt,text/csv,text/plain"
                        onChange={(event) => {
                            setFile(event.target.files?.[0] ?? null);
                            setPreview(null);
                            setError(null);
                        }}
                    />
                </label>
                <label>
                    Las compras aparecen en
                    <select
                        value={sign}
                        onChange={(event) => {
                            setSign(event.target.value);
                            setPreview(null);
                        }}
                    >
                        <option value="negative">Negativo (-25,00)</option>
                        <option value="positive">Positivo (25,00)</option>
                    </select>
                </label>
                <Button
                    type="button"
                    variant="outline"
                    disabled={!file || busy}
                    onClick={() => void check()}
                >
                    Comprobar
                </Button>
            </div>
            {error && <p role="alert">{error}</p>}
            {preview && (
                <>
                    <ul className="finance-group-movements">
                        {preview.rows.map((row, index) => (
                            <li key={index}>
                                <label>
                                    <span>{date(row.booked_on)}</span>
                                    <span>{row.description}</span>
                                    <small>
                                        {Number(row.amount) < 0
                                            ? 'Compra'
                                            : 'Abono'}
                                        {row.is_new ? '' : ' · ya importado'}
                                    </small>
                                    <strong>
                                        {money(row.amount, currency)}
                                    </strong>
                                </label>
                            </li>
                        ))}
                    </ul>
                    <div className="finance-allocation-total">
                        <span>
                            {`${preview.created} nuevos · ${preview.duplicates} ya importados. Comprueba que las compras salen como «Compra».`}
                        </span>
                        <Button
                            type="button"
                            disabled={busy || preview.created === 0}
                            onClick={save}
                        >
                            Importar movimientos
                        </Button>
                    </div>
                </>
            )}
        </div>
    );
}

function status(row: Row, debit: boolean) {
    switch (row.status) {
        case 'pending':
            return 'Por revisar';
        case 'matched':
            return 'Vinculado a un pago';
        case 'accounted':
            return 'Contabilizado';
        case 'dismissed':
            return 'Descartado';
        default:
            return debit
                ? 'Aún no vinculado al banco'
                : 'No está en el extracto';
    }
}

export function CardStatement({
    data,
    cards,
    accountId,
    ledgerAccounts,
    capabilities,
}: {
    data: CardStatementData | null;
    cards: CardOption[];
    accountId: number | null;
    ledgerAccounts: LedgerOption[];
    capabilities: Capabilities;
}) {
    if (!data) {
        return (
            <Panel title="Movimientos de las tarjetas">
                <Empty>
                    Añade una tarjeta para ver aquí lo que se paga con ella.
                </Empty>
            </Panel>
        );
    }

    const { card, totals } = data;
    const debit = card.type === 'debit_card';
    const credit = card.type === 'credit_card';
    const facility = card.type === 'credit_facility';
    const href = (cardId: number, month?: string) =>
        `/banking?account=${accountId ?? ''}&tab=cards&card=${cardId}${month ? `&month=${month}` : ''}`;
    const ledger = cards.find((item) => item.id === card.id)?.ledger_account_id;
    const sharedLedger =
        cards.filter(
            (item) =>
                item.type === 'credit_card' &&
                ledger !== null &&
                item.ledger_account_id === ledger,
        ).length > 1;
    const canUndo = (row: Row) =>
        row.status === 'matched'
            ? capabilities.correctReconciliation === true
            : row.status === 'accounted'
              ? capabilities.accounting
              : row.status === 'dismissed' && capabilities.manage;

    return (
        <>
            <Panel title="Movimientos de las tarjetas">
                <div className="finance-controls">
                    <label>
                        Tarjeta
                        <select
                            value={card.id}
                            onChange={(event) =>
                                router.get(href(Number(event.target.value)))
                            }
                        >
                            {cards.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {`${item.name}${item.identifier_last_four ? ` · •••• ${item.identifier_last_four}` : ''}${item.is_active ? '' : ' (inactiva)'}`}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Mes
                        <Input
                            key={data.month}
                            type="month"
                            defaultValue={data.month}
                            onChange={(event) => {
                                if (/^\d{4}-\d{2}$/.test(event.target.value)) {
                                    router.get(
                                        href(card.id, event.target.value),
                                    );
                                }
                            }}
                        />
                    </label>
                    <Button variant="outline" asChild>
                        <Link href={href(card.id, data.previous)}>
                            Mes anterior
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={href(card.id, data.next)}>
                            Mes siguiente
                        </Link>
                    </Button>
                </div>
                <p>
                    {debit
                        ? `Lo que se paga con esta tarjeta sale de ${card.bank_account?.name ?? 'su cuenta'}. Se muestran los movimientos en los que el banco indica la tarjeta y los pagos registrados con ella.`
                        : 'Las compras a crédito no aparecen una a una en la cuenta del banco: importa el extracto de la tarjeta para comprobarlas.'}
                </p>
                <div className="finance-four">
                    {[
                        ['Compras', money(totals.purchases, card.currency)],
                        ['Abonos', money(totals.refunds, card.currency)],
                        ['Por revisar', String(totals.pending)],
                        [
                            debit
                                ? 'Pagos sin vincular al banco'
                                : 'Pagos que no están en el extracto',
                            String(totals.missing),
                        ],
                    ].map(([label, value]) => (
                        <div key={label}>
                            <span>{label}</span>
                            <strong className="mt-2 block text-xl">
                                {value}
                            </strong>
                        </div>
                    ))}
                </div>
                {data.rows.length > 0 ? (
                    <div className="finance-table-scroll">
                        <table className="finance-bank-table finance-inbox-table">
                            <thead>
                                <tr>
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
                                {data.rows.map((row) => (
                                    <tr key={row.key}>
                                        <td data-label="Fecha">
                                            {date(row.date)}
                                        </td>
                                        <td data-label="Concepto">
                                            <div>
                                                <span>{row.description}</span>
                                                {facility && row.card && (
                                                    <small>{row.card}</small>
                                                )}
                                            </div>
                                        </td>
                                        <td
                                            data-label="Importe"
                                            className={
                                                row.amount < 0
                                                    ? 'finance-amount-out'
                                                    : 'finance-amount-in'
                                            }
                                        >
                                            {money(row.amount, card.currency)}
                                        </td>
                                        <td data-label="Estado">
                                            <div>
                                                {status(row, debit)}
                                                {row.resolution && (
                                                    <small>
                                                        {row.resolution}
                                                    </small>
                                                )}
                                            </div>
                                        </td>
                                        <td data-label="Acción">
                                            <div className="flex flex-wrap gap-2">
                                                {row.movement_id &&
                                                    row.status === 'pending' &&
                                                    (capabilities.manage ||
                                                        capabilities.accounting) && (
                                                        <ResolveCardMovement
                                                            row={row}
                                                            currency={
                                                                card.currency
                                                            }
                                                            accounts={
                                                                ledgerAccounts
                                                            }
                                                            cardAccount={
                                                                card.account_code
                                                            }
                                                            capabilities={
                                                                capabilities
                                                            }
                                                        />
                                                    )}
                                                {row.href && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        asChild
                                                    >
                                                        <Link href={row.href}>
                                                            {debit
                                                                ? 'Ver en el banco'
                                                                : 'Ver documento'}
                                                        </Link>
                                                    </Button>
                                                )}
                                                {row.movement_id &&
                                                    canUndo(row) && (
                                                        <ReasonDialog
                                                            label="Deshacer"
                                                            title="Deshacer y volver a revisar"
                                                            description="El movimiento vuelve a «Por revisar». Si tenía un asiento, se anula con otro inverso y el original se conserva."
                                                            action={`/banking/card-movements/${row.movement_id}/undo`}
                                                        />
                                                    )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <Empty>
                        {debit
                            ? 'No hay movimientos ni pagos de esta tarjeta en este mes.'
                            : 'No hay movimientos importados ni pagos registrados en este mes.'}
                    </Empty>
                )}
            </Panel>
            {!debit && (
                <Panel title="Recibos cargados en el banco este mes">
                    {data.bills.length > 0 ? (
                        data.bills.map((bill) => (
                            <div
                                className="finance-movement-card"
                                key={bill.id}
                            >
                                <strong>
                                    {money(bill.amount, card.currency)}
                                </strong>
                                <span>
                                    {date(bill.date)} · {bill.account}
                                </span>
                            </div>
                        ))
                    ) : (
                        <p>
                            Ningún recibo contabilizado este mes contra la deuda
                            de la tarjeta.
                        </p>
                    )}
                    {sharedLedger && (
                        <p>
                            Varias tarjetas usan la cuenta contable{' '}
                            {card.account_code}, así que estos recibos pueden
                            incluir compras de todas ellas.
                        </p>
                    )}
                </Panel>
            )}
            {credit && (
                <Panel title={`Importar extracto · ${card.name}`}>
                    {capabilities.manage ? (
                        <CardImport
                            key={card.id}
                            cardId={card.id}
                            currency={card.currency}
                        />
                    ) : (
                        <p>
                            Tu usuario puede consultar los movimientos, pero no
                            importar extractos.
                        </p>
                    )}
                    {data.imports.map((item) => (
                        <div className="finance-movement-card" key={item.id}>
                            <strong>{item.filename}</strong>
                            <span>
                                {`${date(item.date)} · ${item.created} movimientos nuevos · ${item.duplicates} repetidos`}
                            </span>
                            {item.rolled_back && (
                                <small>Importación deshecha</small>
                            )}
                            {item.can_rollback && capabilities.manage && (
                                <ReasonDialog
                                    label="Deshacer importación"
                                    title="Deshacer la importación"
                                    description="Se eliminan los movimientos por revisar que creó este archivo. La importación y el motivo quedan registrados."
                                    action={`/banking/card-imports/${item.id}`}
                                    method="delete"
                                />
                            )}
                        </div>
                    ))}
                </Panel>
            )}
        </>
    );
}
