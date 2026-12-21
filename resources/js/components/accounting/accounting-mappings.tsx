import { Form } from '@inertiajs/react';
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
export type ExpenseCategory = {
    id: number;
    code: string;
    name: string;
    expense_account_code: string | null;
    is_active: boolean;
};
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
    taxRates,
    canEdit,
}: {
    accounts: Account[];
    categories: ExpenseCategory[];
    taxRates: TaxRate[];
    canEdit: boolean;
}) {
    const expenseAccounts = accounts.filter(
        (account) => account.type === 'expense',
    );

    return (
        <div className="grid gap-8 xl:grid-cols-2">
            <section>
                <h2 className="mb-1 text-base font-semibold">
                    Categorías de gasto
                </h2>
                <p className="mb-3 text-sm text-muted-foreground">
                    Cuenta de gasto por defecto de tickets y facturas de
                    proveedor.
                </p>
                <div className="divide-y border-y">
                    {categories.map((category) => (
                        <Form
                            key={category.id}
                            action={`/accounting/mappings/expense-categories/${category.id}`}
                            method="patch"
                            className="grid gap-2 py-3 sm:grid-cols-[minmax(10rem,1fr)_minmax(16rem,1.5fr)_auto]"
                        >
                            <div>
                                <div className="font-medium">
                                    {category.name}
                                </div>
                            </div>
                            <AccountSelect
                                name="expense_account_code"
                                value={
                                    category.expense_account_code || '62900000'
                                }
                                accounts={expenseAccounts.concat(
                                    accounts.filter(
                                        (account) =>
                                            account.type !== 'expense' &&
                                            account.code ===
                                                category.expense_account_code,
                                    ),
                                )}
                            />
                            {canEdit && (
                                <Button size="sm" variant="outline">
                                    Guardar
                                </Button>
                            )}
                        </Form>
                    ))}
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
