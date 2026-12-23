import { useState } from 'react';
import type { ReactNode } from 'react';
import { AccountInput } from '@/components/accounting/account-input';
import ProjectDialog, {
    ProjectDialogContent,
} from '@/components/projects/protected-dialog';
import Form from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import {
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

export type ExpenseCategory = {
    id: number;
    code: string;
    name: string;
    expense_account_code: string | null;
    is_active: boolean;
};
/** Chart account with the next subaccount it would take (628 → 62800002). */
export type ExpenseParent = { code: string; name: string; next: string };

/** Create an expense category or edit an existing one, with its ledger account. */
export function ExpenseCategoryDialog({
    category,
    accounts,
    parents,
    trigger,
}: {
    category?: ExpenseCategory;
    accounts: { id: number; code: string; name: string }[];
    parents: ExpenseParent[];
    trigger: ReactNode;
}) {
    const initialAccount = category?.expense_account_code ?? '';
    const [open, setOpen] = useState(false);
    const [mode, setMode] = useState('existing');
    const [account, setAccount] = useState(initialAccount);
    const [parent, setParent] = useState('');
    const next = parents.find((p) => p.code === parent)?.next;
    const accountName = accounts.find((a) => a.code === account)?.name;
    const reset = () => {
        setMode('existing');
        setAccount(initialAccount);
        setParent('');
    };

    return (
        <ProjectDialog
            open={open}
            onOpenChange={(value) => {
                if (value) {
                    reset();
                }

                setOpen(value);
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <ProjectDialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {category
                            ? 'Editar categoría de gasto'
                            : 'Nueva categoría de gasto'}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    action={`/accounting/mappings/expense-categories${category ? `/${category.id}` : ''}`}
                    method={category ? 'patch' : 'post'}
                    className="grid gap-4"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    onResetFields={reset}
                >
                    {({ errors, processing }) => (
                        <>
                            <Field label="Nombre" error={errors.name}>
                                <Input
                                    name="name"
                                    aria-label="Nombre"
                                    defaultValue={category?.name}
                                    maxLength={255}
                                    required
                                />
                            </Field>
                            {parents.length > 0 && (
                                <Field label="Cuenta contable">
                                    <Select
                                        value={mode}
                                        onValueChange={setMode}
                                    >
                                        <SelectTrigger aria-label="Cuenta contable">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="existing">
                                                Usar una cuenta existente
                                            </SelectItem>
                                            <SelectItem value="new">
                                                Crear una subcuenta nueva
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </Field>
                            )}
                            {mode === 'existing' ? (
                                <Field
                                    label="Cuenta"
                                    error={
                                        errors.expense_account_code ??
                                        errors.accounting
                                    }
                                >
                                    <AccountInput
                                        name="expense_account_code"
                                        value={account}
                                        onChange={setAccount}
                                        accounts={accounts}
                                        required
                                    />
                                    {accountName && (
                                        <p className="text-xs text-muted-foreground">
                                            {accountName}
                                        </p>
                                    )}
                                </Field>
                            ) : (
                                <>
                                    <Field
                                        label="Dentro de la cuenta"
                                        error={errors.parent_code}
                                    >
                                        <Select
                                            name="parent_code"
                                            value={parent}
                                            onValueChange={setParent}
                                            required
                                        >
                                            <SelectTrigger aria-label="Dentro de la cuenta">
                                                <SelectValue placeholder="Elige una cuenta" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {parents.map((p) => (
                                                    <SelectItem
                                                        key={p.code}
                                                        value={p.code}
                                                    >
                                                        {p.code} · {p.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {next && (
                                            <p className="text-xs text-muted-foreground">
                                                Se creará la cuenta {next}
                                            </p>
                                        )}
                                    </Field>
                                    <Field
                                        label="Nombre de la cuenta"
                                        error={errors.account_name}
                                    >
                                        <Input
                                            name="account_name"
                                            aria-label="Nombre de la cuenta"
                                            maxLength={255}
                                            placeholder="Si lo dejas vacío, el de la categoría"
                                        />
                                    </Field>
                                </>
                            )}
                            <Field label="Estado" error={errors.is_active}>
                                <Select
                                    name="is_active"
                                    defaultValue={
                                        category?.is_active === false
                                            ? '0'
                                            : '1'
                                    }
                                >
                                    <SelectTrigger aria-label="Estado">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="1">
                                            Activa
                                        </SelectItem>
                                        <SelectItem value="0">
                                            Inactiva: no se ofrece en gastos
                                            nuevos
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </Field>
                            {category && (
                                <p className="text-xs text-muted-foreground">
                                    El cambio de cuenta vale para los gastos
                                    nuevos; los ya contabilizados no cambian.
                                </p>
                            )}
                            <Button
                                disabled={
                                    processing || (mode === 'new' && !parent)
                                }
                            >
                                {category
                                    ? 'Guardar cambios'
                                    : 'Crear categoría'}
                            </Button>
                        </>
                    )}
                </Form>
            </ProjectDialogContent>
        </ProjectDialog>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-1">
            <Label>{label}</Label>
            {children}
            {error && <p className="text-xs text-destructive">{error}</p>}
        </div>
    );
}
