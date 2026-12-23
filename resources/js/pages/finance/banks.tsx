import '@/../css/finance-mobile.css';
import '@/../css/finance.css';
import { Head, Link } from '@inertiajs/react';
import {
    AccountDialog,
    FinancialProducts,
    ImportRollbackDialog,
    StatementImportPanel,
    ReconciliationRules,
} from '@/components/banking/bank-tools';
import type { BankingPageProps } from '@/components/banking/bank-tools';
import { CardStatement } from '@/components/banking/card-statement';
import type { CardStatementData } from '@/components/banking/card-statement';
import { MovementsInbox } from '@/components/banking/movements-inbox';
import type { InboxMovement } from '@/components/banking/movements-inbox';
import { UnmatchedOperationsPanel } from '@/components/banking/reconciliation-workspace';
import type { ReconciliationExtras } from '@/components/banking/reconciliation-workspace';
import { Panel, Empty, money, date } from '@/components/billing/workspace';
import Form from '@/components/finance/protected-form';
import { PageShell, PageHeader } from '@/components/page-shell';
import Dialog from '@/components/projects/protected-dialog';
import ProjectForm from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import {
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { FinanceAccounts } from './workspace';
import type { Account } from './workspace';
function OpeningBalanceNotice({ account }: { account: Account }) {
    const proposal = account.opening_proposal;

    if (!proposal) {
        return null;
    }

    return (
        <Panel title={`Saldo inicial de ${account.name}`}>
            <p>
                El primer extracto importado empieza el{' '}
                {date(proposal.statement_from)} con un saldo de{' '}
                {money(proposal.amount)}, pero la cuenta tiene registrado{' '}
                {money(proposal.current)}. Por eso el saldo que ves no coincide
                con el del banco.
            </p>
            <Dialog>
                <DialogTrigger asChild>
                    <Button>Ajustar saldo inicial</Button>
                </DialogTrigger>
                <DialogContent className="finance-mobile-dialog">
                    <DialogHeader>
                        <DialogTitle>Ajustar saldo inicial</DialogTitle>
                    </DialogHeader>
                    <p>
                        El saldo inicial de {account.name} pasará de{' '}
                        {money(proposal.current)} a {money(proposal.amount)}. No
                        se modifican movimientos ni asientos, y el cambio queda
                        registrado.
                    </p>
                    <ProjectForm
                        action={`/banking/accounts/${account.id}/opening-balance`}
                        method="post"
                        className="finance-form"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="import_id"
                                    value={proposal.import_id}
                                />
                                <input
                                    type="hidden"
                                    name="amount"
                                    value={proposal.amount}
                                />
                                {Object.entries(errors).map(([key, error]) => (
                                    <p role="alert" key={key}>
                                        {error}
                                    </p>
                                ))}
                                <Button disabled={processing}>
                                    Confirmar ajuste
                                </Button>
                            </>
                        )}
                    </ProjectForm>
                </DialogContent>
            </Dialog>
        </Panel>
    );
}
type Props = BankingPageProps &
    ReconciliationExtras & {
        financeAccounts: Account[] | null;
        capabilities: {
            manage: boolean;
            accounting: boolean;
            reconcile?: boolean;
            correctReconciliation?: boolean;
        };
        bankTab: string;
        cardStatement: CardStatementData | null;
    };
