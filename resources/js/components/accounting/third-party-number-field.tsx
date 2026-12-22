import { useEffect, useRef, useState } from 'react';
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

type Suggestion = {
    number: number;
    from_tax_id: boolean;
    taken: number | null;
};

async function suggestSupplierNumber(
    taxId: string,
    signal: AbortSignal,
): Promise<Suggestion | null> {
    const response = await fetch('/catalog/suppliers/suggested-number', {
        method: 'POST',
        credentials: 'same-origin',
        signal,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN':
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content ?? '',
        },
        body: JSON.stringify({ tax_id: taxId }),
    });

    return response.ok ? response.json() : null;
}

/**
 * Customer or supplier number. It gives the third party's accounting subaccounts, which are
 * created automatically; invoices are then posted on them without asking.
 *
 * With `taxId` (new suppliers) the number is proposed from it until the user writes another one.
 */
export function ThirdPartyNumberField({
    kind,
    defaultValue,
    error,
    locked = false,
    taxId,
    onValueChange,
}: {
    kind: 'customer' | 'supplier';
    defaultValue?: number | null;
    error?: string;
    locked?: boolean;
    taxId?: string;
    onValueChange?: (value: string) => void;
}) {
    const [value, setValue] = useState(
        defaultValue ? String(defaultValue) : '',
    );
    const [suggestion, setSuggestion] = useState<Suggestion | null>(null);
    const [loading, setLoading] = useState(false);
    const edited = useRef(false);
    const notify = useRef(onValueChange);
    useEffect(() => {
        notify.current = onValueChange;
    });
    useEffect(() => {
        if (taxId === undefined || edited.current) {
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(async () => {
            setLoading(true);

            try {
                const next = await suggestSupplierNumber(
                    taxId,
                    controller.signal,
                );

                if (next && !controller.signal.aborted && !edited.current) {
                    setSuggestion(next);
                    setValue(String(next.number));
                    notify.current?.(String(next.number));
                }
            } catch {
                // Without a proposal the server assigns the number on saving.
            } finally {
                if (!controller.signal.aborted) {
                    setLoading(false);
                }
            }
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [taxId]);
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
                onChange={(e) => {
                    edited.current = true;
                    setSuggestion(null);
                    setValue(e.target.value);
                    onValueChange?.(e.target.value);
                }}
            />
            <p className="text-xs text-muted-foreground">
                {valid ? (
                    <>
                        Cuenta contable:{' '}
                        {accounts[kind]
                            .map((a) => thirdPartyAccount(a, number))
                            .join(' · ')}
                    </>
                ) : kind === 'supplier' ? (
                    'Se asignará según el CIF/NIF.'
                ) : (
                    'Se asignará el siguiente número libre.'
                )}
                {loading && ' Calculando…'}
                {!loading && suggestion?.from_tax_id && !suggestion.taken && (
                    <> Propuesto por las últimas cifras del CIF/NIF.</>
                )}
                {!loading && suggestion?.taken && (
                    <>
                        {' '}
                        El número {suggestion.taken} ya está en uso; se propone
                        otro.
                    </>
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
