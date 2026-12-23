import { Form } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { ExpenseCategoryDialog } from '@/components/accounting/expense-category-dialog';
import type {
    ExpenseCategory,
    ExpenseParent,
} from '@/components/accounting/expense-category-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Account = { id: number; code: string; name: string; type: string };
export type { ExpenseCategory, ExpenseParent };
export type TaxRate = {
    id: number;
    name: string;
    rate: string;
    kind: string;
    output_account_code: string | null;
    input_account_code: string | null;
    is_active: boolean;
};

export function AccountingMappings({
    accounts,
    categories,
    parents,
    taxRates,
    canEdit,
}: {
    accounts: Account[];
    categories: ExpenseCategory[];
    parents: ExpenseParent[];
    taxRates: TaxRate[];
    canEdit: boolean;
}) {
    const expenseAccounts = accounts.filter(
        (account) => account.type === 'expense',
    );

    return (
        <div className="grid gap-8 xl:grid-cols-2">
            <section>
                <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 className="mb-1 text-base font-semibold">
                            Categorías de gasto
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Cuenta que propone cada categoría al registrar un
                            gasto o una factura de proveedor.
                        </p>
                    </div>
                    {canEdit && (
                        <ExpenseCategoryDialog
                            accounts={expenseAccounts}
                            parents={parents}
                            trigger={
                                <Button size="sm">
                                    <Plus /> Nueva categoría
                                </Button>
                            }
                        />
                    )}
                </div>
                <div className="divide-y border-y">
                    {categories.map((category) => {
                        const account = accounts.find(
                            (a) => a.code === category.expense_account_code,
                        );

                        return (
                            <div
                                key={category.id}
                                className="flex items-center justify-between gap-3 py-3"
                            >
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2 font-medium">
                                        {category.name}
                                        {!category.is_active && (
                                            <Badge variant="outline">
                                                Inactiva
                                            </Badge>
                                        )}
                                    </div>
                                    <div className="text-sm text-muted-foreground">
                                        {category.expense_account_code
                                            ? `${category.expense_account_code}${account ? ` · ${account.name}` : ''}`
                                            : 'Sin cuenta asignada'}
                                    </div>
                                </div>
                                {canEdit && (
                                    <ExpenseCategoryDialog
                                        category={category}
                                        accounts={expenseAccounts}
                                        parents={parents}
                                        trigger={
                                            <Button size="sm" variant="outline">
                                                <Pencil /> Editar
                                            </Button>
                                        }
                                    />
                                )}
                            </div>
                        );
                    })}
                </div>
            </section>
            <section>
                <h2 className="mb-1 text-base font-semibold">Tipos de IVA</h2>
                <p className="mb-3 text-sm text-muted-foreground">
                    Cuentas de IVA repercutido y soportado de cada tipo.
                </p>
                <div className="divide-y border-y">
                    {taxRates.map((tax) => (
                        <Form
                            key={tax.id}
                            action={`/accounting/mappings/tax-rates/${tax.id}`}
                            method="patch"
                            className="grid gap-2 py-3"
                        >
                            <div className="flex items-center justify-between">
                                <strong>{tax.name}</strong>
                                <Badge variant="outline">{tax.rate}%</Badge>
                            </div>
                            <div className="grid gap-2 sm:grid-cols-2">
                                <AccountSelect
                                    name="output_account_code"
                                    value={
                                        tax.output_account_code || '47700000'
                                    }
                                    accounts={accounts}
                                />
                                <AccountSelect
                                    name="input_account_code"
                                    value={tax.input_account_code || '47200000'}
                                    accounts={accounts}
                                />
                            </div>
                            {canEdit && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="justify-self-end"
                                >
                                    Guardar
                                </Button>
                            )}
                        </Form>
                    ))}
                </div>
            </section>
        </div>
    );
}

function AccountSelect({
    name,
    value,
    accounts,
}: {
    name: string;
    value: string;
    accounts: Account[];
}) {
    return (
        <Select name={name} defaultValue={value}>
            <SelectTrigger>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {accounts.map((account) => (
                    <SelectItem key={account.id} value={account.code}>
                        {account.code} · {account.name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
