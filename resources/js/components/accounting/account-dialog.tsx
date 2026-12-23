import { useState } from 'react';
import type { ReactNode } from 'react';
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

export type ParentAccount = {
    code: string;
    name: string;
    type: string;
    parent_code?: string | null;
    /** Next free subaccount, numbered from the last digit; null when it has no proposal. */
    next?: string | null;
};
export type EditableAccount = {
    id: number;
    code: string;
    name: string;
    type: string;
    parent_code: string | null;
    is_postable: boolean;
    is_active: boolean;
};

export const natureNames: Record<string, string> = {
    asset: 'Activo',
    liability: 'Pasivo',
    equity: 'Patrimonio neto',
    income: 'Ingreso',
    expense: 'Gasto',
};

/** Create an account, a subaccount below a parent, or edit an existing one. */
export function AccountDialog({
    account,
    parent,
    parents,
    trigger,
}: {
    account?: EditableAccount;
    parent?: ParentAccount;
    parents: ParentAccount[];
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    // An 8-digit account cannot hold others: its new sibling hangs from the same parent.
    const parentCode =
        (parent?.code.length === 8 ? parent.parent_code : parent?.code) ?? '';
    const proposal = (value: string) =>
        parents.find((p) => p.code === value)?.next ?? value;
    const [typed, setTyped] = useState<string | null>(null);
    const [chosenParent, setChosenParent] = useState(
        account?.parent_code || parentCode || 'none',
    );
    const code =
        account?.code ??
        typed ??
        (chosenParent === 'none' ? '' : proposal(chosenParent));
    const canPost = code.length === 8;
    const title = account
        ? `Editar ${account.code}`
        : parent
          ? `Nueva subcuenta de ${parentCode || parent.code}`
          : 'Nueva cuenta';

    return (
        <ProjectDialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <ProjectDialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                </DialogHeader>
                <Form
                    action={
                        account
                            ? `/accounting/accounts/${account.id}`
                            : '/accounting/accounts'
                    }
                    method={account ? 'patch' : 'post'}
                    className="grid gap-4"
                    onSuccess={() => {
                        setTyped(null);
                        setOpen(false);
                    }}
                >
                    {({ errors }) => (
                        <>
                            {!account && (
                                <Field label="Código" error={errors.code}>
                                    <Input
                                        name="code"
                                        inputMode="numeric"
                                        pattern="[0-9]{3,8}"
                                        maxLength={8}
                                        value={code}
                                        onChange={(event) =>
                                            setTyped(event.target.value)
                                        }
                                        required
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Con 8 dígitos admite apuntes; con menos,
                                        solo agrupa. Las subcuentas se numeran
                                        desde el final: 62800001, 62800002…
                                    </p>
                                </Field>
                            )}
                            <Field label="Nombre" error={errors.name}>
                                <Input
                                    name="name"
                                    defaultValue={account?.name}
                                    required
                                />
                            </Field>
                            <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                                <Field label="Naturaleza" error={errors.type}>
                                    <Select
                                        name="type"
                                        defaultValue={
                                            account?.type ??
                                            parent?.type ??
                                            'expense'
                                        }
                                    >
                                        <SelectTrigger aria-label="Naturaleza">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(natureNames).map(
                                                ([value, label]) => (
                                                    <SelectItem
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {label}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Field
                                    label="Cuenta padre"
                                    error={errors.parent_code}
                                >
                                    <Select
                                        name="parent_code"
                                        value={chosenParent}
                                        onValueChange={setChosenParent}
                                    >
                                        <SelectTrigger aria-label="Cuenta padre">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Sin cuenta padre
                                            </SelectItem>
                                            {parents
                                                .filter(
                                                    (p) =>
                                                        p.code !==
                                                        account?.code,
                                                )
                                                .map((p) => (
                                                    <SelectItem
                                                        key={p.code}
                                                        value={p.code}
                                                    >
                                                        {p.code} · {p.name}
                                                    </SelectItem>
                                                ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                            </div>
                            <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                                <Field
                                    label="Admite apuntes"
                                    error={errors.is_postable}
                                >
                                    <Select
                                        key={String(canPost)}
                                        name="is_postable"
                                        defaultValue={
                                            !canPost ||
                                            account?.is_postable === false
                                                ? '0'
                                                : '1'
                                        }
                                    >
                                        <SelectTrigger aria-label="Admite apuntes">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                value="1"
                                                disabled={!canPost}
                                            >
                                                Sí
                                            </SelectItem>
                                            <SelectItem value="0">
                                                No, solo agrupa
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Field label="Estado" error={errors.is_active}>
                                    <Select
                                        name="is_active"
                                        defaultValue={
                                            account?.is_active === false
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
                                                Inactiva
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </Field>
                            </div>
                            {errors.account && (
                                <p className="text-sm text-destructive">
                                    {errors.account}
                                </p>
                            )}
                            <Button>
                                {account ? 'Guardar cambios' : 'Crear cuenta'}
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
