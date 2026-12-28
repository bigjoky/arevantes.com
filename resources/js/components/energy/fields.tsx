import { useId } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

export const selectClass =
    'h-9 w-full rounded-md border bg-background px-3 text-sm disabled:opacity-50';

export function Group({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <fieldset className="grid gap-4 border-t pt-4 sm:grid-cols-2">
            <legend className="pr-2 text-sm font-semibold">{title}</legend>
            {children}
        </fieldset>
    );
}

export function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: (id: string) => ReactNode;
}) {
    const id = useId();

    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children(id)}
            <InputError message={error} />
        </div>
    );
}

export function Options({
    options,
    value,
    onChange,
    empty,
    ...props
}: {
    id: string;
    name: string;
    options: Record<string, string>;
    value: string;
    onChange?: (value: string) => void;
    empty?: string;
    required?: boolean;
}) {
    return (
        <select
            {...props}
            {...(onChange
                ? {
                      value,
                      onChange: (event) => onChange(event.target.value),
                  }
                : { defaultValue: value })}
            className={selectClass}
        >
            {empty && <option value="">{empty}</option>}
            {Object.entries(options).map(([key, label]) => (
                <option key={key} value={key}>
                    {label}
                </option>
            ))}
        </select>
    );
}

export function Fact({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-1 break-words">{children}</dd>
        </div>
    );
}

export function Note({ children }: { children: ReactNode }) {
    return (
        <span className="block text-xs text-muted-foreground">{children}</span>
    );
}
