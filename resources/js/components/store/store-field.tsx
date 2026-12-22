import { useId } from 'react';
import type { HTMLAttributes } from 'react';

export function StoreField({
    label,
    value,
    onChange,
    error,
    type = 'text',
    autoComplete,
    inputMode,
    required,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    type?: string;
    autoComplete?: string;
    inputMode?: HTMLAttributes<HTMLInputElement>['inputMode'];
    required?: boolean;
}) {
    const id = useId();

    return (
        <div className="flex flex-col gap-1.5">
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            <input
                id={id}
                type={type}
                value={value}
                autoComplete={autoComplete}
                inputMode={inputMode}
                required={required}
                aria-invalid={Boolean(error)}
                aria-describedby={error ? `${id}-error` : undefined}
                onChange={(event) => onChange(event.target.value)}
                className="h-11 rounded-[10px] border border-[#d5ddd9] bg-white px-3 text-[15px] outline-none focus:border-[#007e59] aria-[invalid=true]:border-[#a3261b]"
            />
            {error && (
                <span
                    id={`${id}-error`}
                    className="text-sm font-medium text-[#a3261b]"
                >
                    {error}
                </span>
            )}
        </div>
    );
}
