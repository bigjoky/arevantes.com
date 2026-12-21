import { useCallback, useEffect, useState } from 'react';
import { AccountPicker } from '@/components/banking/movements-inbox';
import type { LedgerOption } from '@/components/banking/movements-inbox';
import { date, money } from '@/components/billing/workspace';
import Dialog from '@/components/projects/protected-dialog';
import ProjectForm from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import {
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Group = {
    key: string;
    kind: 'payroll' | 'social_security' | 'card' | 'fees' | 'taxes';
    title: string;
    account_code: string | null;
    count: number;
    total: number;
    movements: {
        id: number;
        booked_on: string;
        amount: number;
        registered: boolean;
    }[];
};

const hints: Record<Group['kind'], string> = {
    payroll:
        'Salda lo pendiente de pagar al personal. El gasto debe estar en el asiento de la nómina.',
    social_security:
        'Salda la deuda con la Seguridad Social. El gasto debe estar en el asiento de la nómina.',
    card: 'Reduce la deuda de la tarjeta. Las compras deben estar registradas como pagadas con ella.',
    fees: 'Si el cargo son intereses, cambia la cuenta a una de intereses (662).',
    taxes: 'Marca solo tasas y tributos. El pago de un modelo (IVA, retenciones…) se vincula con «Resolver».',
};

function GroupForm({
    group,
    accountId,
    accounts,
    bankCode,
    onDone,
}: {
    group: Group;
    accountId: number;
    accounts: LedgerOption[];
    bankCode: string | null;
    onDone: () => void;
}) {
    const [code, setCode] = useState(group.account_code ?? '');
    const [selected, setSelected] = useState<number[]>(() =>
        group.kind === 'taxes'
            ? []
            : group.movements
                  .filter((movement) => !movement.registered)
                  .map((movement) => movement.id),
    );
    const chosen = group.movements.filter((movement) =>
        selected.includes(movement.id),
    );
    const total = chosen.reduce((sum, movement) => sum + movement.amount, 0);

    return (
        <ProjectForm
            action={`/banking/accounts/${accountId}/transactions/bulk-post`}
            method="post"
            className="finance-form"
            onSuccess={onDone}
        >
            {({ errors, processing }) => (
                <>
                    <p>{hints[group.kind]}</p>
                    <ul className="finance-group-movements">
                        {group.movements.map((movement) => (
                            <li key={movement.id}>
                                <label>
                                    <input
                                        type="checkbox"
                                        checked={selected.includes(movement.id)}
                                        onChange={() =>
                                            setSelected((current) =>
                                                current.includes(movement.id)
                                                    ? current.filter(
                                                          (id) =>
                                                              id !==
                                                              movement.id,
                                                      )
                                                    : [...current, movement.id],
                                            )
                                        }
                                    />
                                    <span>{date(movement.booked_on)}</span>
                                    {movement.registered && (
                                        <small>Puede estar ya registrado</small>
                                    )}
                                    <strong>{money(movement.amount)}</strong>
                                </label>
                            </li>
                        ))}
                    </ul>
                    {chosen.map((movement) => (
                        <input
                            key={movement.id}
                            type="hidden"
                            name="transaction_ids[]"
                            value={movement.id}
                        />
                    ))}
                    <div>
                        <span>Cuenta contable</span>
                        <AccountPicker
                            id={`group-account-${group.key}`}
                            accounts={accounts}
                            amount={group.total}
                            exclude={bankCode}
                            value={code}
                            onChange={setCode}
                            allowNew={false}
                        />
                    </div>
                    <input type="hidden" name="account_code" value={code} />
                    {Object.entries(errors).map(([key, error]) => (
                        <p role="alert" key={key}>
                            {error}
                        </p>
                    ))}
                    <div className="finance-allocation-total">
                        <span>
                            {`${chosen.length} seleccionados · ${money(total)}`}
                        </span>
                        <Button
                            disabled={
                                processing || code === '' || chosen.length === 0
                            }
                        >
                            {processing
                                ? 'Contabilizando…'
                                : 'Contabilizar grupo'}
                        </Button>
                    </div>
                </>
            )}
        </ProjectForm>
    );
}

export function MovementGroupsDialog({
    accountId,
    accounts,
    bankCode,
}: {
    accountId: number;
    accounts: LedgerOption[];
    bankCode: string | null;
}) {
    const [open, setOpen] = useState(false);
    const [groups, setGroups] = useState<Group[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState<string | null>(null);
    const load = useCallback(async () => {
        setFailed(false);

        try {
            const response = await fetch(
                `/banking/accounts/${accountId}/movement-groups`,
                { headers: { Accept: 'application/json' } },
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            setGroups(((await response.json()) as { groups: Group[] }).groups);
        } catch {
            setFailed(true);
        }
    }, [accountId]);

    useEffect(() => {
        if (open) {
            // The list is only needed, and only fresh, while the dialog is open.
            void Promise.resolve().then(load);
        }
    }, [open, load]);

    const current = groups?.find((group) => group.key === active);

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);

                if (!value) {
                    setActive(null);
                    setGroups(null);
                }
            }}
        >
            <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                Resolver por grupos
            </Button>
            <DialogContent className="finance-mobile-dialog max-h-[90dvh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {current ? current.title : 'Resolver por grupos'}
                    </DialogTitle>
                    <DialogDescription>
                        {current
                            ? 'Se crea un asiento por movimiento con la misma cuenta. Se puede deshacer desde cada movimiento.'
                            : 'Movimientos que el banco ya identifica, con una cuenta propuesta. Nada se contabiliza hasta que lo confirmes.'}
                    </DialogDescription>
                </DialogHeader>
                {failed ? (
                    <p role="alert">
                        No se han podido cargar los grupos.{' '}
                        <Button size="sm" variant="outline" onClick={load}>
                            Reintentar
                        </Button>
                    </p>
                ) : groups === null ? (
                    <p role="status">Buscando grupos…</p>
                ) : current ? (
                    <>
                        <div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => setActive(null)}
                            >
                                Volver a los grupos
                            </Button>
                        </div>
                        <GroupForm
                            key={current.key}
                            group={current}
                            accountId={accountId}
                            accounts={accounts}
                            bankCode={bankCode}
                            onDone={() => {
                                setActive(null);
                                void load();
                            }}
                        />
                    </>
                ) : groups.length === 0 ? (
                    <p>
                        No hay grupos por resolver. El resto de movimientos se
                        revisa uno a uno.
                    </p>
                ) : (
                    <div className="finance-resolve-options">
                        {groups.map((group) => (
                            <button
                                key={group.key}
                                type="button"
                                className="finance-resolve-option"
                                onClick={() => setActive(group.key)}
                            >
                                <strong>{group.title}</strong>
                                <span>
                                    {`${group.count} ${group.count === 1 ? 'movimiento' : 'movimientos'} · ${money(group.total)}`}
                                </span>
                                <span>
                                    {group.account_code
                                        ? `Cuenta propuesta: ${group.account_code}`
                                        : 'Elige la cuenta'}
                                </span>
                            </button>
                        ))}
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
