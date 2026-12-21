import { useState } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const LENGTH = 8;
const accounts = {
    customer: ['430'],
    supplier: ['400', '410'],
} as const;

/** Subaccount of a PGC account for a third-party number: 430 + 718 → 43000718. */
export function thirdPartyAccount(account: string, number: number): string {
    return account + String(number).padStart(LENGTH - account.length, '0');
}

/**
 * Customer or supplier number. It gives the third party's accounting subaccounts, which are
 * created automatically; invoices are then posted on them without asking.
 */
export function ThirdPartyNumberField({
    kind,
    defaultValue,
    error,
    locked = false,
}: {
    kind: 'customer' | 'supplier';
    defaultValue?: number | null;
    error?: string;
    locked?: boolean;
}) {
    const [value, setValue] = useState(
        defaultValue ? String(defaultValue) : '',
    );
    const number = Number.parseInt(value, 10);
    const valid = Number.isInteger(number) && number >= 1 && number <= 99999;

    return (
        <div className="grid gap-2">
            <Label htmlFor="account_number">
                {kind === 'customer'
                    ? 'Número de cliente'
                    : 'Número de proveedor'}
            </Label>
            <Input
                id="account_number"
                name="account_number"
                type="number"
                inputMode="numeric"
                min={1}
                max={99999}
                value={value}
                readOnly={locked}
                onChange={(e) => setValue(e.target.value)}
            />
            <p className="text-xs text-muted-foreground">
                {valid ? (
                    <>
                        Cuenta contable:{' '}
                        {accounts[kind]
                            .map((a) => thirdPartyAccount(a, number))
                            .join(' · ')}
                    </>
                ) : (
                    'Se asignará el siguiente número libre.'
                )}
                {locked && (
                    <>
                        {' '}
                        Ya tiene apuntes contables: el número no se puede
                        cambiar.
                    </>
                )}
            </p>
            <InputError message={error} />
        </div>
    );
}
