import { Minus, Plus } from 'lucide-react';

export function QuantityStepper({
    value,
    max,
    min = 1,
    onChange,
    disabled = false,
}: {
    value: number;
    max: number;
    min?: number;
    onChange: (value: number) => void;
    disabled?: boolean;
}) {
    return (
        <div
            role="group"
            aria-label="Cantidad"
            className="flex h-12 items-center rounded-[10px] border border-[#d5ddd9] bg-white"
        >
            <button
                type="button"
                aria-label="Quitar una unidad"
                disabled={disabled || value <= min}
                onClick={() => onChange(Math.max(min, value - 1))}
                className="flex size-11 items-center justify-center text-[#003c32] disabled:opacity-40"
            >
                <Minus aria-hidden="true" className="size-4" />
            </button>
            <span
                aria-live="polite"
                className="min-w-10 text-center text-[17px] font-semibold"
            >
                {value}
            </span>
            <button
                type="button"
                aria-label="Añadir una unidad"
                disabled={disabled || value >= max}
                onClick={() => onChange(Math.min(max, value + 1))}
                className="flex size-11 items-center justify-center text-[#003c32] disabled:opacity-40"
            >
                <Plus aria-hidden="true" className="size-4" />
            </button>
        </div>
    );
}