export default function BanksWorkspace(p: Props) {
    const tab = p.bankTab;

    return (
        <PageShell className="finance-workspace finance-banks">
            <Head title="Bancos y conciliación" />
            <PageHeader
                title="Bancos y conciliación"
                description="Gestiona tus cuentas bancarias e identifica y concilia los movimientos."
                breadcrumbs={[
                    { title: 'Finanzas', href: '/finance' },
                    { title: 'Bancos y conciliación', href: '/banking' },
                ]}
                actions={
                    p.capabilities.manage ? (
                        <div className="flex gap-2">
                            <Button variant="outline" asChild>
                                <Link
                                    href={`/banking?account=${p.selectedAccount?.id ?? ''}&tab=import`}
                                >
                                    Importar extracto
                                </Link>
                            </Button>
                            <AccountDialog />
                        </div>
                    ) : undefined
                }
            />
            <nav className="finance-tabs" aria-label="Vistas bancarias">
                {[
                    ['accounts', 'Cuentas'],
                    ['movements', 'Movimientos'],
                    ['cards', 'Tarjetas'],
                    ['import', 'Importación'],
                    ['rules', 'Reglas'],
                ].map(([key, label]) => (
                    <Link
                        key={key}
                        href={`/banking?account=${p.selectedAccount?.id ?? ''}&tab=${key}`}
                        aria-current={tab === key ? 'page' : undefined}
                    >
                        {label}
                    </Link>
                ))}
            </nav>
            {tab === 'accounts' && (
                <>
                    {p.capabilities.manage &&
                        (p.financeAccounts ?? [])
                            .filter((a) => a.opening_proposal)
                            .map((a) => (
                                <OpeningBalanceNotice key={a.id} account={a} />
                            ))}
                    <FinanceAccounts accounts={p.financeAccounts ?? []} />
                    {p.selectedAccount && p.capabilities.manage && (
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button variant="outline">
                                    Editar cuenta seleccionada
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="finance-mobile-dialog">
                                <DialogHeader>
                                    <DialogTitle>
                                        Editar cuenta bancaria
                                    </DialogTitle>
                                </DialogHeader>
                                <Form
                                    action={`/banking/accounts/${p.selectedAccount.id}`}
                                    method="patch"
                                    className="finance-form"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <label>
                                                Nombre
                                                <Input
                                                    name="name"
                                                    required
                                                    defaultValue={
                                                        p.selectedAccount?.name
                                                    }
                                                />
                                            </label>
                                            <label>
                                                Entidad
                                                <Input
                                                    name="bank_name"
                                                    defaultValue={
                                                        p.selectedAccount
                                                            ?.bank_name ?? ''
                                                    }
                                                />
                                            </label>
                                            <label>
                                                Estado
                                                <select
                                                    name="is_active"
                                                    defaultValue={
                                                        p.selectedAccount
                                                            ?.is_active
                                                            ? '1'
                                                            : '0'
                                                    }
                                                >
                                                    <option value="1">
                                                        Activa
                                                    </option>
                                                    <option value="0">
                                                        Inactiva
                                                    </option>
                                                </select>
                                            </label>
                                            {Object.entries(errors).map(
                                                ([key, error]) => (
                                                    <p role="alert" key={key}>
                                                        {error}
                                                    </p>
                                                ),
                                            )}
                                            <Button disabled={processing}>
                                                Guardar cuenta
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </DialogContent>
                        </Dialog>
                    )}
                    <Panel
                        title={`Banco frente a contabilidad${p.selectedAccount ? ` · ${p.selectedAccount.name}` : ''}`}
                    >
                        {p.control ? (
                            <>
                                <div className="finance-four">
                                    {[
                                        [
                                            `Saldo según el banco · ${date(p.control.periodTo)}`,
                                            p.control.statementBalance,
                                        ],
                                        [
                                            'Saldo en contabilidad',
                                            p.control.ledgerBalance,
                                        ],
                                        [
                                            'Pendiente de contabilizar',
                                            p.control.accountingDifference,
                                        ],
                                    ].map(([label, value]) => (
                                        <div key={String(label)}>
                                            <span>{label}</span>
                                            <strong className="mt-2 block text-xl">
                                                {money(Number(value))}
                                            </strong>
                                        </div>
                                    ))}
                                </div>
                                {!p.control.matchesStatement && (
                                    <p role="alert">
                                        Los movimientos importados no cuadran
                                        con el extracto: faltan o sobran{' '}
                                        {money(
                                            Math.abs(
                                                p.control.statementDifference,
                                            ),
                                        )}
                                        . Revisa la importación.
                                    </p>
                                )}
                                {!p.control.matchesAccounting && (
                                    <p>
                                        La diferencia desaparece al conciliar o
                                        contabilizar los movimientos por
                                        revisar.{' '}
                                        <Link
                                            href={`/banking?account=${p.selectedAccount?.id ?? ''}&tab=movements`}
                                        >
                                            Revisar movimientos
                                        </Link>
                                    </p>
                                )}
                            </>
                        ) : (
                            <Empty />
                        )}
                    </Panel>
                </>
            )}
            {tab === 'cards' && (
                <>
                    <FinancialProducts
                        products={p.products}
                        summaries={p.productSummary}
                        accounts={p.accounts}
                        liabilityAccounts={p.liabilityAccounts}
                        canManage={p.capabilities.manage}
                    />
                    <CardStatement
                        data={p.cardStatement}
                        cards={p.products}
                        accountId={p.selectedAccount?.id ?? null}
                        ledgerAccounts={p.ledgerAccounts}
                        capabilities={p.capabilities}
                    />
                </>
            )}
            {tab === 'import' &&
                (p.selectedAccount && p.capabilities.manage ? (
                    <Panel
                        title={`Importar extracto · ${p.selectedAccount.name}`}
                    >
                        <StatementImportPanel account={p.selectedAccount} />
                        {p.imports.map((i) => (
                            <div className="finance-movement-card" key={i.id}>
                                <strong>{i.filename}</strong>
                                <span>
                                    {i.created_transactions} movimientos nuevos
                                    · {i.duplicate_transactions} duplicados
                                </span>
                                <small>
                                    {i.rolled_back_at
                                        ? 'Importación revertida'
                                        : 'Registro conservado'}
                                </small>
                                {i.can_rollback && (
                                    <ImportRollbackDialog statementImport={i} />
                                )}
                            </div>
                        ))}
                    </Panel>
                ) : (
                    <Panel title="Importación de extractos">
                        <p>
                            Selecciona una cuenta y utiliza un usuario
                            autorizado para importar extractos CSV o Norma 43.
                        </p>
                    </Panel>
                ))}
            {tab === 'rules' &&
                (p.selectedAccount &&
                p.rulePreview &&
                p.capabilities.manage &&
                p.capabilities.accounting ? (
                    <ReconciliationRules
                        account={p.selectedAccount}
                        ledgerAccounts={p.ledgerAccounts}
                        rules={p.reconciliationRules}
                        preview={p.rulePreview}
                        runs={p.ruleRuns}
                    />
                ) : (
                    <Panel title="Reglas existentes">
                        {p.reconciliationRules.length ? (
                            p.reconciliationRules.map((r) => (
                                <div key={r.id}>
                                    <strong>{r.name}</strong>
                                    <p>
                                        {r.pattern} · versión{' '}
                                        {r.current_version} ·{' '}
                                        {r.is_active ? 'Activa' : 'Inactiva'}
                                    </p>
                                </div>
                            ))
                        ) : (
                            <Empty />
                        )}
                    </Panel>
                ))}
            {tab === 'movements' && (
                <>
                    <MovementsInbox
                        accounts={p.accounts}
                        accountId={p.selectedAccount?.id ?? null}
                        bankCode={
                            p.selectedAccount?.ledger_account?.code ?? null
                        }
                        transactions={
                            p.transactions as unknown as {
                                data: InboxMovement[];
                                links: {
                                    url: string | null;
                                    label: string;
                                    active: boolean;
                                }[];
                                total: number;
                            }
                        }
                        filters={p.filters}
                        ledgerAccounts={p.ledgerAccounts}
                        capabilities={p.capabilities}
                    />
                    <UnmatchedOperationsPanel
                        accountId={p.selectedAccount?.id ?? null}
                        extras={p}
                        filters={p.filters}
                    />
                </>
            )}
        </PageShell>
    );
}
